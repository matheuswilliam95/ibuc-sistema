<?php

namespace App\Library;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\RoleCatalog;
use App\Announcements\Audience;
use App\Announcements\AudienceResolver;
use App\Models\AccessAssignment;
use App\Models\AnnouncementVersion;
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

    public function __construct(
        private readonly AccessControl $access,
        private readonly StudentProfiles $studentProfiles,
        private readonly AudienceResolver $audience,
    ) {}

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
        $binding = $this->access->resolve($actor, $context);
        abort_unless($this->allows($binding, $ability), 403);

        if ($binding instanceof GuardianLink) {
            $classrooms = $this->studentProfiles->familyClassrooms($binding);

            return PrivateFile::available()->whereIn('audience', [Audience::Community->value, Audience::Families->value])
                ->where(fn (Builder $query) => $query
                    ->whereIn('classroom_id', (clone $classrooms)->select('classrooms.id'))
                    ->orWhere(fn (Builder $unit) => $unit->whereNull('classroom_id')
                        ->whereIn('local_unit_id', (clone $classrooms)->select('classrooms.local_unit_id')))
                    ->orWhere(fn (Builder $region) => $region->whereNull('local_unit_id')
                        ->whereIn('region_id', $classrooms->select('classrooms.region_id'))));
        }

        $query = PrivateFile::where('region_id', $binding->region_id);
        foreach (['local_unit_id', 'classroom_id'] as $column) {
            if ($binding->$column !== null) {
                $query->where(fn (Builder $scope) => $scope->where($column, $binding->$column)
                    ->when($ability === self::VIEW, fn (Builder $scope) => $scope->orWhereNull($column)));
            }
        }
        if ($ability === self::WITHDRAW) {
            return $query->when($binding->role === 'teacher', fn (Builder $scope) => $scope->where('uploaded_by', $actor->id));
        }

        return $query->available()->where(fn (Builder $scope) => $scope
            ->whereIn('audience', [Audience::Community->value, Audience::Staff->value])->orWhere('uploaded_by', $actor->id));
    }

    public function pdfs(User $actor, AccessContext $context): Builder
    {
        $binding = $this->access->resolve($actor, $context);

        return $this->allows($binding, self::VIEW)
            ? $this->files($actor, $context)->where('private_files.format', LibraryFormat::Pdf->value)
            : PrivateFile::whereRaw('1 = 0');
    }

    public function destinations(User $actor, AccessContext $context): array
    {
        abort_unless($this->allows($this->access->resolve($actor, $context), self::UPLOAD), 403);

        return $this->audience->options($actor, $context);
    }

    public function attachedPdfs(User $actor, AccessContext $context, AnnouncementVersion $version): Builder
    {
        return $this->pdfs($actor, $context)
            ->whereIn('private_files.id', $version->attachments()->select('private_files.id')->getQuery());
    }
}
