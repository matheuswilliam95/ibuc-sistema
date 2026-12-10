<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Announcement extends Model
{
    public $timestamps = false;

    protected $fillable = ['public_id', 'region_id', 'published_by', 'publisher_assignment_id', 'calendar_cancellation_id', 'meeting_occurrence_id'];

    public function scopeOutsideMinutes(Builder $query): Builder
    {
        return $query->whereNull('meeting_occurrence_id');
    }

    public function meetingOccurrence(): BelongsTo
    {
        return $this->belongsTo(CalendarOccurrence::class);
    }

    public function scopePublishedBy(Builder $query, int $actorId, int $assignmentId): Builder
    {
        return $query->where('published_by', $actorId)->where('publisher_assignment_id', $assignmentId);
    }

    public function currentVersion(): HasOne
    {
        return $this->hasOne(AnnouncementVersion::class)->ofMany('number', 'max');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(AnnouncementVersion::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function calendarCancellation(): BelongsTo
    {
        return $this->belongsTo(CalendarOccurrenceChange::class);
    }
}
