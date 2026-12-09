<?php

namespace App\Models;

use App\Attendance\AttendanceStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AttendanceMark extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => AttendanceStatus::class, 'version' => 'integer', 'marked_at' => 'immutable_datetime'];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function occurrence(): BelongsTo
    {
        return $this->belongsTo(CalendarOccurrence::class);
    }

    public function lists(): BelongsToMany
    {
        return $this->belongsToMany(AttendanceList::class, 'attendance_list_members');
    }

    public function scopeWithClosure(Builder $query): Builder
    {
        return $query->withExists(['lists as is_finalized' => fn (Builder $list) => $list->whereNotNull('closed_at')]);
    }

    public function scopeFinalized(Builder $query): Builder
    {
        return $query->where('status', '<>', AttendanceStatus::Unmarked)
            ->whereHas('lists', fn (Builder $list) => $list->whereNotNull('closed_at'))
            ->whereHas('occurrence', fn (Builder $date) => $date->whereNull('cancellation_id')
                ->whereHas('event', fn (Builder $event) => $event->published()));
    }
}
