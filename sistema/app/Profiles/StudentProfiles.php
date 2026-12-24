<?php

namespace App\Profiles;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class StudentProfiles
{
    public function __construct(private readonly AccessControl $access) {}

    public function classrooms(User $actor, AccessContext $context, Person $student, AccessAssignment|GuardianLink $binding): Builder
    {
        if ($binding instanceof GuardianLink) {
            return $this->familyClassrooms($binding, $student);
        }

        return $this->access->query($actor, $context, Classroom::class)->whereIn('id', $student->classroomIdsAt(now()));
    }

    public function familyClassrooms(GuardianLink $binding, ?Person $student = null): Builder
    {
        $query = Classroom::query();
        if ($binding->representationRequest) {
            $query->where('local_unit_id', $binding->representationRequest->registrationRequest->invitation->local_unit_id);
        }

        return $query->whereIn('id', ($student ?? $binding->dependent)->classroomIdsAt(now()));
    }

    public function administrativeUnit(User $actor, AccessContext $context, AccessAssignment|GuardianLink $binding, Builder $classrooms): ?LocalUnit
    {
        if ($binding instanceof AccessAssignment) {
            return $binding->scope === 'unit' && $this->access->permits($actor, $context, 'profiles.admin.view') ? $binding->localUnit : null;
        }
        $units = (clone $classrooms)->distinct()->pluck('local_unit_id');

        return $units->count() === 1 ? LocalUnit::find($units->first()) : null;
    }

    public function guardians(Person $student, LocalUnit $unit, AccessAssignment|GuardianLink $binding): Builder
    {
        $links = GuardianLink::inEffect()->where('kind', 'representative')->where('dependent_person_id', $student->id);
        if ($binding instanceof GuardianLink) {
            return $links->whereKey($binding->id);
        }
        $legacyUnits = Classroom::whereIn('id', $student->classroomLinks()->effectiveAt(now())->select('classroom_id')->getQuery())
            ->distinct()->pluck('local_unit_id');
        $legacyInUnit = $legacyUnits->all() === [$unit->id];

        return $links->where(function (Builder $scope) use ($unit, $legacyInUnit) {
            $scope->whereHas('representationRequest', fn (Builder $case) => $case->where('status', 'approved')
                ->whereRelation('registrationRequest.invitation', 'local_unit_id', $unit->id))
                ->orWhereHas('intakeEnrollments', fn (Builder $enrollments) => $enrollments->effectiveAt(now())
                    ->whereRelation('classroom', 'local_unit_id', $unit->id));
            if ($legacyInUnit) {
                $scope->orWhere(fn (Builder $legacy) => $legacy->whereNull('verification_reference')->doesntHave('representationRequest'));
            }
        });
    }
}
