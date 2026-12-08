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
                    ->whereIn('classroom_id', $classroomIds)->where('starts_at', '<=', $time)
                    ->where(fn (Builder $period) => $period->whereNull('ends_at')->orWhere('ends_at', '>', $time))));
        });
    }
}
