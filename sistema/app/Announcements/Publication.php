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
use Illuminate\Validation\ValidationException;

final class Publication
{
    public function __construct(private readonly AudienceResolver $audience, private readonly Acknowledgements $acknowledgements) {}

    public function preview(User $actor, AccessContext $context, array $fields): array
    {
        $targets = $this->audience->selected($actor, $context, $fields['targets']);
        $recipients = $this->audience->recipients($targets, Audience::from($fields['audience']));

        $obligations = ($fields['requires_acknowledgement'] ?? false)
            ? $this->acknowledgements->plan($recipients, array_column($targets, 'scope_key')) : [];

        return ['targets' => $targets, 'recipients' => $recipients, 'obligations' => $obligations,
            'fingerprint' => hash('sha256', json_encode([$targets, $recipients, $obligations], JSON_THROW_ON_ERROR))];
    }

    public function published(User $actor, AccessContext $context, string $key): ?Announcement
    {
        $publisher = $this->audience->publisher($actor, $context);

        return Announcement::publishedBy($actor->id, $publisher->id)->whereRelation('versions', 'publication_key', $key)->first();
    }

    public function materialChange(AnnouncementVersion $base, array $fields): void
    {
        $originalTargets = $base->targets()->pluck('scope_key')->sort()->values()->all();
        $targets = $fields['targets'];
        sort($targets);
        if ($originalTargets === $targets && $base->title === $fields['title'] && $base->body === $fields['body']
            && $base->priority->value === $fields['priority'] && $base->audience->value === $fields['audience']
            && $base->requires_acknowledgement === ($fields['requires_acknowledgement'] ?? false)) {
            throw ValidationException::withMessages(['revision' => 'Altere o aviso antes de publicar uma nova versão.']);
        }
    }

    public function publish(User $actor, AccessContext $context, string $publicId, array $fields, string $reviewedAudience, ?array $revision = null): ?Announcement
    {
        return DB::transaction(function () use ($actor, $context, $publicId, $fields, $reviewedAudience, $revision) {
            $publisher = $this->audience->publisher($actor, $context);
            $existing = $this->published($actor, $context, $publicId);
            if ($existing) {
                return $existing;
            }
            $announcement = $base = null;
            if ($revision) {
                $announcement = Announcement::publishedBy($actor->id, $publisher->id)->where('public_id', $revision['announcement'])
                    ->lockForUpdate()->firstOrFail();
                if ($announcement->versions()->where('publication_key', $publicId)->exists()) {
                    return $announcement;
                }
                $base = $announcement->currentVersion()->firstOrFail();
                abort_unless($base->number === $revision['number'], 409, 'O aviso já tem uma versão mais recente.');
                $fields['requires_acknowledgement'] = $base->requires_acknowledgement || ($fields['requires_acknowledgement'] ?? false);
                $this->materialChange($base, $fields);
            }

            $preview = $this->preview($actor, $context, $fields);
            if ($preview['recipients'] === [] || ! hash_equals($reviewedAudience, $preview['fingerprint'])) {
                return null;
            }

            if (! $announcement) {
                $announcement = Announcement::firstOrCreate(['public_id' => $publicId], ['region_id' => $publisher->region_id,
                    'published_by' => $actor->id, 'publisher_assignment_id' => $publisher->id]);
                abort_unless($announcement->published_by === $actor->id && $announcement->publisher_assignment_id === $publisher->id, 404);
                if (! $announcement->wasRecentlyCreated) {
                    return $announcement;
                }
            }

            $version = AnnouncementVersion::create(['announcement_id' => $announcement->id, 'region_id' => $publisher->region_id,
                'number' => ($base?->number ?? 0) + 1, 'title' => $fields['title'], 'body' => $fields['body'], 'priority' => $fields['priority'],
                'audience' => $fields['audience'], 'published_at' => now(), 'publication_key' => $publicId,
                'requires_acknowledgement' => $fields['requires_acknowledgement'] ?? false]);
            $version->targets()->createMany($preview['targets']);

            foreach (array_chunk($preview['recipients'], 250, true) as $chunk) {
                $deliveries = [];
                foreach ($chunk as $userId => $contexts) {
                    $deliveries[] = ['version_id' => $version->id, 'user_id' => $userId, 'contexts' => json_encode($contexts, JSON_THROW_ON_ERROR)];
                }
                AnnouncementDelivery::insert($deliveries);
            }
            $this->acknowledgements->snapshot($version, $preview['obligations']);
            $version->dispatch()->create(['available_at' => now()]);
            AuditTrail::record($base ? AuditAction::AnnouncementRevised : AuditAction::AnnouncementPublished, $actor->id, $version->id, $publisher, $context);

            return $announcement;
        }, 3);
    }
}
