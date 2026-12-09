<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AbsenceContact extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['opened_at' => 'immutable_datetime', 'withdrawn_at' => 'immutable_datetime'];
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(AttendanceLesson::class, 'attendance_list_id', 'attendance_list_id');
    }

    public function mark(): BelongsTo
    {
        return $this->belongsTo(AttendanceMark::class, 'attendance_mark_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(AbsenceContactAttempt::class);
    }

    public function latestAttempt(): HasOne
    {
        return $this->hasOne(AbsenceContactAttempt::class)->latestOfMany();
    }

    public function state(): string
    {
        return match (true) {
            $this->withdrawn_at !== null => 'Retirada após correção',
            $this->latestAttempt?->outcome === AbsenceContactAttempt::COMPLETED => 'Concluída',
            default => 'Em aberto',
        };
    }

    public function isOpen(): bool
    {
        return $this->withdrawn_at === null && $this->latestAttempt?->outcome !== AbsenceContactAttempt::COMPLETED;
    }

    public function revision(): string
    {
        return $this->mark->version.':'.($this->latestAttempt?->id ?? 0);
    }
}
