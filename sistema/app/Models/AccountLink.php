<?php

namespace App\Models;

use App\Accounts\LinkPurpose;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AccountLink extends Model
{
    protected $fillable = ['purpose', 'digest', 'recipient', 'user_id', 'local_unit_id', 'issued_by', 'expires_at', 'consumed_at', 'revoked_at', 'assisted_issued_at'];

    protected $hidden = ['digest'];

    protected function casts(): array
    {
        return [
            'purpose' => LinkPurpose::class,
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'assisted_issued_at' => 'immutable_datetime',
        ];
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->whereNull('consumed_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function localUnit(): BelongsTo
    {
        return $this->belongsTo(LocalUnit::class);
    }

    public function staffInvitation(): HasOne
    {
        return $this->hasOne(StaffInvitation::class);
    }
}
