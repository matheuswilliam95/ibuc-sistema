<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AccessAssignment extends Model
{
    protected $table = 'access_assignments';

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['user_id', 'role', 'scope', 'region_id', 'local_unit_id', 'classroom_id', 'starts_at', 'ends_at', 'is_substitute', 'status', 'requested_by', 'approved_by', 'approved_at', 'revoked_by', 'revoked_at', 'reason', 'decision_reference', 'request_key', 'request_fingerprint', 'unit_responsibility_member_id', 'leadership_link_id', 'initial_approver', 'pilot_grant'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'is_substitute' => 'boolean',
            'representation_designated_at' => 'immutable_datetime', 'initial_approver' => 'boolean', 'pilot_grant' => 'boolean'];
    }

    public function scopeInEffect(Builder $query): Builder
    {
        $instant = now();

        return $query->where('status', 'active')->whereNull('revoked_at')
            ->where('approved_at', '<=', $instant)->where('starts_at', '<=', $instant)
            ->where(fn (Builder $period) => $period->whereNull('ends_at')->orWhere('ends_at', '>', $instant))
            ->where(fn (Builder $scope) => $scope->whereNull('unit_responsibility_member_id')
                ->orWhereHas('responsibilityMember.responsibility', fn (Builder $responsibility) => $responsibility->inEffect()));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    public function localUnit(): BelongsTo
    {
        return $this->belongsTo(LocalUnit::class, 'local_unit_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }

    public function staffInvitation(): HasOne
    {
        return $this->hasOne(StaffInvitation::class, 'assignment_id');
    }

    public function leadershipLink(): BelongsTo
    {
        return $this->belongsTo(AccountLink::class, 'leadership_link_id');
    }

    public function responsibilityMember(): BelongsTo
    {
        return $this->belongsTo(UnitResponsibilityMember::class, 'unit_responsibility_member_id');
    }
}
