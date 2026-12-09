<?php

namespace App\Representation;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AccessAssignment;
use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\Person;
use App\Models\RegistrationRequest;
use App\Models\RepresentationRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RepresentationReviews
{
    public const REFERENCE_RULE = 'regex:/\ADEMO-[A-Z0-9-]{3,35}\z/';

    public function __construct(private readonly AccessControl $access) {}

    public function submit(User $actor, string $code): void
    {
        DB::transaction(function () use ($actor, $code) {
            $account = User::whereKey($actor->id)->where('is_active', true)->whereNotNull('email_verified_at')
                ->whereNull('demo_code')->sharedLock()->first();
            abort_unless($account, 403);
            $registration = $account->registrationRequest()->lockForUpdate()->firstOrFail();
            $case = $registration->representationRequests()->firstOrCreate(['dependent_code' => strtoupper($code), 'status' => 'pending']);
            if ($case->wasRecentlyCreated) {
                AuditTrail::record(AuditAction::RepresentationRequested, $actor->id, $case->id, $registration->invitation->localUnit);
            }
        }, 3);
    }

    public function reviewer(User $actor, AccessContext $context): AccessAssignment
    {
        abort_unless($this->access->permits($actor, $context, 'representation.verify'), 403);
        $assignment = $this->access->resolve($actor, $context);
        abort_unless($assignment instanceof AccessAssignment && $assignment->scope === 'unit', 403);

        return $assignment;
    }

    public function casesInUnit(int $unitId): Builder
    {
        return RepresentationRequest::whereHas('registrationRequest.invitation', fn (Builder $invitation) => $invitation
            ->where('local_unit_id', $unitId));
    }

    public function dependentInUnit(RepresentationRequest $case, int $unitId): ?Person
    {
        return Person::where('reference', 'DEMO-T07-'.strtolower($case->dependent_code))
            ->whereHas('classroomLinks', fn (Builder $links) => $links->where('starts_at', '<=', now())
                ->where(fn (Builder $period) => $period->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->whereHas('classroom', fn (Builder $classroom) => $classroom->where('local_unit_id', $unitId)))->first();
    }

    public function decide(User $actor, AccessContext $context, int $caseId, array $decision): void
    {
        DB::transaction(function () use ($actor, $context, $caseId, $decision) {
            $unit = $this->reviewer($actor, $context)->localUnit;
            $case = $this->casesInUnit($unit->id)->lockForUpdate()->findOrFail($caseId);
            abort_unless($case->status === 'pending', 409);
            if ($case->disputes()->whereNull('resolved_at')->exists()) {
                throw ValidationException::withMessages(['decision' => 'Conclua a revisão da contestação antes de decidir este pedido.']);
            }

            $registration = $case->registrationRequest;
            abort_if($registration->user_id === $actor->id, 403);
            $approved = $decision['decision'] === 'approve';
            $link = $approved ? $this->grant($actor, $case, $registration, $unit, $decision) : null;
            $case->update([
                'status' => $approved ? 'approved' : 'declined',
                'guardian_link_id' => $link?->id,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'decision_reference' => $decision['decision_reference'],
            ]);
            AuditTrail::record(AuditAction::RepresentationDecided, $actor->id, $case->id, $unit, $context);
        }, 3);
    }

    public function contest(User $actor, AccessContext $context, int $caseId, string $power, string $reference): void
    {
        DB::transaction(function () use ($actor, $context, $caseId, $power, $reference) {
            $case = $this->lockedCase($actor, $context, $caseId);
            if ($case->status === 'pending') {
                abort_unless($power === 'review', 422);
            } else {
                $grant = FamilyPower::tryFrom($power);
                $link = $case->guardianLink()->lockForUpdate()->first();
                abort_unless($case->status === 'approved' && $grant && $link?->status === 'verified'
                    && $link->getAttribute($grant->column()), 422);
            }

            $dispute = $case->disputes()->firstOrCreate(['power' => $power, 'resolved_at' => null], [
                'opened_by' => $actor->id, 'opening_reference' => $reference,
            ]);
            if ($dispute->wasRecentlyCreated) {
                AuditTrail::record(AuditAction::RepresentationDisputed, $actor->id, $dispute->id, $case->registrationRequest->invitation->localUnit, $context);
            }
        }, 3);
    }

    public function resolveDispute(User $actor, AccessContext $context, int $caseId, int $disputeId, string $reference, string $outcome): void
    {
        DB::transaction(function () use ($actor, $context, $caseId, $disputeId, $reference, $outcome) {
            $case = $this->lockedCase($actor, $context, $caseId);
            $link = $case->guardianLink()->lockForUpdate()->first();
            $dispute = $case->disputes()->findOrFail($disputeId);
            if ($dispute->resolved_at !== null) {
                return;
            }
            $power = FamilyPower::tryFrom($dispute->power);
            abort_unless($power ? ($link && in_array($outcome, ['restored', 'withdrawn'], true)) : $outcome === 'reviewed', 422);
            if ($power && $outcome === 'withdrawn') {
                $link->update([$power->column() => false]);
            }
            $dispute->update(['resolved_by' => $actor->id, 'resolved_at' => now(),
                'resolution_reference' => $reference, 'outcome' => $outcome]);
            AuditTrail::record(AuditAction::RepresentationDisputeResolved, $actor->id, $dispute->id, $case->registrationRequest->invitation->localUnit, $context);
        }, 3);
    }

    public function revoke(User $actor, AccessContext $context, int $caseId, string $reference, ?int $contactId = null): void
    {
        DB::transaction(function () use ($actor, $context, $caseId, $reference, $contactId) {
            $case = $this->lockedCase($actor, $context, $caseId);
            $link = $case->guardianLink()->lockForUpdate()->firstOrFail();
            if ($contactId !== null) {
                $link = $link->supportContacts()->lockForUpdate()->findOrFail($contactId);
            }
            if ($link->status !== 'revoked') {
                $link->update(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $actor->id, 'revocation_reference' => $reference]);
                AuditTrail::record(AuditAction::GuardianLinkRevoked, $actor->id, $link->id, $case->registrationRequest->invitation->localUnit, $context);
            }
        }, 3);
    }

    public function lockedCase(User $actor, AccessContext $context, int $caseId): RepresentationRequest
    {
        $unitId = $this->reviewer($actor, $context)->local_unit_id;
        $case = $this->casesInUnit($unitId)->lockForUpdate()->findOrFail($caseId);
        abort_if($case->registrationRequest->user_id === $actor->id, 403);

        return $case;
    }

    private function grant(User $actor, RepresentationRequest $case, RegistrationRequest $registration, LocalUnit $unit, array $decision): GuardianLink
    {
        $adult = User::whereKey($registration->user_id)->where('is_active', true)
            ->whereNotNull('email_verified_at')->whereNull('demo_code')->lockForUpdate()->first();
        abort_unless($adult, 403);
        $dependent = $this->dependentInUnit($case, $unit->id);
        if (! $dependent) {
            throw ValidationException::withMessages(['decision' => 'O código deste pedido precisa corresponder a um dependente atendido no núcleo.']);
        }
        if (! $adult->person_id) {
            $person = Person::create(['reference' => 'DEMO-T09-ADULTO-'.$adult->id, 'name' => $adult->name]);
            $adult->forceFill(['person_id' => $person->id])->save();
        }
        abort_if($adult->person_id === $dependent->id, 422);
        if (GuardianLink::where('guardian_person_id', $adult->person_id)->where('dependent_person_id', $dependent->id)
            ->where('kind', 'representative')->where('status', 'verified')->whereNull('revoked_at')->exists()) {
            throw ValidationException::withMessages(['decision' => 'Já existe um vínculo conferido para este dependente. Encerre o vínculo anterior antes de substituí-lo.']);
        }

        $powers = [];
        foreach ($decision['powers'] as $value) {
            $powers[FamilyPower::from($value)->column()] = true;
        }
        $timezone = $unit->region->timezone;

        return GuardianLink::create($powers + [
            'guardian_person_id' => $adult->person_id, 'dependent_person_id' => $dependent->id,
            'kind' => 'representative', 'status' => 'verified', 'verified_at' => now(), 'verified_by' => $actor->id,
            'verification_reference' => $decision['decision_reference'],
            'starts_at' => Carbon::parse($decision['starts_on'], $timezone)->startOfDay(),
            'ends_at' => isset($decision['ends_on']) ? Carbon::parse($decision['ends_on'], $timezone)->startOfDay() : null,
        ]);
    }
}
