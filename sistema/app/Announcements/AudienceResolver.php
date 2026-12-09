<?php

namespace App\Announcements;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\DemoAccounts;
use App\Access\RoleCatalog;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\Person;
use App\Models\User;
use App\Profiles\StudentProfiles;
use App\Representation\FamilyPower;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AudienceResolver
{
    public const PUBLISH = 'announcements.publish';

    public const VIEW = 'announcements.view';

    public function __construct(private readonly AccessControl $access, private readonly StudentProfiles $students) {}

    public function publisher(User $actor, AccessContext $context): AccessAssignment
    {
        $binding = $this->access->resolve($actor, $context);
        abort_unless($binding instanceof AccessAssignment && $binding->region_id !== null
            && in_array(self::PUBLISH, RoleCatalog::permissions($binding->role), true), 403);

        return $binding;
    }

    public function options(User $actor, AccessContext $context): array
    {
        $binding = $this->publisher($actor, $context);
        $options = [];
        if ($binding->scope === 'region') {
            $options[] = $this->target($binding->region_id, null, null, $binding->region->name);
        }
        if (in_array($binding->scope, ['region', 'unit'], true)) {
            foreach ($this->access->query($actor, $context, LocalUnit::class)->orderBy('name')->orderBy('id')->get() as $unit) {
                $options[] = $this->target($unit->region_id, $unit->id, null, $unit->name);
            }
        }
        foreach ($this->access->query($actor, $context, Classroom::class)->with(['localUnit:id,name', 'offering:id,name'])
            ->orderBy('name')->orderBy('id')->get() as $classroom) {
            $options[] = $this->target($classroom->region_id, $classroom->local_unit_id, $classroom->id,
                $classroom->name.' · '.$classroom->localUnit->name.' · '.$classroom->offering->name);
        }

        return array_column($options, null, 'scope_key');
    }

    public function selected(User $actor, AccessContext $context, array $selection): array
    {
        $options = $this->options($actor, $context);
        $targets = Arr::only($options, $selection);
        if ($targets === [] || count($targets) !== count($selection)) {
            throw ValidationException::withMessages(['targets' => 'Escolha públicos disponíveis no seu contexto.']);
        }

        return array_values($targets);
    }

    /** @return array<int, list<string>> */
    public function recipients(array $targets, Audience $audience): array
    {
        $keys = array_column($targets, 'scope_key');
        $regionId = $targets[0]['region_id'];
        $recipients = [];
        if ($audience !== Audience::Families) {
            $assignments = AccessAssignment::inEffect()->where('region_id', $regionId)
                ->whereHas('user', $this->activeAccounts(...))->with('user')->get();
            foreach ($assignments as $assignment) {
                if (array_intersect($keys, $this->assignmentKeys($assignment)) !== []) {
                    $context = new AccessContext($assignment->user_id, 'assignment', $assignment->id);
                    $this->includeIfEligible($recipients, $assignment->user, $context, $keys);
                }
            }
        }

        if ($audience !== Audience::Staff) {
            $classrooms = $this->coveredClassrooms($targets);
            $people = Person::inClassroomsAt($classrooms->select('classrooms.id'), now())->select('people.id');
            $links = GuardianLink::inEffect()->withPower(FamilyPower::View)->whereIn('dependent_person_id', $people)->get();
            $accounts = $this->activeAccounts(User::whereIn('person_id', $links->pluck('guardian_person_id')->unique()))
                ->get()->groupBy('person_id');
            foreach ($links as $link) {
                foreach ($accounts->get($link->guardian_person_id, []) as $account) {
                    $context = new AccessContext($account->id, 'family', $link->id);
                    $this->includeIfEligible($recipients, $account, $context, $keys);
                }
            }
        }

        ksort($recipients);
        foreach ($recipients as &$contexts) {
            sort($contexts);
        }

        return $recipients;
    }

    public function currentKeys(User $actor, AccessContext $context, AccessAssignment|GuardianLink $binding, array $targets = []): array
    {
        if ($binding instanceof AccessAssignment) {
            return $this->assignmentKeys($binding);
        }
        if (! $binding->allows(FamilyPower::View)) {
            return [];
        }

        return $this->students->classrooms($actor, $context, $binding->dependent, $binding)
            ->get(['id', 'region_id', 'local_unit_id'])
            ->map(fn (Classroom $classroom) => $this->scopeKeys($classroom->region_id, $classroom->local_unit_id, $classroom->id))
            ->filter(fn (array $keys) => $targets === [] || array_intersect($keys, $targets) !== [])
            ->flatten()
            ->unique()->values()->all();
    }

    private function includeIfEligible(array &$recipients, User $actor, AccessContext $context, array $targets): void
    {
        try {
            $binding = $this->access->resolve($actor, $context);
            if (array_intersect($targets, $this->currentKeys($actor, $context, $binding)) !== []) {
                $recipients[$actor->id][] = $context->key();
            }
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 403) {
                throw $exception;
            }
        }
    }

    public function activeAccounts(Builder $query): Builder
    {
        return $query->where('is_active', true)->where(fn (Builder $account) => $account
            ->where(fn (Builder $native) => $native->whereNull('demo_code')->whereNotNull('email_verified_at'))
            ->orWhereIn('demo_code', array_keys(DemoAccounts::NAMES)));
    }

    private function coveredClassrooms(array $targets): Builder
    {
        $regionId = $targets[0]['region_id'];
        $query = Classroom::forRegion($regionId);
        if (in_array('region:'.$regionId, array_column($targets, 'scope_key'), true)) {
            return $query;
        }

        return $query->where(fn (Builder $scope) => $scope
            ->whereIn('id', array_filter(array_column($targets, 'classroom_id')))
            ->orWhereIn('local_unit_id', array_column(array_filter($targets, fn ($target) => $target['classroom_id'] === null), 'local_unit_id')));
    }

    private function assignmentKeys(AccessAssignment $assignment): array
    {
        if ($assignment->region_id === null || ! in_array(self::VIEW, RoleCatalog::permissions($assignment->role), true)) {
            return [];
        }

        return $this->scopeKeys($assignment->region_id, $assignment->local_unit_id, $assignment->classroom_id);
    }

    private function scopeKeys(int $region, ?int $unit, ?int $classroom): array
    {
        return array_values(array_filter(['region:'.$region, $unit ? 'unit:'.$unit : null, $classroom ? 'classroom:'.$classroom : null]));
    }

    private function target(int $region, ?int $unit, ?int $classroom, string $label): array
    {
        $scopes = $this->scopeKeys($region, $unit, $classroom);

        return ['region_id' => $region, 'local_unit_id' => $unit, 'classroom_id' => $classroom, 'scope_key' => end($scopes), 'label' => $label];
    }
}
