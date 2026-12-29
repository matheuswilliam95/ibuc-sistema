<?php

namespace App\Enrollment;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\DirectEnrollmentIntake;
use App\Models\Enrollment;
use App\Models\EnrollmentRequest;
use App\Models\GuardianLink;
use App\Models\User;
use App\Representation\FamilyPower;
use Illuminate\Database\Eloquent\Builder;

final class EnrollmentAccess
{
    public function __construct(private readonly AccessControl $access) {}

    public function family(User $actor, AccessContext $context): GuardianLink
    {
        $binding = $this->access->resolve($actor, $context);
        abort_unless($actor->demo_code === null && $actor->hasAccessEmail() && $binding instanceof GuardianLink
            && $binding->allows(FamilyPower::Enroll), 403);

        return $binding;
    }

    public function secretary(User $actor, AccessContext $context): AccessAssignment
    {
        $binding = $this->access->resolve($actor, $context);
        abort_unless($actor->demo_code === null && $actor->hasAccessEmail() && $binding instanceof AccessAssignment
            && $binding->scope === 'unit' && $this->access->permits($actor, $context, 'enrollments.manage'), 403);

        return $binding;
    }

    public function familyUnit(GuardianLink $guardian): int
    {
        return $guardian->representationRequest->registrationRequest->invitation->local_unit_id;
    }

    public function classrooms(int $unitId): Builder
    {
        return Classroom::where('local_unit_id', $unitId)->whereHas('offering', fn (Builder $offering) => $offering->enrollmentDemo());
    }

    public function intakeClassrooms(int $unitId): Builder
    {
        return Classroom::where('local_unit_id', $unitId)->whereRelation('offering', 'enrollment_demo', false);
    }

    public function directIntakes(int $unitId): Builder
    {
        return DirectEnrollmentIntake::where('local_unit_id', $unitId)
            ->where(fn (Builder $intakes) => $intakes->pending()->orWhereHas('enrollment'));
    }

    public function requests(int $unitId): Builder
    {
        return EnrollmentRequest::whereIn('classroom_id', $this->classrooms($unitId)->select('id'));
    }

    public function enrollments(int $unitId): Builder
    {
        return Enrollment::whereRelation('classroom', 'local_unit_id', $unitId);
    }

    public function transferableEnrollments(int $unitId): Builder
    {
        return $this->enrollments($unitId)->where('enrollment_demo', true);
    }

    public function transferDestinations(Enrollment $enrollment, int $unitId): Builder
    {
        return $this->classrooms($unitId)->whereKeyNot($enrollment->classroom_id)
            ->where('level_id', $enrollment->classroom->level_id)
            ->whereHas('offering', fn (Builder $offering) => $offering
                ->where('curriculum_module_id', $enrollment->curriculum_module_id)
                ->where('pedagogical_rule_id', $enrollment->pedagogical_rule_id));
    }
}
