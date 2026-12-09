<?php

namespace App\Models;

use App\Calendar\CalendarStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

abstract class CalendarPublication extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $guarded = ['id'];

    protected $hidden = ['request_fingerprint'];

    protected function casts(): array
    {
        return ['status' => CalendarStatus::class, 'submitted_at' => 'immutable_datetime', 'published_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime'];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), CalendarStatus::Published->value);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function localUnit(): BelongsTo
    {
        return $this->belongsTo(LocalUnit::class);
    }
}
