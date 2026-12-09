<?php

namespace App\Announcements;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\Announcement;
use App\Models\AnnouncementDelivery;
use App\Models\AnnouncementVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Publication
{
    public function __construct(private readonly AudienceResolver $audience) {}

    public function preview(User $actor, AccessContext $context, array $fields): array
    {
        $targets = $this->audience->selected($actor, $context, $fields['targets']);
        $recipients = $this->audience->recipients($targets, Audience::from($fields['audience']));

        return ['targets' => $targets, 'recipients' => $recipients,
            'fingerprint' => hash('sha256', json_encode([$targets, $recipients], JSON_THROW_ON_ERROR))];
    }

    public function publish(User $actor, AccessContext $context, string $publicId, array $fields, string $reviewedAudience): ?Announcement
    {
        return DB::transaction(function () use ($actor, $context, $publicId, $fields, $reviewedAudience) {
            $publisher = $this->audience->publisher($actor, $context);
            $existing = Announcement::publishedBy($actor->id, $publisher->id)->where('public_id', $publicId)->first();
            if ($existing) {
                return $existing;
            }

            $preview = $this->preview($actor, $context, $fields);
            if ($preview['recipients'] === [] || ! hash_equals($reviewedAudience, $preview['fingerprint'])) {
                return null;
            }

            $announcement = Announcement::firstOrCreate(['public_id' => $publicId], ['region_id' => $publisher->region_id,
                'published_by' => $actor->id, 'publisher_assignment_id' => $publisher->id]);
            abort_unless($announcement->published_by === $actor->id && $announcement->publisher_assignment_id === $publisher->id, 404);
            if (! $announcement->wasRecentlyCreated) {
                return $announcement;
            }

            $version = AnnouncementVersion::create(['announcement_id' => $announcement->id, 'region_id' => $publisher->region_id,
                'number' => 1, 'title' => $fields['title'], 'body' => $fields['body'], 'priority' => $fields['priority'],
                'audience' => $fields['audience'], 'published_at' => now()]);
            $version->targets()->createMany($preview['targets']);

            foreach (array_chunk($preview['recipients'], 250, true) as $chunk) {
                $deliveries = [];
                foreach ($chunk as $userId => $contexts) {
                    $deliveries[] = ['version_id' => $version->id, 'user_id' => $userId, 'contexts' => json_encode($contexts, JSON_THROW_ON_ERROR)];
                }
                AnnouncementDelivery::insert($deliveries);
            }
            $version->dispatch()->create(['available_at' => now()]);
            AuditTrail::record(AuditAction::AnnouncementPublished, $actor->id, $version->id, $publisher, $context);

            return $announcement;
        }, 3);
    }
}
