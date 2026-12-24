<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Level extends RegionalModel
{
    protected $fillable = ['region_id', 'curriculum_edition_id', 'parent_level_id', 'local_unit_id', 'code', 'name', 'position', 'min_age', 'max_age'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'min_age' => 'integer', 'max_age' => 'integer'];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(CurriculumEdition::class, 'curriculum_edition_id');
    }

    public function parentLevel(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_level_id');
    }

    public function localUnit(): BelongsTo
    {
        return $this->belongsTo(LocalUnit::class);
    }

    public function displayName(): string
    {
        return $this->parent_level_id ? $this->code.' · '.$this->name : $this->name;
    }

    public function scopeForUnit(Builder $query, int $unitId): Builder
    {
        return $query->where(fn (Builder $levels) => $levels->whereNull('levels.local_unit_id')->orWhere('levels.local_unit_id', $unitId));
    }

    public function scopeInCurriculumOrder(Builder $query): Builder
    {
        return $query->orderBy('levels.curriculum_edition_id')
            ->orderByRaw('coalesce((select main_level.position from levels as main_level where main_level.id = levels.parent_level_id), levels.position)')
            ->orderByRaw('levels.parent_level_id is not null')
            ->orderBy('levels.position')->orderBy('levels.id');
    }
}
