<?php

namespace App\Announcements;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\Announcement;
use App\Models\AnnouncementDelivery;
use App\Models\AnnouncementVersion;
use App\Models\CalendarEvent;
use App\Models\CalendarOccurrence;
use App\Models\CalendarOccurrenceChange;
use App\Models\Classroom;
use App\Models\Region;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Publication
{
    public function __construct(
        private readonly AudienceResolver $audience,
        private readonly Acknowledgements $acknowledgements,
        private readonly Attachments $attachments,
    ) {}

    public function preview(User $actor, AccessContext $context, array $fields, bool $lock = false): array
    {
        $targets = $this->audience->selected($actor, $context, $fields['targets']);
        $audience = Audience::from($fields['audience']);
        $attachments = $this->attachments->selected($actor, $context, $fields['attachments'] ?? [], $audience, $targets, $lock);
        $recipients = $this->audience->recipients($targets, $audience);

        $obligations = ($fields['requires_acknowledgement'] ?? false)
            ? $this->acknowledgements->plan($recipients, array_column($targets, 'scope_key')) : [];

        return ['targets' => $targets, 'recipients' => $recipients, 'obligations' => $obligations, 'attachments' => $attachments,
            'fingerprint' => hash('sha256', json_encode([$targets, $recipients, $obligations, $attachments->modelKeys()], JSON_THROW_ON_ERROR))];
    }

    public function published(User $actor, AccessContext $context, string $key): ?Announcement
    {
        $publisher = $this->audience->publisher($actor, $context);

        return Announcement::publishedBy($actor->id, $publisher->id)->outsideMinutes()->whereNull('calendar_cancellation_id')
            ->whereRelation('versions', 'publication_key', $key)->first();
    }

    public function materialChange(AnnouncementVersion $base, array $fields): void
    {
        $originalTargets = $base->targets()->pluck('scope_key')->sort()->values()->all();
        $targets = $fields['targets'];
        sort($targets);
        $originalAttachments = $base->attachments()->orderBy('private_files.public_id')->pluck('private_files.public_id')->all();
        $attachments = $fields['attachments'] ?? [];
        sort($attachments);
        if ($originalTargets === $targets && $base->title === $fields['title'] && $base->body === $fields['body']
            && $base->priority->value === $fields['priority'] && $base->audience->value === $fields['audience']
            && $base->kind->value === ($fields['kind'] ?? AnnouncementKind::Notice->value) && $originalAttachments === $attachments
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
                $announcement = Announcement::publishedBy($actor->id, $publisher->id)->outsideMinutes()
                    ->whereNull('calendar_cancellation_id')->where('public_id', $revision['announcement'])
                    ->lockForUpdate()->firstOrFail();
                if ($announcement->versions()->where('publication_key', $publicId)->exists()) {
                    return $announcement;
                }
                $base = $announcement->currentVersion()->firstOrFail();
                abort_unless($base->number === $revision['number'], 409, 'O aviso já tem uma versão mais recente.');
                $fields['requires_acknowledgement'] = $base->requires_acknowledgement || ($fields['requires_acknowledgement'] ?? false);
                $this->materialChange($base, $fields);
            }

            $preview = $this->preview($actor, $context, $fields, lock: true);
            if ($preview['recipients'] === [] || ! hash_equals($reviewedAudience, $preview['fingerprint'])) {
                return null;
            }

            if (! $announcement) {
                $announcement = Announcement::firstOrCreate(['public_id' => $publicId], ['region_id' => $publisher->region_id,
                    'published_by' => $actor->id, 'publisher_assignment_id' => $publisher->id]);
                abort_unless($announcement->published_by === $actor->id && $announcement->publisher_assignment_id === $publisher->id
                    && $announcement->calendar_cancellation_id === null && $announcement->meeting_occurrence_id === null, 404);
                if (! $announcement->wasRecentlyCreated) {
                    return $announcement;
                }
            }

            $version = $this->queueVersion($announcement, [
                'number' => ($base?->number ?? 0) + 1, 'title' => $fields['title'], 'body' => $fields['body'], 'priority' => $fields['priority'],
                'audience' => $fields['audience'], 'published_at' => now(), 'publication_key' => $publicId,
                'kind' => $fields['kind'] ?? AnnouncementKind::Notice->value,
                'requires_acknowledgement' => $fields['requires_acknowledgement'] ?? false,
            ], $preview['targets'], $preview['recipients'], $preview['obligations']);
            $version->attachments()->attach($preview['attachments']->modelKeys(), ['region_id' => $version->region_id]);
            AuditTrail::record($base ? AuditAction::AnnouncementRevised : AuditAction::AnnouncementPublished, $actor->id, $version->id, $publisher, $context);

            return $announcement;
        }, 3);
    }

    public function queueCalendarCancellation(CalendarOccurrenceChange $change, CalendarOccurrence $date, User $actor, AccessContext $context): void
    {
        $event = $date->event;
        $regions = Region::query()->when($event->region_id !== null, fn ($query) => $query->whereKey($event->region_id))->lazyById();
        $originTime = $date->starts_at->setTimezone($event->timezone)->format('d/m/Y \à\s H:i');
        $title = $date->title();
        foreach ($regions as $region) {
            $targets = $this->calendarTargets($event, $region);
            $recipients = $this->audience->recipients($targets, $event->audience);
            if ($recipients === []) {
                continue;
            }
            $publicId = (string) Str::uuid();
            $notice = Announcement::create(['public_id' => $publicId, 'region_id' => $region->id,
                'published_by' => $actor->id, 'publisher_assignment_id' => $context->id, 'calendar_cancellation_id' => $change->id]);
            $version = $this->queueVersion($notice, [
                'number' => 1, 'title' => Str::limit('Cancelado: '.$title, 140, ''),
                'body' => "O evento {$title} de {$originTime} ({$event->timezone}) foi cancelado.\n\n".$change->data['reason'],
                'priority' => Priority::Important, 'audience' => $event->audience, 'published_at' => now(),
                'publication_key' => $publicId, 'requires_acknowledgement' => true,
            ], $targets, $recipients, $this->acknowledgements->plan($recipients, array_column($targets, 'scope_key')));
            AuditTrail::record(AuditAction::AnnouncementPublished, $actor->id, $version->id, $event->origin() ?? $region, $context);
        }
    }

    public function queueMeetingDecision(Announcement $notice, CalendarOccurrence $date, int $number, array $fields, array $recipients): AnnouncementVersion
    {
        $targets = $this->calendarTargets($date->event);
        $obligations = $this->acknowledgements->plan($recipients, array_column($targets, 'scope_key'));
        abort_unless(count($obligations) === count($recipients), 409, 'Os destinatários mudaram. Confira a lista antes de publicar.');

        return $this->queueVersion($notice, ['number' => $number, 'title' => $fields['title'], 'body' => $fields['body'],
            'priority' => Priority::Important, 'audience' => Audience::Staff, 'published_at' => now(),
            'publication_key' => $fields['request_key'], 'requires_acknowledgement' => true], $targets, $recipients, $obligations);
    }

    private function calendarTargets(CalendarEvent $event, ?Region $region = null): array
    {
        $targets = $event->recipientClassrooms->sortBy('id')->map(fn (Classroom $classroom) => [
            'region_id' => $classroom->region_id, 'local_unit_id' => $classroom->local_unit_id, 'classroom_id' => $classroom->id,
            'scope_key' => 'classroom:'.$classroom->id, 'label' => $classroom->name,
        ])->values()->all();

        return $targets ?: [[
            'region_id' => $event->region_id ?? $region->id, 'local_unit_id' => $event->local_unit_id, 'classroom_id' => $event->classroom_id,
            'scope_key' => $event->region_id === null ? 'region:'.$region->id : $event->scope_key,
            'label' => $event->region_id === null ? $region->name : $event->scope_label,
        ]];
    }

    private function queueVersion(Announcement $notice, array $fields, array $targets, array $recipients, array $obligations): AnnouncementVersion
    {
        $version = $notice->versions()->create(['region_id' => $notice->region_id] + $fields);
        $version->targets()->createMany($targets);
        foreach (array_chunk($recipients, 250, true) as $chunk) {
            $deliveries = [];
            foreach ($chunk as $userId => $contexts) {
                $deliveries[] = ['version_id' => $version->id, 'user_id' => $userId, 'contexts' => json_encode($contexts, JSON_THROW_ON_ERROR)];
            }
            AnnouncementDelivery::insert($deliveries);
        }
        $this->acknowledgements->snapshot($version, $obligations);
        $version->dispatch()->create(['available_at' => now()]);

        return $version;
    }
}
