<?php

namespace App\Announcements;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AccessAssignment;
use App\Models\AcknowledgementObligation;
use App\Models\Announcement;
use App\Models\AnnouncementVersion;
use App\Models\GuardianLink;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class Acknowledgements
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AudienceResolver $audience,
        private readonly Inbox $inbox,
    ) {}

    public function plan(array $recipients, array $targetKeys): array
    {
        $users = User::whereKey(array_keys($recipients))->get()->keyBy('id');
        $plan = [];
        foreach ($recipients as $userId => $contexts) {
            $actor = $users->get($userId);
            if (! $actor) {
                continue;
            }
            foreach ($contexts as $key) {
                [, $kind, $bindingId] = explode(':', $key);
                $context = new AccessContext($userId, $kind, (int) $bindingId);
                $binding = $this->activeBinding($actor, $context);
                if ($binding === null) {
                    continue;
                }
                $keys = $this->audience->currentKeys($actor, $context, $binding, $targetKeys);
                if (array_intersect($keys, $targetKeys) === []) {
                    continue;
                }
                sort($keys);
                $dependent = $binding instanceof GuardianLink ? $binding->dependent_person_id : null;
                $subject = $dependent ? 'family:'.$dependent : 'staff:'.$userId;
                $plan[$subject]['subject'] = $dependent ? ['dependent_person_id' => $dependent] : ['staff_user_id' => $userId];
                $plan[$subject]['participants'][] = [
                    'user_id' => $userId, 'guardian_link_id' => $dependent ? $binding->id : null,
                    'assignment_id' => $dependent ? null : $binding->id, 'scope_keys' => $keys,
                ];
            }
        }

        return $plan;
    }

    public function snapshot(AnnouncementVersion $version, array $plan): void
    {
        $deliveries = $version->deliveries()->pluck('id', 'user_id');
        foreach ($plan as $item) {
            $obligation = $version->obligations()->create($item['subject']);
            foreach ($item['participants'] as $participant) {
                $obligation->participants()->create($participant + ['delivery_id' => $deliveries[$participant['user_id']]]);
            }
        }
    }

    public function canConfirm(User $actor, AccessContext $context): bool
    {
        return $this->access->permits($actor, $context, $context->kind === 'family'
            ? 'acknowledgements.confirm' : AudienceResolver::VIEW);
    }

    public function confirm(User $actor, AccessContext $context, string $publicId, int $number, int $obligationId): void
    {
        DB::transaction(function () use ($actor, $context, $publicId, $number, $obligationId) {
            abort_unless($this->canConfirm($actor, $context), 403);
            $delivery = $this->inbox->visible($actor, $context, onlyCurrent: false)
                ->whereHas('version', fn ($version) => $version->where('number', $number)
                    ->whereRelation('announcement', 'public_id', $publicId))->with('version')->firstOrFail();
            $participant = $delivery->participants()->forContext($context)->where('obligation_id', $obligationId)->firstOrFail();
            $obligation = $this->lockCurrent($participant->obligation);
            $binding = $this->access->resolve($actor, $context);
            abort_unless($binding instanceof GuardianLink
                ? $binding->dependent_person_id === $obligation->dependent_person_id
                : $obligation->staff_user_id === $actor->id, 403);

            $receipt = $obligation->receipts()->firstOrCreate(['actor_id' => $actor->id], [
                'participant_id' => $participant->id, 'confirmed_at' => now(),
            ]);
            if ($receipt->wasRecentlyCreated) {
                AuditTrail::record(AuditAction::AcknowledgementConfirmed, $actor->id, $receipt->id, $binding, $context);
            }
        }, 3);
    }

    public function lockCurrent(AcknowledgementObligation $obligation): AcknowledgementObligation
    {
        // Revisions hold an exclusive lock on the same announcement before creating the next version.
        Announcement::whereKey($obligation->version->announcement_id)->sharedLock()->firstOrFail();
        abort_unless(AnnouncementVersion::current()->whereKey($obligation->version_id)->exists(), 409, 'Uma nova versão deste aviso foi publicada.');

        return AcknowledgementObligation::whereKey($obligation->id)->lockForUpdate()->firstOrFail();
    }

    public function activeBinding(User $actor, AccessContext $context): AccessAssignment|GuardianLink|null
    {
        try {
            return $this->access->resolve($actor, $context);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 403) {
                throw $exception;
            }

            return null;
        }
    }
}
