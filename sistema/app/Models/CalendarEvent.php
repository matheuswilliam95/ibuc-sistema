<?php

namespace App\Models;

use App\Announcements\Audience;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CalendarEvent extends CalendarPublication
{
    protected function casts(): array
    {
        return parent::casts() + ['mandatory' => 'boolean', 'audience' => Audience::class,
            'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function complements(): HasMany
    {
        return $this->hasMany(CalendarComplement::class, 'event_id');
    }

    public function series(): HasOne
    {
        return $this->hasOne(CalendarSeries::class, 'event_id');
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(CalendarOccurrence::class, 'event_id');
    }

    public function occurrenceChanges(): HasMany
    {
        return $this->hasMany(CalendarOccurrenceChange::class, 'event_id');
    }

    public function origin(): Classroom|LocalUnit|Region|null
    {
        return $this->classroom ?? $this->localUnit ?? $this->region;
    }
}
