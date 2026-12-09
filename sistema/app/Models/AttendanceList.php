<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class AttendanceList extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['generated_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime'];
    }

    public function occurrence(): BelongsTo
    {
        return $this->belongsTo(CalendarOccurrence::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function marks(): BelongsToMany
    {
        return $this->belongsToMany(AttendanceMark::class, 'attendance_list_members')
            ->withPivot(['occurrence_id', 'classroom_id', 'person_id', 'enrollment_id']);
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(AttendanceCorrection::class);
    }

    public function lesson(): HasOne
    {
        return $this->hasOne(AttendanceLesson::class);
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    /** @param Collection<int, AttendanceMark> $marks */
    public function revisionToken(Collection $marks): string
    {
        return hash('sha256', json_encode([$this->id, $marks->sortBy('id')->pluck('version', 'id')->all()], JSON_THROW_ON_ERROR));
    }
}
