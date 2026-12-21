<?php

namespace App\Models;

use App\Support\EvaluationEnvironment;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'mfa_secret', 'mfa_last_step', 'mfa_recovery_hashes', 'pending_email'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'auth_version' => 'integer',
            'mfa_secret' => 'encrypted',
            'mfa_confirmed_at' => 'immutable_datetime',
            'mfa_last_step' => 'integer',
            'mfa_recovery_hashes' => 'array',
        ];
    }

    public function registrationRequest(): HasOne
    {
        return $this->hasOne(RegistrationRequest::class);
    }

    public static function pilotAccountsEnabled(): bool
    {
        return config('accounts.demo_enabled') && config('accounts.direct_pilot_enabled') && EvaluationEnvironment::enabled();
    }

    public function isPilotProvisioned(): bool
    {
        return $this->pilot_provisioned_by !== null;
    }

    public function hasAccessEmail(): bool
    {
        return $this->hasVerifiedEmail() || ($this->isPilotProvisioned() && self::pilotAccountsEnabled());
    }

    public function scopeWithAccessEmail(Builder $query): Builder
    {
        return $query->where(function (Builder $contact) {
            $contact->whereNotNull('email_verified_at');
            if (self::pilotAccountsEnabled()) {
                $contact->orWhereNotNull('pilot_provisioned_by');
            }
        });
    }

    public function accessAssignments(): HasMany
    {
        return $this->hasMany(AccessAssignment::class);
    }

    public function pilotRegion(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'pilot_region_id');
    }

    public function pilotUnit(): BelongsTo
    {
        return $this->belongsTo(LocalUnit::class, 'pilot_local_unit_id');
    }
}
