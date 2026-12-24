<?php

namespace App\Models;

use App\Accounts\AccountInput;
use Illuminate\Database\Eloquent\Builder;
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

    public function scopeForIdentity(Builder $query, ?User $account, ?string $email = null): Builder
    {
        $accounts = $account?->person_id
            ? User::where('person_id', $account->person_id)->get(['id', 'email'])
            : collect($account ? [$account] : []);
        $emails = $accounts->pluck('email')->push($email ?? $account?->email)->map(AccountInput::email(...))->filter()->unique()->all();

        return $query->where(fn (Builder $match) => $match->whereIn('user_id', $accounts->pluck('id'))
            ->orWhere(fn (Builder $invited) => $invited->whereNull('user_id')
                ->whereHas('invitation.link', fn (Builder $link) => $link->whereIn('recipient', $emails))));
    }

    public function ready(): bool
    {
        return $this->user?->is_active === true && $this->user->hasAccessEmail();
    }

    public function displayName(): string
    {
        return $this->user?->name ?? $this->invitation?->name ?? 'Integrante a confirmar';
    }
}
