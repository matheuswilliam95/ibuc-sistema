<?php

namespace App\Announcements;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AnnouncementDelivery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class Inbox
{
    public function __construct(private readonly AccessControl $access, private readonly AudienceResolver $audience) {}

    public function visible(User $actor, AccessContext $context, bool $onlyCurrent = true): Builder
    {
        $binding = $this->access->resolve($actor, $context);
        abort_unless($this->access->permits($actor, $context, AudienceResolver::VIEW), 403);
        $keys = $this->audience->currentKeys($actor, $context, $binding);

        return AnnouncementDelivery::where('user_id', $actor->id)->whereNotNull('delivered_at')
            ->whereJsonContains('contexts', [$context->key()])
            ->when($onlyCurrent, fn (Builder $query) => $query->whereHas('version', fn (Builder $version) => $version->current()))
            ->whereHas('version.targets', fn (Builder $target) => $target->whereIn('scope_key', $keys));
    }

    public function unread(User $actor, AccessContext $context): int
    {
        return $this->visible($actor, $context)->whereNull('opened_at')->count();
    }

    public function pendingAcknowledgements(User $actor, AccessContext $context): Builder
    {
        return $this->visible($actor, $context)->whereHas('participants', fn (Builder $participants) => $participants
            ->forContext($context)->whereHas('obligation', fn (Builder $obligation) => $obligation->whereDoesntHave('receipts')));
    }

    public function open(User $actor, AccessContext $context, string $publicId, int $version): AnnouncementDelivery
    {
        return DB::transaction(function () use ($actor, $context, $publicId, $version) {
            $delivery = $this->visible($actor, $context, onlyCurrent: false)->with('version.announcement.region')
                ->whereHas('version', fn (Builder $query) => $query->where('number', $version)->whereRelation('announcement', 'public_id', $publicId))
                ->firstOrFail();
            if ($delivery->opened_at === null) {
                $firstOpen = AnnouncementDelivery::whereKey($delivery->id)->whereNull('opened_at')->update(['opened_at' => now()]);
                if ($firstOpen === 1) {
                    AuditTrail::record(AuditAction::AnnouncementOpened, $actor->id, $delivery->version_id,
                        $this->access->resolve($actor, $context), $context);
                }
            }

            return $delivery;
        }, 3);
    }
}
