<?php

namespace App\Topics;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\DemoAccounts;
use App\Models\Classroom;
use App\Models\ClassroomTopic;
use App\Models\GuardianLink;
use App\Models\TopicConversation;
use App\Models\TopicReport;
use App\Models\User;
use App\Profiles\StudentProfiles;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class TopicAccess
{
    public const VIEW = 'topics.view';

    public const PUBLISH = 'topics.publish';

    public const CONVERSE = 'topics.converse';

    public const MODERATE = 'topics.moderate';

    public function __construct(private readonly AccessControl $access, private readonly StudentProfiles $students) {}

    public function classrooms(User $actor, AccessContext $context, string $ability = self::VIEW): Builder
    {
        abort_unless($this->access->permits($actor, $context, $ability), 403);
        $binding = $this->access->resolve($actor, $context);

        return $binding instanceof GuardianLink
            ? $this->students->classrooms($actor, $context, $binding->dependent, $binding)
            : $this->access->query($actor, $context, Classroom::class);
    }

    public function topics(User $actor, AccessContext $context, string $ability = self::VIEW): Builder
    {
        return ClassroomTopic::whereIn('classroom_id', $this->classrooms($actor, $context, $ability)->select('classrooms.id'))
            ->when($ability !== self::MODERATE, fn (Builder $query) => $query->whereNull('hidden_at'));
    }

    public function conversations(User $actor, AccessContext $context): Builder
    {
        return TopicConversation::whereIn('topic_id', $this->topics($actor, $context, self::CONVERSE)->select('id'))
            ->when($context->kind === 'family', fn (Builder $query) => $query
                ->where('family_user_id', $actor->id)->where('guardian_link_id', $context->id));
    }

    public function reports(User $actor, AccessContext $context): Builder
    {
        return TopicReport::whereIn('topic_id', $this->topics($actor, $context, self::MODERATE)->select('id'));
    }

    public function familyStillEligible(TopicConversation $conversation, ClassroomTopic $topic): bool
    {
        $family = $conversation->familyUser()->firstOrFail();
        if (! $family->hasVerifiedEmail() && ! isset(DemoAccounts::NAMES[$family->demo_code])) {
            return false;
        }

        try {
            $context = new AccessContext($family->id, 'family', $conversation->guardian_link_id);

            return $this->classrooms($family, $context, self::CONVERSE)->whereKey($topic->classroom_id)->exists();
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 403) {
                throw $exception;
            }

            return false;
        }
    }
}
