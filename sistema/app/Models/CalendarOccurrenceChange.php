<?php

namespace App\Models;

use App\Calendar\OccurrenceScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CalendarOccurrenceChange extends CalendarPublication
{
    protected function casts(): array
    {
        return parent::casts() + ['scope' => OccurrenceScope::class, 'data' => 'array'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class);
    }

    public function anchor(): BelongsTo
    {
        return $this->belongsTo(CalendarOccurrence::class, 'anchor_occurrence_id');
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class, 'calendar_cancellation_id');
    }
}
