<?php

namespace App\Enrollment;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\Classroom;
use App\Models\DirectEnrollmentIntake;
use App\Models\Enrollment;
use App\Models\EnrollmentRequest;
use App\Models\EnrollmentSignedDocument;
use App\Models\LocalUnit;
use App\Models\ModuleOffering;
use App\Models\Person;
use App\Models\UnitWaitlistEntry;
use App\Models\User;
use App\Representation\FamilyPower;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class EnrollmentOperations
{
    public const REFERENCE_RULE = 'regex:/\ADEMO-[A-Z0-9-]{3,35}\z/';

    public function __construct(
        private readonly EnrollmentAccess $access,
        private readonly EnrollmentStudents $students,
        private readonly SignedEnrollmentDocuments $documents,
    ) {}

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

    public function prepareWaitlistEnrollment(User $actor, AccessContext $context, LocalUnit $unit, int $entryId, int $classroomId, ?int $personId): void
    {
        DB::transaction(function () use ($actor, $context, $unit, $entryId, $classroomId, $personId): void {
            $entry = $this->lockWaitlistEntry($actor, $context, $unit, $entryId);
            if ($entry->enrollment()->exists()) {
                return;
            }
            $classroom = $this->access->intakeClassrooms($unit->id)->findOrFail($classroomId);
            $this->ensureOfferingAcceptsIntake($classroom->offering, now());
            $student = $this->students->selection($unit, $entry->details, $personId);
            $entry->fill(['prepared_classroom_id' => $classroom->id, 'prepared_person_id' => $student?->id,
                'prepared_new_person' => $personId === 0]);
            if ($entry->isDirty()) {
                $entry->preparation_version++;
                $entry->save();
                AuditTrail::record(AuditAction::WaitlistEnrollmentPrepared, $actor->id, $entry->id, $classroom, $context);
            }
        }, 3);
    }

    public function enrollFromWaitlist(User $actor, AccessContext $context, LocalUnit $unit, int $entryId, int $version, UploadedFile $file): Enrollment
    {
        $stored = null;
        try {
            return DB::transaction(function () use ($actor, $context, $unit, $entryId, $version, $file, &$stored) {
                $entry = $this->lockWaitlistEntry($actor, $context, $unit, $entryId);
                if ($enrollment = $entry->enrollment) {
                    return $enrollment;
                }
                if ($entry->prepared_classroom_id === null || $entry->preparation_version !== $version) {
                    throw ValidationException::withMessages(['preparation_version' => 'Confira a preparação atual antes de registrar a assinatura.']);
                }

                $classroom = $this->access->intakeClassrooms($unit->id)->findOrFail($entry->prepared_classroom_id);
                $personId = $entry->prepared_person_id ?? ($entry->prepared_new_person ? 0 : null);
                $enrollment = $entry->enrollment()->create($this->signedIntakeFields($actor, $unit, $classroom,
                    $entry->details, $personId, 'FILA-'.$entry->id, $file, $stored));
                if ($entry->contacted_at === null) {
                    $entry->update(['contacted_at' => $enrollment->approved_at]);
                }
                AuditTrail::record(AuditAction::WaitlistEntryEnrolled, $actor->id, $entry->id, $classroom, $context);

                return $enrollment;
            });
        } catch (Throwable $failure) {
            if ($stored) {
                $this->documents->discard($stored);
            }
            throw $failure;
        }
    }

    public function prepareDirectEnrollment(User $actor, AccessContext $context, array $details, array $placement, ?int $id = null): DirectEnrollmentIntake
    {
        return DB::transaction(function () use ($actor, $context, $details, $placement, $id) {
            $unit = $this->lockIntakeUnit($actor, $context);
            $draft = $id === null
                ? DirectEnrollmentIntake::where('local_unit_id', $unit->id)->where('submission_key', $placement['submission_key'])->lockForUpdate()->first()
                : $this->access->directIntakes($unit->id)->lockForUpdate()->findOrFail($id);
            if ($draft?->expires_at?->isPast()) {
                throw ValidationException::withMessages(['submission_key' => 'A preparação expirou. Confira os dados e salve uma nova ficha.']);
            }
            if ($draft && ($id === null || $draft->enrollment()->exists())) {
                return $draft;
            }
            if ($draft && $draft->version !== (int) $placement['version']) {
                throw ValidationException::withMessages(['version' => 'A ficha foi alterada. Reabra a preparação para conferir os dados atuais.']);
            }

            $classroom = $this->access->intakeClassrooms($unit->id)->findOrFail($placement['classroom_id']);
            $offering = $classroom->offering;
            $instant = now();
            $this->ensureOfferingAcceptsIntake($offering, $instant);
            $personId = isset($placement['person_id']) ? (int) $placement['person_id'] : null;
            $student = $this->students->selection($unit, $details, $personId);
            if ($student) {
                $this->ensureNoOngoingEnrollment($student->id, $offering, $instant, 'classroom_id');
            }
            if (! $this->hasSpace($classroom, $offering, $instant)) {
                throw ValidationException::withMessages(['classroom_id' => EnrollmentRequest::WAITING_LABELS['capacity']]);
            }

            $draft ??= new DirectEnrollmentIntake(['region_id' => $unit->region_id, 'local_unit_id' => $unit->id,
                'submission_key' => $placement['submission_key'], 'version' => 0]);
            $draft->fill(['classroom_id' => $classroom->id, 'student_id' => $student?->id,
                'create_student' => $personId === 0, 'details' => $details]);
            if ($draft->isDirty()) {
                $draft->version++;
                $draft->fill(['prepared_by' => $actor->id, 'expires_at' => $instant->copy()->addDays(DirectEnrollmentIntake::DRAFT_DAYS)])->save();
                AuditTrail::record(AuditAction::DirectIntakePrepared, $actor->id, $draft->id, $classroom, $context);
            }

            return $draft;
        }, 3);
    }

    public function confirmDirectEnrollment(User $actor, AccessContext $context, int $id, int $version, UploadedFile $file): Enrollment
    {
        $stored = null;
        try {
            return DB::transaction(function () use ($actor, $context, $id, $version, $file, &$stored) {
                $unit = $this->lockIntakeUnit($actor, $context);
                $draft = $this->access->directIntakes($unit->id)->lockForUpdate()->findOrFail($id);
                if ($enrollment = $draft->enrollment) {
                    return $enrollment;
                }
                if ($draft->version !== $version) {
                    throw ValidationException::withMessages(['preparation_version' => 'Imprima e confira a ficha atual antes de registrar a assinatura.']);
                }

                $classroom = $this->access->intakeClassrooms($unit->id)->findOrFail($draft->classroom_id);
                $personId = $draft->student_id ?? ($draft->create_student ? 0 : null);
                $enrollment = $draft->enrollment()->create($this->signedIntakeFields($actor, $unit, $classroom,
                    $draft->details, $personId, 'PRESENCIAL-'.$draft->id, $file, $stored));
                $draft->update(['details' => null, 'expires_at' => null]);
                AuditTrail::record(AuditAction::DirectEnrollmentConfirmed, $actor->id, $draft->id, $classroom, $context);

                return $enrollment;
            });
        } catch (Throwable $failure) {
            if ($stored) {
                $this->documents->discard($stored);
            }
            throw $failure;
        }
    }

    private function signedIntakeFields(User $actor, LocalUnit $unit, Classroom $classroom, array $details, ?int $personId,
        string $reference, UploadedFile $file, ?EnrollmentSignedDocument &$stored): array
    {
        [$student, $guardian] = $this->students->prepare($actor, $unit, $details, $personId, $reference);
        $offering = $this->lockOfferings($unit->id, [$classroom->module_offering_id], demo: false)->get($classroom->module_offering_id);
        $instant = now();
        $this->ensureOfferingAcceptsIntake($offering, $instant);
        $this->ensureNoOngoingEnrollment($student->id, $offering, $instant, 'classroom_id');
        if (! $this->hasSpace($classroom, $offering, $instant)) {
            throw ValidationException::withMessages(['classroom_id' => EnrollmentRequest::WAITING_LABELS['capacity']]);
        }

        $stored = $this->documents->store($file, $unit->id);

        return $this->enrollmentFields($classroom, $offering, $actor, $instant, $reference) + [
            'dependent_person_id' => $student->id, 'enrollment_demo' => false, 'intake_guardian_link_id' => $guardian->id,
            'signed_document_id' => $stored->id,
        ];
    }

    private function lockIntakeUnit(User $actor, AccessContext $context): LocalUnit
    {
        $unitId = $this->access->secretary($actor, $context)->local_unit_id;

        // Both intake routes serialize matching and creation of students within the unit.
        return LocalUnit::whereKey($unitId)->lockForUpdate()->firstOrFail();
    }

    private function lockWaitlistEntry(User $actor, AccessContext $context, LocalUnit $unit, int $entryId): UnitWaitlistEntry
    {
        abort_unless($this->lockIntakeUnit($actor, $context)->id === $unit->id, 404);

        return UnitWaitlistEntry::whereRelation('waitlist', 'local_unit_id', $unit->id)
            ->unexpired()->lockForUpdate()->findOrFail($entryId);
    }

    private function ensureOfferingAcceptsIntake(ModuleOffering $offering, CarbonInterface $instant): void
    {
        if ($reason = $offering->enrollmentWaitingReason($instant)) {
            throw ValidationException::withMessages(['classroom_id' => EnrollmentRequest::WAITING_LABELS[$reason]]);
        }
    }

    public function transfer(User $actor, AccessContext $context, int $enrollmentId, int $classroomId, string $reason, string $reference): void
    {
        DB::transaction(function () use ($actor, $context, $enrollmentId, $classroomId, $reason, $reference) {
            $unitId = $this->access->secretary($actor, $context)->local_unit_id;
            $previous = $this->access->transferableEnrollments($unitId)->findOrFail($enrollmentId);
            Person::whereKey($previous->dependent_person_id)->lockForUpdate()->firstOrFail();
            $previous = $this->access->transferableEnrollments($unitId)->lockForUpdate()->findOrFail($enrollmentId);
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
        $requester = User::whereKey($pending->requested_by)->where('is_active', true)->withAccessEmail()
            ->whereNull('demo_code')->sharedLock()->first();
        $guardian = $pending->guardianLink()->sharedLock()->firstOrFail();
        if (! $requester || $requester->person_id !== $guardian->guardian_person_id || ! $guardian->allows(FamilyPower::Enroll)) {
            throw ValidationException::withMessages(['decision' => 'A autorização familiar para solicitar matrícula precisa estar vigente.']);
        }
    }

    private function lockOfferings(int $unitId, array $ids, bool $demo = true): Collection
    {
        $ids = array_unique($ids);
        // Serialize decisions sharing a capacity counter, including transfers between two offers.
        $offers = ModuleOffering::where('enrollment_demo', $demo)->where('local_unit_id', $unitId)->whereKey($ids)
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
