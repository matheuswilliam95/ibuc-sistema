<?php

namespace App\Library;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Models\PrivateFile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class LibraryDownloads
{
    public function __construct(private readonly AccessControl $access) {}

    public function url(string $route, array $parameters, User $actor, AccessContext $context): string
    {
        return URL::temporarySignedRoute($route, now()->addMinutes(5), $parameters + ['context' => $this->binding($actor, $context)]);
    }

    public function context(Request $request): AccessContext
    {
        $actor = $request->user();
        abort_unless($actor, 403);
        $context = $this->access->current($actor);
        $binding = $request->query('context');
        abort_unless(is_string($binding) && hash_equals($this->binding($actor, $context), $binding), 403);

        return $context;
    }

    public function response(PrivateFile $material, mixed $stream): StreamedResponse
    {
        return response()->streamDownload(static function () use ($stream) {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $material->downloadName(), [
            'Content-Type' => $material->format->mime(),
            'Content-Length' => (string) $material->size_bytes,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }

    private function binding(User $actor, AccessContext $context): string
    {
        return hash('sha256', $context->key().':'.$actor->auth_version);
    }
}
