<?php

namespace App\Announcements;

use App\Access\AccessContext;
use App\Library\LibraryAccess;
use App\Models\AnnouncementVersion;
use App\Models\PrivateFile;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

final class Attachments
{
    public const MAX_FILES = 5;

    public function __construct(private readonly LibraryAccess $library) {}

    public function options(User $actor, AccessContext $context): Collection
    {
        return $this->library->pdfs($actor, $context)->with(['classroom:id,name', 'localUnit:id,name', 'region:id,name'])
            ->orderBy('title')->orderBy('id')->get();
    }

    public function selected(User $actor, AccessContext $context, array $ids, Audience $audience, array $targets, bool $lock = false): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        $files = $this->library->pdfs($actor, $context)->whereIn('public_id', $ids)->orderBy('id')
            ->when($lock, fn ($query) => $query->sharedLock())->get();
        if ($files->count() !== count($ids)) {
            throw ValidationException::withMessages(['attachments' => 'Um dos PDFs selecionados saiu do acervo ou está fora do seu contexto. Confira a seleção.']);
        }

        foreach ($files as $file) {
            if (($file->audience !== Audience::Community && $file->audience !== $audience)
                || ! collect($targets)->every(fn (array $target) => $this->covers($file, $target))) {
                throw ValidationException::withMessages(['attachments' => 'Cada PDF precisa estar disponível para todo o público selecionado, incluindo todos os grupos.']);
            }
        }

        return $files;
    }

    public function visible(User $actor, AccessContext $context, AnnouncementVersion $version): Collection
    {
        return $this->library->attachedPdfs($actor, $context, $version)->orderBy('title')->get();
    }

    private function covers(PrivateFile $file, array $target): bool
    {
        return $file->region_id === $target['region_id']
            && ($file->local_unit_id === null || $file->local_unit_id === $target['local_unit_id'])
            && ($file->classroom_id === null || $file->classroom_id === $target['classroom_id']);
    }
}
