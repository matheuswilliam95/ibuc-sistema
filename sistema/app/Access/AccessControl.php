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
use App\Representation\FamilyPower;
use App\Support\EvaluationEnvironment;
use App\Treasury\TreasuryAccess;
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
        abort_unless($account && ($account->demo_code === null || EvaluationEnvironment::examplesEnabled())
            && (! $account->isPilotProvisioned() || $account->hasAccessEmail()), 403);
        if ($context->kind === 'assignment') {
            $query = $this->professionalAssignments($account)->inEffect()->whereKey($context->id);
        } else {
            abort_unless($account->person_id, 403);
            $query = $this->familyLinks($account)->whereKey($context->id);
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
        if ($binding instanceof GuardianLink) {
            $power = FamilyPower::forAbility($ability);

            return $power !== null && $binding->allows($power);
        }
        if ($ability === 'representation.verify') {
            return $user->demo_code === null && $user->hasAccessEmail() && $binding->role === 'secretary'
                && $binding->representation_designated_at !== null && $binding->representation_designated_at <= now();
        }

        if (str_starts_with($ability, 'finance.')) {
            return TreasuryAccess::allows($binding, $ability);
        }

        return in_array($ability, RoleCatalog::permissions($binding->role), true);
    }

    public function permitsForDependent(User $user, AccessContext $context, FamilyPower $power, int $dependentId): bool
    {
        $binding = $this->resolve($user, $context);

        return $binding instanceof GuardianLink && $binding->dependent_person_id === $dependentId && $binding->allows($power);
    }

    public function query(User $user, AccessContext $context, string $model): Builder
    {
        $binding = $this->resolve($user, $context);
        if ($model === Person::class) {
            if ($binding instanceof GuardianLink) {
                abort_unless($binding->allows(FamilyPower::View), 403);

                return Person::whereKey($binding->dependent_person_id);
            }
            abort_unless($binding->scope !== 'global' && in_array('students.view', RoleCatalog::permissions($binding->role), true), 403);

            return Person::inClassroomsAt($this->query($user, $context, Classroom::class)->select('classrooms.id'), now());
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
        if ($model === Level::class && $binding->local_unit_id) {
            $query->forUnit($binding->local_unit_id);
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
            'edition', 'module', 'level', 'rule' => 'curriculum.manage',
            'offering' => 'offerings.create',
            default => '',
        };

        return in_array($ability, RoleCatalog::permissions($binding->role), true);
    }

    public function currentLabel(User $user): ?string
    {
        try {
            return $this->label($user, $this->current($user));
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 403) {
                throw $exception;
            }

            return null;
        }
    }

    public function label(User $user, AccessContext $context): string
    {
        $binding = $this->resolve($user, $context);
        if ($binding instanceof GuardianLink) {
            return $binding->allows(FamilyPower::View) ? 'Responsável por '.$binding->dependent->name
                : 'Vínculo familiar · pedido '.$binding->representationRequest?->id;
        }
        $scopeLabel = match ($binding->scope) {
            'global' => 'Estrutura global', 'region' => $binding->region->name,
            'unit' => $binding->region->name.' · '.$binding->localUnit->name,
            default => $binding->region->name.' · '.$binding->localUnit->name.' · '.$binding->classroom->name,
        };

        $label = RoleCatalog::LABELS[$binding->role];
        if ($binding->role === 'unit_team') {
            $responsibility = $binding->responsibilityMember->responsibility;
            $label = $responsibility->area->label().($responsibility->level ? ' · '.$responsibility->level->name : '');
        }

        return $label.' · '.$scopeLabel;
    }

    public function contexts(User $user): array
    {
        $account = User::whereKey($user->id)->where('is_active', true)->first();
        abort_unless($account, 403);
        $refs = $this->professionalAssignments($account)->inEffect()->pluck('id')
            ->map(fn ($id) => new AccessContext($user->id, 'assignment', $id))->all();
        if ($account->person_id) {
            foreach ($this->familyLinks($account)->pluck('id') as $id) {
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

    public function hasFamilyContext(User $account): bool
    {
        return $account->person_id !== null && $this->familyLinks($account)->exists();
    }

    public function viewableDependents(User $account): Builder
    {
        abort_unless($account->person_id !== null, 403);

        return $this->familyLinks($account)->withPower(FamilyPower::View);
    }

    public function professionalAssignments(User $account): Builder
    {
        $assignments = AccessAssignment::where('user_id', $account->id);
        if ($account->registrationRequest()->exists()) {
            $assignments->where(fn (Builder $professional) => $professional
                ->whereHas('staffInvitation', fn (Builder $invite) => $invite
                    ->whereHas('link', fn (Builder $link) => $link
                        ->when(! $account->isPilotProvisioned(), fn (Builder $original) => $original->where('recipient', $account->email))
                        ->whereNotNull('consumed_at')))
                ->orWhereHas('leadershipLink', fn (Builder $link) => $link
                    ->where('user_id', $account->id)
                    ->when(! $account->isPilotProvisioned(), fn (Builder $original) => $original->where('recipient', $account->email))
                    ->whereNotNull('consumed_at'))
                ->orWhereHas('responsibilityMember', fn (Builder $member) => $member->where('user_id', $account->id))
                ->orWhere('pilot_grant', true));
        }

        return $assignments;
    }

    public function requiresGlobalMfa(User $account): bool
    {
        return $this->professionalAssignments($account)->where('role', 'global_admin')->inEffect()->exists()
            || $this->pendingLeadership($account)->where('role', 'global_admin')->exists();
    }

    public function hasPendingLeadership(User $account): bool
    {
        return $this->pendingLeadership($account)->exists();
    }

    private function pendingLeadership(User $account): Builder
    {
        return $this->professionalAssignments($account)->where('status', 'pending')
            ->whereIn('role', ['global_admin', 'regional_director'])
            ->whereHas('leadershipLink', fn (Builder $link) => $link->where('user_id', $account->id)
                ->when(! $account->isPilotProvisioned(), fn (Builder $original) => $original->where('recipient', $account->email))
                ->whereNotNull('consumed_at'))
            ->where(fn (Builder $appointment) => $appointment->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    private function familyLinks(User $account): Builder
    {
        $links = GuardianLink::forFamilyContext()->where('guardian_person_id', $account->person_id);
        if ($account->demo_code === null) {
            $links->whereHas('representationRequest', fn (Builder $review) => $review->where('status', 'approved')
                ->whereHas('registrationRequest', fn (Builder $registration) => $registration->where('user_id', $account->id)));
        }

        return $links;
    }
}
