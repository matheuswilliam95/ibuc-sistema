<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DirectEnrollmentIntake extends Model
{
    use MassPrunable;

    public const DRAFT_DAYS = 7;

    protected $fillable = ['region_id', 'local_unit_id', 'classroom_id', 'student_id', 'prepared_by',
        'submission_key', 'version', 'create_student', 'details', 'expires_at'];

    protected $hidden = ['submission_key', 'details'];

    protected function casts(): array
    {
        return ['details' => 'encrypted:array', 'expires_at' => 'immutable_datetime',
            'version' => 'integer', 'create_student' => 'boolean'];
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('expires_at', '>', now());
    }

    public function prunable(): Builder
    {
        return static::where('expires_at', '<=', now());
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function enrollment(): HasOne
    {
        return $this->hasOne(Enrollment::class, 'direct_intake_id');
    }

    public function documentReference(): string
    {
        return 'Presencial '.$this->id.' · Preparação '.$this->version;
    }
}
