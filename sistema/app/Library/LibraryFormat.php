<?php

namespace App\Library;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

enum LibraryFormat: string
{
    public const MAX_KIB = 10 * 1024;

    case Pdf = 'pdf';
    case Png = 'png';
    case Jpeg = 'jpeg';

    public function mime(): string
    {
        return match ($this) {
            self::Pdf => 'application/pdf',
            self::Png => 'image/png',
            self::Jpeg => 'image/jpeg',
        };
    }

    public function extension(): string
    {
        return $this === self::Jpeg ? 'jpg' : $this->value;
    }

    public static function inspect(UploadedFile $file): self
    {
        $path = $file->getRealPath();
        $size = $file->isValid() ? $file->getSize() : false;
        if (! $path || ! $size || $size > self::MAX_KIB * 1024) {
            throw ValidationException::withMessages(['file' => 'Selecione um arquivo válido de até 10 MB.']);
        }

        $format = match ($file->getMimeType()) {
            'application/pdf' => self::Pdf,
            'image/png' => self::Png,
            'image/jpeg' => self::Jpeg,
            default => null,
        };
        $extension = strtolower($file->getClientOriginalExtension());
        if ($format === null || ! in_array($extension, $format === self::Jpeg ? ['jpg', 'jpeg'] : [$format->extension()], true)
            || ! $format->matchesStructure($path, $size)) {
            throw ValidationException::withMessages(['file' => 'Escolha um PDF, PNG ou JPEG válido com a extensão correspondente.']);
        }

        return $format;
    }

    private function matchesStructure(string $path, int $size): bool
    {
        if ($this === self::Pdf) {
            $header = file_get_contents($path, length: 16);
            $tail = file_get_contents($path, offset: max(0, $size - 1024));

            return is_string($header) && preg_match('/\A%PDF-(1\.[0-7]|2\.0)[\r\n]/', $header) === 1
                && is_string($tail) && str_ends_with(rtrim($tail), '%%EOF');
        }

        $image = @getimagesize($path);

        return $image && $image['mime'] === $this->mime()
            && $image[0] >= 1 && $image[1] >= 1 && $image[0] <= 6000 && $image[1] <= 6000;
    }
}
