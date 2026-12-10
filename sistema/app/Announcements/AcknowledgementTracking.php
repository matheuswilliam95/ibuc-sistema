<?php

namespace App\Announcements;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AccessAssignment;
use App\Models\AcknowledgementObligation;
use App\Models\AcknowledgementParticipant;
use App\Models\Classroom;
use App\Models\GuardianLink;
use App\Models\Person;
use App\Models\User;
use App\Representation\FamilyPower;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AcknowledgementTracking
{
    public function __construct(private readonly AudienceResolver $audience, private readonly Acknowledgements $acknowledgements) {}

    public function scope(User $actor, AccessContext $context, ?string $requested): array
    {
        $options = $this->audience->options($actor, $context);
        $key = $requested ?? array_key_first($options);
        abort_unless(isset($options[$key]), 404);

        return ['selected' => $options[$key], 'options' => $options];
    }

    public function obligations(array $scope, ?string $notice = null, ?int $versionNumber = null): Builder
    {
        $classrooms = Classroom::forRegion($scope['region_id']);
        $assignments = AccessAssignment::inEffect()->where('region_id', $scope['region_id']);
        if ($scope['local_unit_id']) {
            $classrooms->where('local_unit_id', $scope['local_unit_id']);
            $assignments->where('local_unit_id', $scope['local_unit_id']);
        }
        if ($scope['classroom_id']) {
            $classrooms->whereKey($scope['classroom_id']);
            $assignments->where('classroom_id', $scope['classroom_id']);
        }
        $people = Person::inClassroomsAt($classrooms->select('classrooms.id'), now())->select('people.id');
        $participants = fn (Builder $query) => $query->whereJsonContains('scope_keys', [$scope['scope_key']]);

        return AcknowledgementObligation::whereHas('version', fn (Builder $version) => $version->where('region_id', $scope['region_id'])
            ->whereHas('announcement', fn (Builder $query) => $query->outsideMinutes()->when($notice, fn (Builder $item) => $item->where('public_id', $notice)))
            ->when($versionNumber, fn (Builder $query) => $query->where('number', $versionNumber), fn (Builder $query) => $query->current()))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $family) => $family->whereIn('dependent_person_id', $people)->whereHas('participants', $participants))
                ->orWhereHas('participants', fn (Builder $staff) => $participants($staff)->whereIn('assignment_id', $assignments->select('id'))));
    }

    public function contacts(AcknowledgementObligation $obligation, array $scope, bool $forReminder = false): Collection
    {
        $targets = $obligation->version->targets()->pluck('scope_key')->all();

        $contacts = $obligation->participants()->whereJsonContains('scope_keys', [$scope['scope_key']])
            ->whereHas('delivery', fn (Builder $delivery) => $delivery->whereNotNull('delivered_at')
                ->whereHas('user', $this->audience->activeAccounts(...)))
            ->with('delivery.user')->orderBy('id')->get()
            ->filter(function (AcknowledgementParticipant $participant) use ($scope, $targets, $forReminder) {
                $actor = $participant->delivery->user;
                $context = $participant->context();
                $binding = $this->acknowledgements->activeBinding($actor, $context);
                if (! $binding || ($forReminder && $binding instanceof GuardianLink && ! $binding->allows(FamilyPower::Confirm))) {
                    return false;
                }
                $keys = $this->audience->currentKeys($actor, $context, $binding, $targets);

                return in_array($scope['scope_key'], $keys, true) && array_intersect($targets, $keys) !== [];
            });

        return ($forReminder ? $contacts : $contacts->unique('delivery.user_id'))->values();
    }

    public function remind(User $operator, AccessContext $context, string $scopeKey, int $obligationId, string $key): void
    {
        DB::transaction(function () use ($operator, $context, $scopeKey, $obligationId, $key) {
            $assignment = $this->audience->publisher($operator, $context);
            $scope = $this->scope($operator, $context, $scopeKey)['selected'];
            $obligation = $this->acknowledgements->lockCurrent($this->obligations($scope)->findOrFail($obligationId));
            $request = ['operator_id' => $operator->id, 'request_key' => $key];
            if ($obligation->reminders()->where($request)->exists()) {
                return;
            }
            abort_if($obligation->receipts()->exists(), 409, 'A ciência já foi confirmada.');
            $recipients = $this->contacts($obligation, $scope, forReminder: true);
            abort_if($recipients->isEmpty(), 409, 'Nenhum destinatário habilitado para confirmar neste escopo.');
            $reminder = $obligation->reminders()->create($request + ['assignment_id' => $assignment->id, 'sent_at' => now()]);
            $reminder->recipients()->attach($recipients->modelKeys());
            AuditTrail::record(AuditAction::AcknowledgementReminded, $operator->id, $reminder->id, $assignment, $context);
        }, 3);
    }

    public function recordCall(User $operator, AccessContext $context, string $scopeKey, int $obligationId, int $contactId, PhoneOutcome $outcome, string $key): void
    {
        DB::transaction(function () use ($operator, $context, $scopeKey, $obligationId, $contactId, $outcome, $key) {
            $assignment = $this->audience->publisher($operator, $context);
            $scope = $this->scope($operator, $context, $scopeKey)['selected'];
            $obligation = $this->acknowledgements->lockCurrent($this->obligations($scope)->findOrFail($obligationId));
            $request = ['operator_id' => $operator->id, 'request_key' => $key];
            $contact = $this->contacts($obligation, $scope)->firstWhere('id', $contactId);
            abort_unless($contact, 404);
            $existing = $obligation->phoneCalls()->where($request)->first();
            if ($existing) {
                abort_unless($existing->participant_id === $contact->id && $existing->outcome === $outcome, 409, 'Abra um novo atendimento para registrar outro resultado.');

                return;
            }
            $call = $obligation->phoneCalls()->create($request + [
                'participant_id' => $contact->id, 'assignment_id' => $assignment->id, 'outcome' => $outcome, 'recorded_at' => now(),
            ]);
            AuditTrail::record(AuditAction::AcknowledgementPhoneRecorded, $operator->id, $call->id, $assignment, $context);
        }, 3);
    }
}
