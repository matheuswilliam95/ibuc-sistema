<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UnitWaitlist extends Model
{
    protected $fillable = ['local_unit_id', 'public_token', 'controller_name', 'privacy_email', 'retention_days', 'notice_version', 'is_open'];

    protected $attributes = ['retention_days' => 90, 'notice_version' => 1, 'is_open' => false];

    protected function casts(): array
    {
        return ['is_open' => 'boolean', 'retention_days' => 'integer', 'notice_version' => 'integer'];
    }

    public function localUnit(): BelongsTo
    {
        return $this->belongsTo(LocalUnit::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(UnitWaitlistEntry::class);
    }
}
