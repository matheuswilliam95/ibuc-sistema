<?php

namespace App\Topics;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\ClassroomTopic;
use App\Models\TopicConversation;
use App\Models\TopicReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TopicActions
{
    public function __construct(private readonly TopicAccess $access) {}

    public function publish(User $actor, AccessContext $context, array $fields): ClassroomTopic
    {
        return DB::transaction(function () use ($actor, $context, $fields) {
            $classroom = $this->access->classrooms($actor, $context, TopicAccess::PUBLISH)
                ->whereKey($fields['classroom_id'])->firstOrFail();
            $topic = ClassroomTopic::firstOrCreate(['public_id' => $fields['request_key']], [
                'classroom_id' => $classroom->id, 'local_unit_id' => $classroom->local_unit_id, 'region_id' => $classroom->region_id,
                'author_id' => $actor->id, 'assignment_id' => $context->id, 'title' => $fields['title'], 'body' => $fields['body'],
                'published_at' => now(),
            ]);
            abort_unless($topic->author_id === $actor->id && $topic->assignment_id === $context->id && $topic->classroom_id === $classroom->id, 404);
            abort_unless($topic->title === $fields['title'] && $topic->body === $fields['body'], 409, 'Abra um novo formulário para publicar outro tópico.');
            if ($topic->wasRecentlyCreated) {
                AuditTrail::record(AuditAction::TopicPublished, $actor->id, $topic->id, $classroom, $context);
            }

            return $topic;
        }, 3);
    }

    public function send(User $actor, AccessContext $context, string $topicId, ?string $conversationId, array $fields): TopicConversation
    {
        return DB::transaction(function () use ($actor, $context, $topicId, $conversationId, $fields) {
            $topic = $this->lockTopic($actor, $context, $topicId, TopicAccess::CONVERSE);
            if ($conversationId) {
                $conversation = $this->access->conversations($actor, $context)->where('topic_id', $topic->id)
                    ->where('public_id', $conversationId)->firstOrFail();
            } else {
                abort_unless($context->kind === 'family', 403);
                abort_unless($topic->acceptsReplies(), 409, 'As respostas deste tópico estão encerradas.');
                $conversation = $topic->conversations()->firstOrCreate([
                    'family_user_id' => $actor->id, 'guardian_link_id' => $context->id,
                ], ['public_id' => (string) Str::uuid(), 'last_message_at' => now()]);
            }
            if ($context->kind === 'assignment') {
                abort_unless($this->access->familyStillEligible($conversation, $topic), 409, 'O vínculo desta conversa com a turma encerrou.');
            }
            $request = ['author_id' => $actor->id, 'request_key' => $fields['request_key']];
            $assignmentId = $context->kind === 'assignment' ? $context->id : null;
            $existing = $conversation->messages()->where($request)->first();
            if ($existing) {
                abort_unless($existing->body === $fields['body'] && $existing->assignment_id === $assignmentId, 409, 'Abra uma nova resposta para enviar outro texto.');

                return $conversation;
            }
            abort_unless($topic->acceptsReplies(), 409, 'As respostas deste tópico estão encerradas.');
            $instant = now();
            $message = $conversation->messages()->create($request + [
                'topic_id' => $topic->id, 'assignment_id' => $assignmentId, 'body' => $fields['body'], 'sent_at' => $instant,
            ]);
            $conversation->update(['last_message_at' => $instant]);
            AuditTrail::record(AuditAction::TopicMessageSent, $actor->id, $message->id, $topic->classroom, $context);

            return $conversation;
        }, 3);
    }

    public function report(User $actor, AccessContext $context, string $topicId, ?string $conversationId, ?int $messageId, array $fields): void
    {
        DB::transaction(function () use ($actor, $context, $topicId, $conversationId, $messageId, $fields) {
            $topic = $this->lockTopic($actor, $context, $topicId, TopicAccess::VIEW);
            if ($messageId !== null) {
                $conversation = $this->access->conversations($actor, $context)->where('topic_id', $topic->id)
                    ->where('public_id', $conversationId)->firstOrFail();
                $conversation->messages()->whereNull('hidden_at')->findOrFail($messageId);
            }
            $report = $topic->reports()->firstOrCreate(['message_id' => $messageId, 'reporter_id' => $actor->id], [
                'public_id' => (string) Str::uuid(), 'reporter_guardian_link_id' => $context->kind === 'family' ? $context->id : null,
                'reporter_assignment_id' => $context->kind === 'assignment' ? $context->id : null,
                'reason' => $fields['reason'], 'details' => $fields['details'] ?? null, 'submitted_at' => now(),
            ]);
            if ($report->wasRecentlyCreated) {
                AuditTrail::record(AuditAction::TopicReported, $actor->id, $report->id, $topic->classroom, $context);
            }
        }, 3);
    }

    public function changeTopic(User $actor, AccessContext $context, string $topicId, TopicChange $change): void
    {
        DB::transaction(function () use ($actor, $context, $topicId, $change) {
            $topic = $this->lockTopic($actor, $context, $topicId, TopicAccess::MODERATE);
            $column = $change->column();
            if (($topic->{$column} !== null) !== $change->setsTimestamp()) {
                $topic->update([$column => $change->setsTimestamp() ? now() : null]);
                AuditTrail::record($change->auditAction(), $actor->id, $topic->id, $topic->classroom, $context);
            }
        }, 3);
    }

    public function reviewReport(User $actor, AccessContext $context, string $reportId, string $decision): void
    {
        DB::transaction(function () use ($actor, $context, $reportId, $decision) {
            [$report, $topic] = $this->lockReport($actor, $context, $reportId);
            if ($report->reviewed_at) {
                abort_unless($report->decision === $decision, 409, 'A denúncia já foi analisada.');

                return;
            }
            $instant = now();
            if ($decision === 'hide') {
                $content = $report->message ?? $topic;
                $content->update(['hidden_at' => $content->hidden_at ?? $instant]);
            }
            $report->update(['decision' => $decision, 'reviewed_by' => $actor->id, 'review_assignment_id' => $context->id, 'reviewed_at' => $instant]);
            AuditTrail::record(AuditAction::TopicReportReviewed, $actor->id, $report->id, $topic->classroom, $context);
        }, 3);
    }

    public function restoreMessage(User $actor, AccessContext $context, string $reportId): void
    {
        DB::transaction(function () use ($actor, $context, $reportId) {
            [$report, $topic] = $this->lockReport($actor, $context, $reportId);
            abort_unless($report->reviewed_at && $report->message_id, 404);
            if ($report->message->hidden_at) {
                $report->message->update(['hidden_at' => null]);
                AuditTrail::record(AuditAction::TopicMessageRestored, $actor->id, $report->message_id, $topic->classroom, $context);
            }
        }, 3);
    }

    private function lockTopic(User $actor, AccessContext $context, string $id, string $ability): ClassroomTopic
    {
        return $this->access->topics($actor, $context, $ability)->where('public_id', $id)->lockForUpdate()->firstOrFail();
    }

    private function lockReport(User $actor, AccessContext $context, string $id): array
    {
        $report = $this->access->reports($actor, $context)->where('public_id', $id)->firstOrFail();
        $topic = $this->access->topics($actor, $context, TopicAccess::MODERATE)->whereKey($report->topic_id)->lockForUpdate()->firstOrFail();

        return [TopicReport::whereKey($report->id)->lockForUpdate()->firstOrFail(), $topic];
    }
}
