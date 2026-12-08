<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Person extends Model
{
    protected $table = 'people';

    protected $fillable = ['reference', 'name'];

    public function classroomLinks(): HasMany
    {
        return $this->hasMany(ClassroomPersonLink::class, 'person_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'dependent_person_id');
    }

    public function scopeInClassroomsAt(Builder $query, int|Builder $classrooms, CarbonInterface $instant): Builder
    {
        $classroomIds = is_int($classrooms) ? [$classrooms] : $classrooms;
        $time = $instant->format('Y-m-d H:i:s.uP');

        return $query->where(function (Builder $membership) use ($classroomIds, $instant, $time) {
            $membership->whereHas('enrollments', fn (Builder $enrollments) => $enrollments
                ->effectiveAt($instant)->whereIn('classroom_id', $classroomIds))
                // Legacy T07 examples illustrate access until a T10 period begins.
                ->orWhere(fn (Builder $demo) => $demo->whereDoesntHave('enrollments', fn (Builder $enrollments) => $enrollments
                    ->where('starts_at', '<=', $time))->whereHas('classroomLinks', fn (Builder $links) => $links
                    ->effectiveAt($instant)->whereIn('classroom_id', $classroomIds)));
        });
    }

    public function classroomIdsAt(CarbonInterface $instant): Builder
    {
        if ($this->enrollments()->where('starts_at', '<=', $instant->format('Y-m-d H:i:s.uP'))->exists()) {
            return $this->enrollments()->effectiveAt($instant)->select('classroom_id')->getQuery();
        }

        return $this->classroomLinks()->effectiveAt($instant)->select('classroom_id')->getQuery();
    }
}
