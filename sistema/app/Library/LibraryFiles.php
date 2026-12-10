<?php

namespace App\Library;

use App\Access\AccessContext;
use App\Announcements\Audience;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AnnouncementVersion;
use App\Models\PrivateFile;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToWriteFile;
use Throwable;

final class LibraryFiles
{
    public function __construct(private readonly LibraryAccess $access) {}

    public function upload(User $actor, AccessContext $context, int|string $destination, string $title, string $uploadKey, UploadedFile $upload, Audience $audience = Audience::Community): PrivateFile
    {
        $format = LibraryFormat::inspect($upload);
        $sha256 = hash_file('sha256', $upload->getPathname());
        if ($sha256 === false) {
            throw ValidationException::withMessages(['file' => 'Não foi possível ler o arquivo enviado.']);
        }
        $bytes = $upload->getSize();
        $publicId = (string) Str::uuid();
        $key = null;
        $disk = $this->disk();

        try {
            return DB::transaction(function () use ($actor, $context, $destination, $title, $uploadKey, $upload, $audience, $format, $sha256, $bytes, $publicId, $disk, &$key) {
                $scopeKey = is_int($destination) ? 'classroom:'.$destination : $destination;
                $scope = $this->access->destinations($actor, $context)[$scopeKey] ?? null;
                abort_if($scope === null, 404);
                if ($format !== LibraryFormat::Pdf && ($scope['classroom_id'] === null || $audience !== Audience::Community)) {
                    throw ValidationException::withMessages(['file' => 'Use um PDF para este público. PNG e JPEG ficam restritos às famílias e colaboradores de uma turma.']);
                }
                $file = PrivateFile::firstOrCreate(['uploaded_by' => $actor->id, 'upload_key' => $uploadKey], [
                    'public_id' => $publicId, 'title' => $title, 'format' => $format, 'audience' => $audience, 'sha256' => $sha256, 'size_bytes' => $bytes,
                    'region_id' => $scope['region_id'], 'local_unit_id' => $scope['local_unit_id'], 'classroom_id' => $scope['classroom_id'],
                ]);
                if (! $file->wasRecentlyCreated) {
                    abort_unless($file->withdrawn_at === null && $file->region_id === $scope['region_id']
                        && $file->local_unit_id === $scope['local_unit_id'] && $file->classroom_id === $scope['classroom_id']
                        && $file->title === $title && $file->audience === $audience && $file->format === $format && hash_equals($file->sha256, $sha256), 409);

                    return $file;
                }

                $key = $file->storageKey();
                if ($disk->putFileAs('materials', $upload, $file->public_id, ['visibility' => 'private']) === false) {
                    throw UnableToWriteFile::atLocation($key);
                }
                AuditTrail::record(AuditAction::FileUploaded, $actor->id, $file->id, $file->origin(), $context);

                return $file;
            });
        } catch (Throwable $exception) {
            if ($key !== null) {
                $this->cleanAbortedUpload($disk, $key, $publicId);
            }
            if ($exception instanceof FilesystemException) {
                throw ValidationException::withMessages(['file' => 'Não foi possível guardar o arquivo. Tente enviá-lo novamente.']);
            }

            throw $exception;
        }
    }

    public function withdraw(User $actor, AccessContext $context, string $publicId): void
    {
        DB::transaction(function () use ($actor, $context, $publicId) {
            $file = $this->access->files($actor, $context, LibraryAccess::WITHDRAW)->where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            if ($file->withdrawn_at !== null) {
                return;
            }

            $file->update(['withdrawn_at' => now(), 'withdrawn_by' => $actor->id]);
            AuditTrail::record(AuditAction::FileWithdrawn, $actor->id, $file->id, $file->origin(), $context);
        }, 3);
    }

    /** @return array{PrivateFile, resource} */
    public function open(User $actor, AccessContext $context, string $publicId, ?AnnouncementVersion $version = null): array
    {
        $stream = null;
        try {
            return DB::transaction(function () use ($actor, $context, $publicId, $version, &$stream) {
                $query = $version ? $this->access->attachedPdfs($actor, $context, $version)
                    : $this->access->files($actor, $context);
                $file = $query->where('public_id', $publicId)->sharedLock()->firstOrFail();
                try {
                    $stream = $this->disk()->readStream($file->storageKey());
                } catch (UnableToReadFile) {
                    abort(404);
                }
                abort_unless(is_resource($stream), 404);
                AuditTrail::record(AuditAction::FileDownloaded, $actor->id, $file->id, $file->origin(), $context);

                return [$file, $stream];
            });
        } catch (Throwable $exception) {
            if (is_resource($stream)) {
                fclose($stream);
            }

            throw $exception;
        }
    }

    private function disk(): FilesystemAdapter
    {
        abort_unless(filled(config('filesystems.disks.library.root')), 503);

        return Storage::disk('library');
    }

    private function cleanAbortedUpload(FilesystemAdapter $disk, string $key, string $publicId): void
    {
        try {
            if (PrivateFile::where('public_id', $publicId)->doesntExist()) {
                $disk->delete($key);
            }
        } catch (Throwable) {
            // The object remains private if the database cannot confirm whether the commit succeeded.
            Log::warning('Não foi possível conferir a limpeza de um envio do acervo.', ['resource' => $publicId]);
        }
    }
}
