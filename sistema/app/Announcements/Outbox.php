<?php

namespace App\Announcements;

use App\Models\Announcement;
use App\Models\AnnouncementDispatch;
use App\Models\AnnouncementVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class Outbox
{
    public function __construct(private readonly AudienceResolver $audience) {}

    public function deliver(int $versionId): bool
    {
        try {
            return DB::transaction(function () use ($versionId) {
                $task = AnnouncementDispatch::whereKey($versionId)->whereNull('processed_at')->where('available_at', '<=', now())
                    ->lock('for update skip locked')->first();
                if (! $task) {
                    return false;
                }

                $version = AnnouncementVersion::with('targets')->findOrFail($versionId);
                Announcement::whereKey($version->announcement_id)->sharedLock()->firstOrFail();
                $eligible = AnnouncementVersion::current()->whereKey($version->id)->exists()
                    ? $this->audience->recipients($version->targets->toArray(), $version->audience) : [];
                $instant = now();
                foreach ($version->deliveries()->orderBy('id')->get() as $delivery) {
                    $stillEligible = array_intersect($delivery->contexts, $eligible[$delivery->user_id] ?? []) !== [];
                    $delivery->update([$stillEligible ? 'delivered_at' : 'suppressed_at' => $instant]);
                }
                $task->update(['processed_at' => $instant, 'attempts' => $task->attempts + 1]);

                return true;
            }, 3);
        } catch (Throwable $exception) {
            AnnouncementDispatch::whereKey($versionId)->whereNull('processed_at')
                ->increment('attempts', 1, ['last_failure_at' => now(), 'available_at' => now()->addMinute()]);
            Log::warning('A entrega interna de um aviso será tentada novamente.', ['version_id' => $versionId, 'error' => $exception::class]);

            return false;
        }
    }

    public function drain(int $limit = 20): int
    {
        $ready = AnnouncementDispatch::whereNull('processed_at')->where('available_at', '<=', now())
            ->orderBy('available_at')->orderBy('version_id')->limit($limit)->pluck('version_id');

        return $ready->filter(fn (int $id) => $this->deliver($id))->count();
    }
}
