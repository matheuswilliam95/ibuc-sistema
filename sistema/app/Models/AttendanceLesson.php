<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceLesson extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'recorded_at' => 'immutable_datetime'];
    }

    public function attendanceList(): BelongsTo
    {
        return $this->belongsTo(AttendanceList::class);
    }
}
