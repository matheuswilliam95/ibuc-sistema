<?php

namespace App\Models;

use App\Announcements\Audience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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

    public function recipientClassrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class, 'calendar_event_classrooms', 'event_id');
    }

    public function restrictClassrooms(Builder $query, string $column = 'classrooms.id'): Builder
    {
        if ($this->classroom_id !== null) {
            return $query->where($column, $this->classroom_id);
        }
        if ($this->local_unit_id === null) {
            return $query;
        }

        $recipients = $this->recipientClassrooms()->select('classrooms.id')->toBase();

        return $query->where(fn (Builder $classrooms) => $classrooms->whereNotExists($recipients)->orWhereIn($column, $recipients));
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
