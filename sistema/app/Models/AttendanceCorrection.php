<?php

namespace App\Models;

use App\Attendance\AttendanceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceCorrection extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $guarded = ['id'];

    protected $hidden = ['reason'];

    protected function casts(): array
    {
        return ['previous_status' => AttendanceStatus::class, 'status' => AttendanceStatus::class,
            'previous_version' => 'integer', 'corrected_at' => 'immutable_datetime', 'reason' => 'encrypted'];
    }

    public function mark(): BelongsTo
    {
        return $this->belongsTo(AttendanceMark::class, 'attendance_mark_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
