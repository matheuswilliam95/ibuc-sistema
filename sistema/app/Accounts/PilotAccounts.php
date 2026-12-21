<?php

namespace App\Accounts;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\AssignmentManager;
use App\Access\RoleCatalog;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AccessAssignment;
use App\Models\AccountLink;
use App\Models\Classroom;
use App\Models\LocalUnit;
use App\Models\Region;
use App\Models\RegistrationRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PilotAccounts
{
    public const LABELS = [
        ...RoleCatalog::LABELS,
        'unit_team' => 'Equipe do núcleo (quadro de responsáveis)',
        'family' => 'Responsável familiar',
    ];

    public function __construct(
        private readonly AccessControl $access,
        private readonly AssignmentManager $assignments,
    ) {}

    public function canManage(User $actor, AccessContext $context): bool
    {
        if (! User::pilotAccountsEnabled() || $actor->demo_code !== null || ! $actor->hasAccessEmail()) {
            return false;
        }
        $binding = $this->access->resolve($actor, $context);

        return $binding instanceof AccessAssignment && in_array($binding->role, ['global_admin', 'regional_director', 'local_director'], true);
    }

    public function roles(User $actor, AccessContext $context, bool $creating = true): array
    {
        $source = $this->source($actor, $context);
        $roles = RoleCatalog::delegates($source->role);
        if ($source->role === 'global_admin') {
            $roles = [...$roles, ...RoleCatalog::delegates('regional_director')];
            if ($source->pilot_grant || ! $actor->hasVerifiedEmail()) {
                $roles = array_values(array_diff($roles, ['global_admin']));
            }
        }

        return $creating ? [...$roles, 'unit_team', 'family'] : $roles;
    }

    public static function scopeFor(string $role): string
    {
        return $role === 'family' ? 'unit' : RoleCatalog::scopes($role);
    }

    public function visibleAccounts(User $actor, AccessContext $context): Builder
    {
        $source = $this->source($actor, $context);
        $query = User::whereNotNull('pilot_provisioned_by')->whereNull('demo_code')->whereKeyNot($actor->id);
        if ($source->scope !== 'global') {
            $query->where(function (Builder $visible) use ($source) {
                $visible->where(function (Builder $origin) use ($source) {
                    $origin->where('pilot_region_id', $source->region_id);
                    if ($source->scope === 'unit') {
                        $origin->where('pilot_local_unit_id', $source->local_unit_id);
                    }
                })->orWhereHas('accessAssignments', fn (Builder $grants) => $this->scopeGrants($grants, $source));
            });
        }

        return $query;
    }

    public function scopeGrants(Builder $query, AccessAssignment $source): Builder
    {
        return $query->where('pilot_grant', true)
            ->when($source->scope !== 'global', fn (Builder $grants) => $grants->where('region_id', $source->region_id))
            ->when($source->scope === 'unit', fn (Builder $grants) => $grants->where('local_unit_id', $source->local_unit_id));
    }

    public function create(User $actor, AccessContext $context, #[\SensitiveParameter] array $input): User
    {
        $input['email'] = AccountInput::email($input['email'] ?? null);
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => AccountInput::loginEmailRules(),
            'password' => AccountInput::passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($actor, $context, $data, $input) {
            $this->assignments->serializeChanges();
            $placement = $this->placement($actor, $context, $input);
            $account = User::firstOrCreate(['email' => $data['email']], fn () => [
                'name' => $data['name'], 'password' => $data['password'],
            ]);
            if (! $account->wasRecentlyCreated) {
                throw ValidationException::withMessages(['email' => 'Este e-mail já tem uma conta. Consulte as contas do piloto ou use outro endereço.']);
            }
            $account->forceFill([
                'is_active' => true,
                'pilot_provisioned_by' => $actor->id,
                'pilot_region_id' => $placement['region_id'],
                'pilot_local_unit_id' => $placement['local_unit_id'],
            ])->save();

            $scope = match ($placement['scope']) {
                'classroom' => Classroom::findOrFail($placement['classroom_id']),
                'unit' => LocalUnit::findOrFail($placement['local_unit_id']),
                'region' => Region::findOrFail($placement['region_id']),
                default => null,
            };
            AuditTrail::record(AuditAction::PilotAccountCreated, $actor->id, $account->id, $scope, $context);
            if ($placement['role'] === 'family') {
                $this->registerFamily($actor, $account, $placement['local_unit_id']);
            } elseif ($placement['role'] !== 'unit_team') {
                $this->grant($actor, $context, $account, $placement);
            }

            return $account;
        }, 3);
    }

    public function addContext(User $actor, AccessContext $context, int $accountId, array $input): void
    {
        DB::transaction(function () use ($actor, $context, $accountId, $input): void {
            $this->assignments->serializeChanges();
            $placement = $this->placement($actor, $context, $input, creating: false);
            $account = $this->visibleAccounts($actor, $context)->where('is_active', true)->lockForUpdate()->findOrFail($accountId);
            $this->grant($actor, $context, $account, $placement);
        }, 3);
    }

    public function revokeContext(User $actor, AccessContext $context, int $accountId, int $grantId): void
    {
        $source = $this->source($actor, $context);
        $this->visibleAccounts($actor, $context)->findOrFail($accountId);
        $this->scopeGrants(AccessAssignment::where('user_id', $accountId), $source)->findOrFail($grantId);
        $this->assignments->revoke($actor, $context, $grantId);
    }

    private function source(User $actor, AccessContext $context): AccessAssignment
    {
        abort_unless($this->canManage($actor, $context), 403);

        return $this->access->resolve($actor, $context);
    }

    private function placement(User $actor, AccessContext $context, array $input, bool $creating = true): array
    {
        $data = Validator::make($input, [
            'role' => ['required', Rule::in($this->roles($actor, $context, $creating))],
            'scope_key' => ['nullable', 'string', 'max:45'],
        ])->validate();
        $scope = self::scopeFor($data['role']);
        $key = $data['scope_key'] ?? '';
        $placement = ['role' => $data['role'], 'scope' => $scope, 'region_id' => null, 'local_unit_id' => null, 'classroom_id' => null];

        if ($scope === 'global') {
            if ($key !== '') {
                throw ValidationException::withMessages(['scope_key' => 'A Administração global abrange toda a estrutura.']);
            }

            return $placement;
        }
        if (! preg_match('/\A'.preg_quote($scope, '/').':([1-9][0-9]{0,17})\z/', $key, $match)) {
            throw ValidationException::withMessages(['scope_key' => 'Escolha o local de atuação correspondente à função.']);
        }
        $id = (int) $match[1];
        if ($scope === 'region') {
            $placement['region_id'] = $this->access->query($actor, $context, Region::class)->findOrFail($id)->id;
        } elseif ($scope === 'unit') {
            $unit = $this->access->query($actor, $context, LocalUnit::class)->findOrFail($id);
            $placement['region_id'] = $unit->region_id;
            $placement['local_unit_id'] = $unit->id;
        } else {
            $classroom = $this->access->query($actor, $context, Classroom::class)->findOrFail($id);
            $placement['region_id'] = $classroom->region_id;
            $placement['local_unit_id'] = $classroom->local_unit_id;
            $placement['classroom_id'] = $classroom->id;
        }

        return $placement;
    }

    private function grant(User $actor, AccessContext $context, User $account, array $placement): void
    {
        if (AccessAssignment::where('user_id', $account->id)->where($placement)->inEffect()->exists()) {
            return;
        }
        $grant = AccessAssignment::create($placement + [
            'user_id' => $account->id, 'status' => 'active', 'starts_at' => now(),
            'requested_by' => $actor->id, 'approved_by' => $actor->id, 'approved_at' => now(),
            'reason' => 'Cadastro direto para avaliação do sistema.',
            'decision_reference' => 'Atribuição de acesso do piloto pela direção.',
            'pilot_grant' => true,
        ]);
        AuditTrail::record(AuditAction::AssignmentApproved, $actor->id, $grant->id, $grant, $context);
    }

    private function registerFamily(User $actor, User $account, int $unitId): void
    {
        $registration = AccountLink::create([
            'purpose' => LinkPurpose::Invitation, 'recipient' => $account->email,
            'local_unit_id' => $unitId, 'issued_by' => $actor->id,
            'digest' => hash('sha256', random_bytes(32)),
            'expires_at' => now()->addMinutes(LinkPurpose::Invitation->minutes()), 'consumed_at' => now(),
        ]);
        RegistrationRequest::create(['user_id' => $account->id, 'invitation_id' => $registration->id]);
    }
}
