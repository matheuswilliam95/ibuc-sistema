<?php

namespace App\Treasury;

use App\Library\LibraryFormat;
use App\Models\TreasuryDocument;
use App\Models\TreasuryExpense;
use App\Models\TreasuryFile;
use App\Models\TreasuryPayment;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\UnableToReadFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use XMLReader;

final class TreasuryFiles
{
    public const MAX_KIB = LibraryFormat::MAX_KIB;

    public function transaction(Closure $callback): mixed
    {
        $paths = [];
        try {
            return DB::transaction(function () use ($callback, &$paths) {
                return $callback(function (TreasuryExpense $expense, TreasuryDocument|TreasuryPayment $owner, array $uploads) use (&$paths) {
                    $this->store($expense, $owner, $uploads, $paths);
                });
            });
        } catch (Throwable $failure) {
            if ($paths !== []) {
                try {
                    Storage::disk('library')->delete($paths);
                } catch (Throwable $cleanupFailure) {
                    report($cleanupFailure);
                }
            }
            throw $failure;
        }
    }

    private function store(TreasuryExpense $expense, TreasuryDocument|TreasuryPayment $owner, array $uploads, array &$paths): void
    {
        if (array_sum(array_map(fn (UploadedFile $file) => $file->getSize(), $uploads)) > self::MAX_KIB * 1024) {
            throw ValidationException::withMessages(['files' => 'Envie até 10 MB por vez. Você pode anexar outros arquivos depois.']);
        }

        foreach ($uploads as $upload) {
            [$mime, $extension] = $this->format($upload, $owner instanceof TreasuryDocument);
            $digest = hash_file('sha256', $upload->getRealPath());
            if ($owner->files()->where('sha256', $digest)->exists()) {
                continue;
            }

            $name = Str::uuid().'.'.$extension;
            $directory = 'treasury/'.$expense->local_unit_id;
            $paths[] = $directory.'/'.$name;
            $path = Storage::disk('library')->putFileAs($directory, $upload, $name);
            if (! is_string($path)) {
                throw ValidationException::withMessages(['files' => 'O arquivo não pôde ser salvo. Tente enviar novamente.']);
            }
            $owner->files()->create([
                'expense_id' => $expense->id, 'local_unit_id' => $expense->local_unit_id,
                'path' => $path, 'mime' => $mime, 'extension' => $extension,
                'sha256' => $digest, 'size_bytes' => $upload->getSize(),
            ]);
        }
    }

    private function format(UploadedFile $file, bool $fiscal): array
    {
        $path = $file->isValid() ? $file->getRealPath() : null;
        $extension = strtolower($file->getClientOriginalExtension());
        if ($path && $file->getSize() > 0 && $file->getSize() <= self::MAX_KIB * 1024) {
            if ($fiscal && $extension === 'xml') {
                if ($this->validXml($path)) {
                    return ['application/xml', 'xml'];
                }
                throw ValidationException::withMessages(['files' => 'Envie um XML válido, sem declaração de entidades externas.']);
            }
            if ($extension === 'webp' && $file->getMimeType() === 'image/webp') {
                $image = @getimagesize($path);
                if ($image && $image[2] === IMAGETYPE_WEBP && $image[0] <= 6000 && $image[1] <= 6000) {
                    return ['image/webp', 'webp'];
                }
            }
            try {
                $format = LibraryFormat::inspect($file);

                return [$format->mime(), $format->extension()];
            } catch (ValidationException) {
                // Keep the error attached to the treasury upload field.
            }
        }

        throw ValidationException::withMessages(['files' => 'Escolha arquivos PDF, JPEG, PNG ou WebP válidos. Notas fiscais também aceitam XML.']);
    }

    private function validXml(string $path): bool
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new XMLReader;
        try {
            if (! $reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT)) {
                return false;
            }
            $hasRoot = false;
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    return false;
                }
                if ($reader->nodeType === XMLReader::ELEMENT) {
                    $hasRoot = true;
                }
            }

            return $hasRoot && libxml_get_errors() === [];
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function response(TreasuryFile $file, bool $preview): StreamedResponse
    {
        try {
            $stream = Storage::disk('library')->readStream($file->path);
        } catch (UnableToReadFile) {
            abort(404);
        }
        abort_unless(is_resource($stream), 404);
        $preview = $preview && $file->extension !== 'xml';

        return response()->stream(static function () use ($stream) {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $file->extension === 'xml' ? 'application/octet-stream' : $file->mime,
            'Content-Length' => (string) $file->size_bytes,
            'Content-Disposition' => HeaderUtils::makeDisposition($preview ? 'inline' : 'attachment', $file->downloadName()),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
