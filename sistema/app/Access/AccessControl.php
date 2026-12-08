<?php

namespace App\Access;

use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\CurriculumEdition;
use App\Models\CurriculumModule;
use App\Models\GuardianLink;
use App\Models\Level;
use App\Models\LocalUnit;
use App\Models\ModuleOffering;
use App\Models\PedagogicalRule;
use App\Models\Person;
use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AccessControl
{
    public const SESSION_KEY = 'ibuc.access_context';

    public function resolve(User $user, AccessContext $context): AccessAssignment|GuardianLink
    {
        abort_unless($context->userId === $user->id, 403);
        $accountQuery = User::whereKey($user->id)->where('is_active', true);
        if (DB::transactionLevel() > 0) {
            $accountQuery->sharedLock();
        }
        $account = $accountQuery->first();
        abort_unless($account, 403);
        if ($context->kind === 'assignment') {
            $query = AccessAssignment::whereKey($context->id)->where('user_id', $account->id)
                ->where('status', 'active')->whereNull('revoked_at')
                ->where('approved_at', '<=', now())->where('starts_at', '<=', now())
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
        } else {
            abort_unless($account->person_id, 403);
            $query = GuardianLink::whereKey($context->id)->where('guardian_person_id', $account->person_id)
                ->where('status', 'verified')->where('can_view', true)->whereNull('revoked_at')
                ->where('verified_at', '<=', now())->where('starts_at', '<=', now())
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
        }
        if (DB::transactionLevel() > 0) {
            $query->sharedLock();
        }
        $binding = $query->first();
        abort_unless($binding, 403);

        return $binding;
    }

    public function current(User $user): AccessContext
    {
        $value = request()->session()->get(self::SESSION_KEY);
        abort_unless(is_array($value) && ($value['user_id'] ?? null) === $user->id
            && in_array($value['kind'] ?? null, ['assignment', 'family'], true)
            && is_int($value['id'] ?? null) && $value['id'] > 0, 403);
        $context = new AccessContext($user->id, $value['kind'], $value['id']);
        $this->resolve($user, $context);

        return $context;
    }

    public function permits(User $user, AccessContext $context, string $ability): bool
    {
        $binding = $this->resolve($user, $context);

        return $binding instanceof GuardianLink ? $ability === 'dependents.view'
            : in_array($ability, RoleCatalog::permissions($binding->role), true);
    }

    public function query(User $user, AccessContext $context, string $model): Builder
    {
        $binding = $this->resolve($user, $context);
        if ($model === Person::class) {
            if ($binding instanceof GuardianLink) {
                return Person::whereKey($binding->dependent_person_id);
            }
            abort_unless($binding->scope !== 'global' && in_array('students.view', RoleCatalog::permissions($binding->role), true), 403);

            return Person::whereHas('classroomLinks', function (Builder $query) use ($user, $context) {
                $query->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                    ->whereIn('classroom_id', $this->query($user, $context, Classroom::class)->select('classrooms.id'));
            });
        }
        abort_unless($binding instanceof AccessAssignment && in_array('structure.view', RoleCatalog::permissions($binding->role), true), 403);
        abort_unless(in_array($model, [Region::class, LocalUnit::class, Classroom::class, ModuleOffering::class, CurriculumEdition::class, CurriculumModule::class, Level::class, PedagogicalRule::class], true), 403);
        $query = $model::query();
        if ($binding->scope === 'global') {
            return $query;
        }
        if ($model === Region::class) {
            return $query->whereKey($binding->region_id);
        }
        $query->where($query->qualifyColumn('region_id'), $binding->region_id);
        if ($model === LocalUnit::class && $binding->local_unit_id) {
            return $query->whereKey($binding->local_unit_id);
        }
        if (in_array($model, [Classroom::class, ModuleOffering::class], true) && $binding->local_unit_id) {
            $query->where('local_unit_id', $binding->local_unit_id);
        }
        if ($binding->scope === 'classroom') {
            $classroom = Classroom::findOrFail($binding->classroom_id);
            if ($model === Classroom::class) {
                $query->whereKey($classroom->id);
            } elseif ($model === ModuleOffering::class) {
                $query->whereKey($classroom->module_offering_id);
            } elseif ($model === CurriculumEdition::class) {
                $query->whereKey($classroom->curriculum_edition_id);
            } elseif (in_array($model, [CurriculumModule::class, Level::class, PedagogicalRule::class], true)) {
                $query->where('curriculum_edition_id', $classroom->curriculum_edition_id);
            }
        }

        return $query;
    }

    public function canView(User $user, AccessContext $context, Model $record): bool
    {
        return $this->query($user, $context, $record::class)->whereKey($record->getKey())->exists();
    }

    public function canCreate(User $user, AccessContext $context, string $type, ?Region $region): bool
    {
        $binding = $this->resolve($user, $context);
        if (! $binding instanceof AccessAssignment) {
            return false;
        }
        if ($type === 'region') {
            return $binding->scope === 'global' && $binding->role === 'global_admin';
        }
        if (! $region || ($binding->scope !== 'global' && $binding->region_id !== $region->id)) {
            return false;
        }
        $ability = match ($type) {
            'unit' => 'organization.manage', 'classroom' => 'classrooms.manage',
            'edition', 'module', 'level', 'rule', 'offering' => 'curriculum.manage',
            default => '',
        };

        return in_array($ability, RoleCatalog::permissions($binding->role), true);
    }

    public function label(User $user, AccessContext $context): string
    {
        $binding = $this->resolve($user, $context);
        if ($binding instanceof GuardianLink) {
            return 'Responsável por '.$binding->dependent->name;
        }
        $scopeLabel = match ($binding->scope) {
            'global' => 'Estrutura global', 'region' => $binding->region->name,
            'unit' => $binding->region->name.' · '.$binding->localUnit->name,
            default => $binding->region->name.' · '.$binding->localUnit->name.' · '.$binding->classroom->name,
        };

        return RoleCatalog::LABELS[$binding->role].' · '.$scopeLabel;
    }

    public function contexts(User $user): array
    {
        abort_unless(User::whereKey($user->id)->where('is_active', true)->exists(), 403);
        $refs = AccessAssignment::where('user_id', $user->id)->pluck('id')->map(fn ($id) => new AccessContext($user->id, 'assignment', $id))->all();
        $personId = User::whereKey($user->id)->value('person_id');
        if ($personId) {
            foreach (GuardianLink::where('guardian_person_id', $personId)->pluck('id') as $id) {
                $refs[] = new AccessContext($user->id, 'family', $id);
            }
        }
        $result = [];
        foreach ($refs as $ref) {
            try {
                $this->resolve($user, $ref);
                $result[] = ['reference' => $ref, 'label' => $this->label($user, $ref)];
            } catch (HttpException $exception) {
                if ($exception->getStatusCode() !== 403) {
                    throw $exception;
                }
            }
        }

        return $result;
    }
}
