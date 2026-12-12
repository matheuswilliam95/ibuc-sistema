<?php

namespace App\Models;

use App\Organization\ResponsibilityArea;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UnitResponsibility extends Model
{
    public const STATES = [
        'pending' => 'Aguardando aprovação', 'scheduled' => 'Programada', 'active' => 'Vigente',
        'interrupted' => 'Composição incompleta', 'ended' => 'Encerrada',
    ];

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['region_id', 'local_unit_id', 'area', 'curriculum_edition_id', 'level_id', 'member_count',
        'starts_at', 'ends_at', 'requested_by', 'approved_by', 'approved_at', 'decision_reference', 'ended_by',
        'ended_at', 'end_reason', 'previous_id', 'request_key', 'request_fingerprint'];

    protected function casts(): array
    {
        return ['area' => ResponsibilityArea::class, 'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    public function localUnit(): BelongsTo
    {
        return $this->belongsTo(LocalUnit::class);
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(UnitResponsibilityMember::class)->orderBy('position');
    }

    public function classrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class, 'unit_responsibility_classrooms')
            ->withPivot('region_id', 'local_unit_id');
    }

    public function setClassrooms(array $classroomIds): array
    {
        return $this->classrooms()->syncWithPivotValues($classroomIds, [
            'region_id' => $this->region_id, 'local_unit_id' => $this->local_unit_id,
            'area' => $this->area->value, 'level_id' => $this->level_id,
        ]);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('ended_at')
            ->where(fn (Builder $period) => $period->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function scopeEligible(Builder $query): Builder
    {
        return $query->whereRaw('(select count(*) from unit_responsibility_members
            where unit_responsibility_id = unit_responsibilities.id) = unit_responsibilities.member_count')
            ->whereDoesntHave('members', fn (Builder $member) => $member->whereDoesntHave('user',
                fn (Builder $user) => $user->where('is_active', true)->whereNotNull('email_verified_at')));
    }

    public function scopeInEffect(Builder $query): Builder
    {
        return $query->open()->eligible()->where('starts_at', '<=', now())->where('approved_at', '<=', now());
    }

    public function state(): string
    {
        return match (true) {
            $this->ended_at !== null || ($this->ends_at !== null && $this->ends_at <= now()) => 'ended',
            $this->approved_at === null => 'pending',
            $this->members->count() !== $this->member_count
                || ! $this->members->every(fn (UnitResponsibilityMember $member) => $member->ready()) => 'interrupted',
            $this->starts_at > now() => 'scheduled',
            default => 'active',
        };
    }
}
