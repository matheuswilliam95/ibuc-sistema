<?php

namespace App\Library;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\RoleCatalog;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\GuardianLink;
use App\Models\PrivateFile;
use App\Models\User;
use App\Profiles\StudentProfiles;
use App\Representation\FamilyPower;
use Illuminate\Database\Eloquent\Builder;

final class LibraryAccess
{
    public const VIEW = 'library.view';

    public const UPLOAD = 'library.upload';

    public const WITHDRAW = 'library.withdraw';

    public function __construct(private readonly AccessControl $access, private readonly StudentProfiles $studentProfiles) {}

    public function allows(AccessAssignment|GuardianLink $binding, string $ability): bool
    {
        return $binding instanceof GuardianLink
            ? $ability === self::VIEW && $binding->allows(FamilyPower::View)
            : in_array($ability, RoleCatalog::permissions($binding->role), true);
    }

    public function classrooms(User $actor, AccessContext $context, string $ability = self::VIEW): Builder
    {
        $binding = $this->access->resolve($actor, $context);
        abort_unless($this->allows($binding, $ability), 403);

        return $binding instanceof GuardianLink
            ? $this->studentProfiles->classrooms($actor, $context, $binding->dependent, $binding)
            : $this->access->query($actor, $context, Classroom::class);
    }

    public function files(User $actor, AccessContext $context, string $ability = self::VIEW): Builder
    {
        $query = PrivateFile::whereIn('classroom_id', $this->classrooms($actor, $context, $ability)->select('classrooms.id'));
        if ($ability === self::WITHDRAW) {
            $binding = $this->access->resolve($actor, $context);
            if ($binding instanceof AccessAssignment && $binding->role === 'teacher') {
                $query->where('uploaded_by', $actor->id);
            }

            return $query;
        }

        return $query->available();
    }
}
