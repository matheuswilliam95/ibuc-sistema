<?php

namespace App\Access;

use App\Accounts\StaffInvitations;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\LocalUnit;
use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AssignmentManager
{
    public function manageable(User $actor, AccessContext $context): Builder
    {
        $source = app(AccessControl::class)->resolve($actor, $context);
        abort_unless($source instanceof AccessAssignment && in_array('assignments.manage', RoleCatalog::permissions($source->role), true), 403);
        $query = AccessAssignment::whereNull('unit_responsibility_member_id')
            ->where(function (Builder $roles) use ($source) {
                $roles->whereIn('role', RoleCatalog::delegates($source->role));
                if ($source->role === 'global_admin') {
                    $roles->orWhere(fn (Builder $pilot) => $pilot->where('pilot_grant', true));
                }
            });
        if ($source->role === 'global_admin' && $source->pilot_grant) {
            $query->where('pilot_grant', true);
        }
        if ($source->scope !== 'global') {
            $query->where('region_id', $source->region_id);
        }
        if ($source->scope === 'unit') {
            $query->where('local_unit_id', $source->local_unit_id);
        }

        return $query;
    }

    public function request(User $actor, AccessContext $context, array $input): AccessAssignment
    {
        return DB::transaction(function () use ($actor, $context, $input) {
            $this->serializeChanges();
            $source = app(AccessControl::class)->resolve($actor, $context);
            abort_unless($source instanceof AccessAssignment && in_array('assignments.manage', RoleCatalog::permissions($source->role), true), 403);
            $data = Validator::make($input, [
                'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
                'role' => ['required', Rule::in(RoleCatalog::delegates($source->role))],
                'region_id' => ['nullable', 'integer'], 'local_unit_id' => ['nullable', 'integer'], 'classroom_id' => ['nullable', 'integer'],
                'starts_at' => ['required', 'date'], 'ends_at' => ['nullable', 'date', 'after:starts_at'],
                'is_substitute' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:10', 'max:500'],
                'request_key' => ['required', 'uuid'],
            ])->validate();
            abort_if((int) $data['user_id'] === $actor->id, 403);
            $data['scope'] = RoleCatalog::scopes($data['role']);
            $data['region_id'] = $data['region_id'] ?? null;
            $data['local_unit_id'] = $data['local_unit_id'] ?? null;
            $data['classroom_id'] = $data['classroom_id'] ?? null;
            if ($data['is_substitute'] && empty($data['ends_at'])) {
                throw ValidationException::withMessages(['ends_at' => 'Substituição exige data de término.']);
            }
            if ($data['scope'] === 'global') {
                abort_if($data['region_id'] || $data['local_unit_id'] || $data['classroom_id'], 403);
            } else {
                app(AccessControl::class)->query($actor, $context, Region::class)->findOrFail($data['region_id']);
                if ($data['scope'] === 'region') {
                    abort_if($data['local_unit_id'] || $data['classroom_id'], 403);
                } else {
                    $unit = app(AccessControl::class)->query($actor, $context, LocalUnit::class)->where('region_id', $data['region_id'])->findOrFail($data['local_unit_id']);
                    if ($data['scope'] === 'classroom') {
                        app(AccessControl::class)->query($actor, $context, Classroom::class)->where('local_unit_id', $unit->id)->findOrFail($data['classroom_id']);
                    } else {
                        abort_if($data['classroom_id'], 403);
                    }
                }
            }
            if ($source->scope !== 'global') {
                // A local manager nominates a known account already assigned to this unit/region.
                $known = AccessAssignment::where('user_id', $data['user_id'])->where('region_id', $source->region_id)
                    ->where('status', 'active')->whereNull('revoked_at')->where('approved_at', '<=', now())
                    ->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
                if ($source->scope === 'unit') {
                    $known->where('local_unit_id', $source->local_unit_id);
                }
                abort_unless($known->exists(), 403);
            }
            $fingerprint = hash('sha256', json_encode([$actor->id, $context->key(), $data], JSON_THROW_ON_ERROR));
            $existing = AccessAssignment::where('request_key', $data['request_key'])->first();
            if ($existing) {
                abort_unless(hash_equals($existing->request_fingerprint ?? '', $fingerprint), 409);

                return $existing;
            }

            $target = AccessAssignment::create($data + ['status' => 'pending', 'requested_by' => $actor->id, 'request_fingerprint' => $fingerprint]);
            AuditTrail::record(AuditAction::AssignmentRequested, $actor->id, $target->id, $target, $context);

            return $target;
        });
    }

    public function approve(User $actor, AccessContext $context, int $assignmentId, string $decisionReference): AccessAssignment
    {
        return DB::transaction(function () use ($actor, $context, $assignmentId, $decisionReference) {
            $this->serializeChanges();
            $target = $this->manageable($actor, $context)->lockForUpdate()->findOrFail($assignmentId);
            abort_if($target->user_id === $actor->id || $target->status !== 'pending' || $target->initial_approver, 403);
            if (in_array($target->role, ['global_admin', 'regional_director'], true)) {
                abort_if($target->requested_by === $actor->id, 403);
            }
            Validator::make(['reference' => $decisionReference], ['reference' => ['required', 'string', 'min:5', 'max:250']])->validate();
            abort_unless(User::whereKey($target->user_id)->where('is_active', true)->exists(), 403);
            if ($invitation = $target->staffInvitation) {
                app(StaffInvitations::class)->assertApprovable($actor, $target, $invitation);
            }
            $target->update(['status' => 'active', 'approved_by' => $actor->id, 'approved_at' => now(), 'decision_reference' => $decisionReference]);
            AuditTrail::record(AuditAction::AssignmentApproved, $actor->id, $target->id, $target, $context);

            return $target->refresh();
        });
    }

    public function revoke(User $actor, AccessContext $context, int $assignmentId, ?int $regionId = null): void
    {
        DB::transaction(function () use ($actor, $context, $assignmentId, $regionId) {
            $this->serializeChanges();
            $target = $this->manageable($actor, $context)
                ->when($regionId !== null, fn (Builder $query) => $query->where('region_id', $regionId))
                ->lockForUpdate()->findOrFail($assignmentId);
            if ($target->status === 'revoked') {
                return;
            }
            if ($target->role === 'global_admin' && $target->status === 'active') {
                $successor = AccessAssignment::where('role', 'global_admin')->where('status', 'active')->whereNull('revoked_at')
                    ->where('id', '<>', $target->id)->where('user_id', '<>', $target->user_id)->where('approved_at', '<=', now())
                    ->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                    ->when(! $target->pilot_grant, fn (Builder $assignments) => $assignments->where('pilot_grant', false))
                    ->whereHas('user', fn ($q) => $q->where('is_active', true))->exists();
                if (! $successor) {
                    throw ValidationException::withMessages(['assignment' => 'Nomeie um sucessor vigente antes de encerrar o último acesso global.']);
                }
            }
            $target->update(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $actor->id]);
            AuditTrail::record(AuditAction::AssignmentRevoked, $actor->id, $target->id, $target, $context);
        });
    }

    public function serializeChanges(): void
    {
        DB::select('select pg_advisory_xact_lock(?)', [707001]);
    }
}
