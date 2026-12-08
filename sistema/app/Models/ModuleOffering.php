<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModuleOffering extends RegionalModel
{
    protected $fillable = ['region_id', 'local_unit_id', 'curriculum_edition_id', 'curriculum_module_id', 'pedagogical_rule_id', 'code', 'name', 'starts_on', 'ends_on', 'timezone', 'capacity'];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'actual_started_at' => 'immutable_datetime',
            'capacity' => 'integer', 'enrollment_demo' => 'boolean'];
    }

    public function scopeEnrollmentDemo(Builder $query): Builder
    {
        return $query->where('enrollment_demo', true);
    }

    public function enrollmentEndsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->ends_on->toDateString(), $this->timezone)->addDay();
    }

    public function enrollmentWaitingReason(CarbonInterface $instant): ?string
    {
        return match (true) {
            $this->enrollmentEndsAt() <= $instant => 'closed',
            $this->actual_started_at !== null && $this->actual_started_at <= $instant => 'started',
            default => null,
        };
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function localUnit(): BelongsTo
    {
        return $this->belongsTo(LocalUnit::class);
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(CurriculumEdition::class, 'curriculum_edition_id');
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(CurriculumModule::class, 'curriculum_module_id');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(PedagogicalRule::class, 'pedagogical_rule_id');
    }

    public function classrooms(): HasMany
    {
        return $this->hasMany(Classroom::class);
    }
}
