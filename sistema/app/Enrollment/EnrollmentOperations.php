<?php

namespace App\Enrollment;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\EnrollmentRequest;
use App\Models\ModuleOffering;
use App\Models\Person;
use App\Models\User;
use App\Representation\FamilyPower;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EnrollmentOperations
{
    public const REFERENCE_RULE = 'regex:/\ADEMO-[A-Z0-9-]{3,35}\z/';

    public function __construct(private readonly EnrollmentAccess $access) {}

    public function submit(User $actor, AccessContext $context, int $classroomId): EnrollmentRequest
    {
        return DB::transaction(function () use ($actor, $context, $classroomId) {
            $guardian = $this->access->family($actor, $context);
            $unitId = $this->access->familyUnit($guardian);
            $classroom = $this->access->classrooms($unitId)->findOrFail($classroomId);
            Person::whereKey($guardian->dependent_person_id)->lockForUpdate()->firstOrFail();
            $offering = $this->lockOfferings($unitId, [$classroom->module_offering_id])->get($classroom->module_offering_id);
            $instant = now();

            $existing = $this->access->requests($unitId)->where('dependent_person_id', $guardian->dependent_person_id)
                ->where('module_offering_id', $offering->id)->whereIn('status', ['submitted', 'waiting'])->first();
            if ($existing) {
                if ($existing->requested_by === $actor->id && $existing->classroom_id === $classroom->id) {
                    return $existing;
                }

                throw ValidationException::withMessages(['classroom_id' => 'Já há um pedido em análise para esta oferta. Consulte a secretaria do núcleo.']);
            }
            $this->ensureNoOngoingEnrollment($guardian->dependent_person_id, $offering, $instant, 'classroom_id');

            $reason = $offering->enrollmentWaitingReason($instant);

            $application = EnrollmentRequest::create([
                'guardian_link_id' => $guardian->id, 'requested_by' => $actor->id,
                'dependent_person_id' => $guardian->dependent_person_id, 'classroom_id' => $classroom->id,
                'module_offering_id' => $offering->id, 'status' => $reason ? 'waiting' : 'submitted', 'waiting_reason' => $reason,
            ]);
            AuditTrail::record(AuditAction::EnrollmentRequested, $actor->id, $application->id, $classroom, $context);

            return $application;
        }, 3);
    }

    public function decide(User $actor, AccessContext $context, int $requestId, string $decision, string $reference): EnrollmentRequest
    {
        return DB::transaction(function () use ($actor, $context, $requestId, $decision, $reference) {
            $unitId = $this->access->secretary($actor, $context)->local_unit_id;
            $pending = $this->access->requests($unitId)->findOrFail($requestId);
            Person::whereKey($pending->dependent_person_id)->lockForUpdate()->firstOrFail();
            $pending = $this->access->requests($unitId)->lockForUpdate()->findOrFail($requestId);
            abort_if($pending->requested_by === $actor->id, 403);
            if (! $pending->isOpen()) {
                abort_unless($pending->status === ($decision === 'approve' ? 'approved' : 'declined'), 409);

                return $pending;
            }
            $review = ['reviewed_by' => $actor->id, 'reviewed_at' => now(), 'decision_reference' => $reference];
            if ($decision === 'decline') {
                $pending->update($review + ['status' => 'declined', 'waiting_reason' => null]);
                AuditTrail::record(AuditAction::EnrollmentDecided, $actor->id, $pending->id, $pending->classroom, $context);

                return $pending;
            }

            $offering = $this->lockOfferings($unitId, [$pending->module_offering_id])->get($pending->module_offering_id);
            $this->verifyApplicant($pending);
            $instant = now();
            $review['reviewed_at'] = $instant;
            $reason = $offering->enrollmentWaitingReason($instant);
            if ($reason === null) {
                $this->ensureNoOngoingEnrollment($pending->dependent_person_id, $offering, $instant, 'decision');
                $reason = $this->hasSpace($pending->classroom, $offering, $instant) ? null : 'capacity';
            }
            if ($reason === null) {
                $pending->enrollment()->create($this->enrollmentFields($pending->classroom, $offering, $actor, $instant, $reference)
                    + ['dependent_person_id' => $pending->dependent_person_id]);
            }
            $pending->update($review + ['status' => $reason ? 'waiting' : 'approved', 'waiting_reason' => $reason]);
            AuditTrail::record(AuditAction::EnrollmentDecided, $actor->id, $pending->id, $pending->classroom, $context);

            return $pending;
        }, 3);
    }

    public function transfer(User $actor, AccessContext $context, int $enrollmentId, int $classroomId, string $reason, string $reference): void
    {
        DB::transaction(function () use ($actor, $context, $enrollmentId, $classroomId, $reason, $reference) {
            $unitId = $this->access->secretary($actor, $context)->local_unit_id;
            $previous = $this->access->enrollments($unitId)->findOrFail($enrollmentId);
            Person::whereKey($previous->dependent_person_id)->lockForUpdate()->firstOrFail();
            $previous = $this->access->enrollments($unitId)->lockForUpdate()->findOrFail($enrollmentId);
            $destination = $this->access->transferDestinations($previous, $unitId)->findOrFail($classroomId);
            if ($successor = $previous->successor) {
                abort_unless($successor->classroom_id === $destination->id, 409);

                return;
            }

            $offerings = $this->lockOfferings($unitId, [$previous->module_offering_id, $destination->module_offering_id]);
            $offering = $offerings->get($destination->module_offering_id);
            $instant = now();
            if ($previous->starts_at > $instant || $previous->ends_at <= $instant) {
                throw ValidationException::withMessages(['classroom_id' => 'A matrícula de origem precisa estar vigente.']);
            }
            if ($offering->enrollmentWaitingReason($instant) !== null || $offering->rule->version !== $previous->rule_version) {
                throw ValidationException::withMessages(['classroom_id' => 'Escolha uma oferta ainda sem início efetivo e com a mesma versão da regra pedagógica.']);
            }
            if (! $this->hasSpace($destination, $offering, $instant, $previous->id)) {
                throw ValidationException::withMessages(['classroom_id' => 'O destino está sem vaga. A matrícula de origem permanece vigente.']);
            }

            $previous->update(['ends_at' => $instant]);
            $successor = $previous->successor()->create($this->enrollmentFields($destination, $offering, $actor, $instant, $reference)
                + ['dependent_person_id' => $previous->dependent_person_id, 'transfer_reason' => $reason]);
            AuditTrail::record(AuditAction::EnrollmentTransferred, $actor->id, $successor->id, $destination, $context);
        }, 3);
    }

    public function startOffering(User $actor, AccessContext $context, int $offeringId): void
    {
        DB::transaction(function () use ($actor, $context, $offeringId) {
            $unitId = $this->access->secretary($actor, $context)->local_unit_id;
            $offering = $this->lockOfferings($unitId, [$offeringId])->get($offeringId);
            if ($offering->actual_started_at !== null) {
                return;
            }
            $instant = now();
            if ($instant->copy()->setTimezone($offering->timezone)->toDateString() < $offering->starts_on->toDateString()
                || $offering->enrollmentEndsAt() <= $instant) {
                throw ValidationException::withMessages(['confirmed' => 'O início efetivo deve ser registrado dentro do período previsto da oferta.']);
            }
            $offering->forceFill(['actual_started_at' => $instant, 'started_by' => $actor->id])->save();
            AuditTrail::record(AuditAction::OfferingStarted, $actor->id, $offering->id, $offering, $context);
        }, 3);
    }

    private function verifyApplicant(EnrollmentRequest $pending): void
    {
        $requester = User::whereKey($pending->requested_by)->where('is_active', true)->whereNotNull('email_verified_at')
            ->whereNull('demo_code')->sharedLock()->first();
        $guardian = $pending->guardianLink()->sharedLock()->firstOrFail();
        if (! $requester || $requester->person_id !== $guardian->guardian_person_id || ! $guardian->allows(FamilyPower::Enroll)) {
            throw ValidationException::withMessages(['decision' => 'A autorização familiar para solicitar matrícula precisa estar vigente.']);
        }
    }

    private function lockOfferings(int $unitId, array $ids): Collection
    {
        $ids = array_unique($ids);
        // Serialize decisions sharing a capacity counter, including transfers between two offers.
        $offers = ModuleOffering::enrollmentDemo()->where('local_unit_id', $unitId)->whereKey($ids)
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        abort_unless($offers->count() === count($ids), 404);

        return $offers;
    }

    private function ensureNoOngoingEnrollment(int $dependentId, ModuleOffering $offering, CarbonInterface $instant, string $field): void
    {
        if (Enrollment::where('dependent_person_id', $dependentId)->where('curriculum_module_id', $offering->curriculum_module_id)
            ->where('ends_at', '>', $instant->format('Y-m-d H:i:s.uP'))->exists()) {
            throw ValidationException::withMessages([$field => 'Existe uma matrícula para este módulo. Solicite a análise de transferência à secretaria.']);
        }
    }

    private function hasSpace(Classroom $classroom, ModuleOffering $offering, CarbonInterface $instant, ?int $leavingId = null): bool
    {
        $occupied = Enrollment::where('module_offering_id', $offering->id)->where('ends_at', '>', $instant->format('Y-m-d H:i:s.uP'))
            ->whereKeyNot($leavingId ?? 0);

        return (clone $occupied)->count() < $offering->capacity && $occupied->where('classroom_id', $classroom->id)->count() < $classroom->capacity;
    }

    private function enrollmentFields(Classroom $classroom, ModuleOffering $offering, User $actor, CarbonInterface $instant, string $reference): array
    {
        return [
            'classroom_id' => $classroom->id, 'module_offering_id' => $offering->id,
            'curriculum_module_id' => $offering->curriculum_module_id, 'pedagogical_rule_id' => $offering->pedagogical_rule_id,
            'rule_version' => $offering->rule->version, 'approved_by' => $actor->id, 'approved_at' => $instant,
            'decision_reference' => $reference, 'starts_at' => $instant, 'ends_at' => $offering->enrollmentEndsAt(),
        ];
    }
}
