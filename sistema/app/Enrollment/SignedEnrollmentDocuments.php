<?php

namespace App\Enrollment;

use App\Library\LibraryFormat;
use App\Models\EnrollmentSignedDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class SignedEnrollmentDocuments
{
    public function store(UploadedFile $upload, int $unitId): EnrollmentSignedDocument
    {
        $format = LibraryFormat::inspect($upload);
        $path = 'enrollment-signatures/'.$unitId.'/'.Str::uuid().'.enc';
        $document = new EnrollmentSignedDocument(['path' => $path, 'format' => $format, 'size_bytes' => $upload->getSize()]);

        try {
            if (! Storage::disk('library')->put($path, Crypt::encryptString($upload->get()))) {
                throw ValidationException::withMessages(['file' => 'Não foi possível guardar a digitalização. Tente novamente.']);
            }
            $document->save();
        } catch (Throwable $failure) {
            $this->discard($document);
            throw $failure;
        }

        return $document;
    }

    public function discard(EnrollmentSignedDocument $document): void
    {
        try {
            Storage::disk('library')->delete($document->path);
        } catch (Throwable $cleanupFailure) {
            report($cleanupFailure);
        }
    }

    public function download(EnrollmentSignedDocument $document): StreamedResponse
    {
        $disk = Storage::disk('library');
        abort_unless($disk->exists($document->path), 404);
        $contents = Crypt::decryptString($disk->get($document->path));

        return response()->streamDownload(static function () use ($contents): void {
            echo $contents;
        }, 'matricula-assinada.'.$document->format->extension(), [
            'Content-Type' => $document->format->mime(),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }
}
