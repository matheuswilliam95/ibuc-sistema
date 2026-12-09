<?php

namespace App\Models;

use App\Calendar\CalendarStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalendarComplement extends CalendarPublication
{
    public function event(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class, 'event_id');
    }

    public function scopeCurrentPublished(Builder $query): Builder
    {
        return $query->published()->whereNotExists(fn ($newer) => $newer->selectRaw('1')->from('calendar_complements as newer')
            ->whereColumn('newer.event_id', 'calendar_complements.event_id')
            ->whereColumn('newer.local_unit_id', 'calendar_complements.local_unit_id')
            ->whereColumn('newer.version', '>', 'calendar_complements.version')
            ->where('newer.status', CalendarStatus::Published->value));
    }
}
