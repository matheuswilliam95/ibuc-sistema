<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class UnitResponsibilityMember extends Model
{
    protected $fillable = ['local_unit_id', 'area', 'level_key', 'member_count', 'position', 'user_id'];

    public function responsibility(): BelongsTo
    {
        return $this->belongsTo(UnitResponsibility::class, 'unit_responsibility_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invitation(): HasOne
    {
        return $this->hasOne(StaffInvitation::class)->latestOfMany();
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AccessAssignment::class);
    }

    public function ready(): bool
    {
        return $this->user?->is_active === true && $this->user->hasVerifiedEmail();
    }

    public function displayName(): string
    {
        return $this->user?->name ?? $this->invitation?->name ?? 'Integrante a confirmar';
    }
}
