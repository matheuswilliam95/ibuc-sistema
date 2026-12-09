<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class EventRegistrationDelegation extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }

    public function scopeInEffect(Builder $query): Builder
    {
        $instant = now();

        return $query->whereNull('revoked_at')->where('starts_at', '<=', $instant)->where('ends_at', '>', $instant);
    }
}
