<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class UnitWaitlistEntry extends Model
{
    use MassPrunable;

    public const RELATIONSHIPS = ['mother' => 'Mãe', 'father' => 'Pai', 'guardian' => 'Responsável legal'];

    public const SEXES = ['male' => 'Masculino', 'female' => 'Feminino'];

    public $timestamps = false;

    protected $fillable = ['deduplication_key', 'details', 'created_at', 'expires_at', 'contacted_at',
        'prepared_classroom_id', 'prepared_person_id', 'prepared_new_person', 'preparation_version'];

    protected $hidden = ['deduplication_key', 'details'];

    protected function casts(): array
    {
        return [
            'details' => 'encrypted:array', 'created_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime', 'contacted_at' => 'immutable_datetime',
            'prepared_new_person' => 'boolean', 'preparation_version' => 'integer',
        ];
    }

    public function scopeUnexpired(Builder $query): Builder
    {
        return $query->where('expires_at', '>', now());
    }

    public function waitlist(): BelongsTo
    {
        return $this->belongsTo(UnitWaitlist::class, 'unit_waitlist_id');
    }

    public function enrollment(): HasOne
    {
        return $this->hasOne(Enrollment::class, 'waitlist_entry_id');
    }

    public function preparedClassroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'prepared_classroom_id');
    }

    public function prunable(): Builder
    {
        return static::where('expires_at', '<=', now());
    }
}
