<?php

namespace App\Accounts;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use JsonException;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Cookie;

final class HomologationAccess
{
    public const COOKIE = 'ibuc_homologation_access';

    public function configured(): bool
    {
        $file = config('structure.homologation_htpasswd');

        return is_string($file) && is_file($file) && is_readable($file);
    }

    public function grant(string $username, #[SensitiveParameter] string $password): ?Cookie
    {
        $hash = $this->passwordHash($username);
        if ($hash === null || ! password_verify($password, $hash)) {
            return null;
        }

        $expiresAt = now()->addHours(8);
        $value = Crypt::encryptString(json_encode([
            'username' => $username,
            'expires_at' => $expiresAt->timestamp,
            'credential' => hash('sha256', $hash),
        ], JSON_THROW_ON_ERROR));

        return new Cookie(self::COOKIE, $value, $expiresAt, '/', null, true, true, false, Cookie::SAMESITE_LAX);
    }

    public function allows(Request $request): bool
    {
        $value = $request->cookie(self::COOKIE);
        if (! is_string($value)) {
            return false;
        }

        try {
            $payload = json_decode(Crypt::decryptString($value), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return false;
        }

        if (! is_string($payload['username'] ?? null) || ! is_string($payload['credential'] ?? null)
            || ! is_int($payload['expires_at'] ?? null) || $payload['expires_at'] <= now()->timestamp) {
            return false;
        }

        $hash = $this->passwordHash($payload['username']);

        return $hash !== null && hash_equals(hash('sha256', $hash), $payload['credential']);
    }

    private function passwordHash(string $username): ?string
    {
        if (! $this->configured()) {
            return null;
        }

        foreach (file(config('structure.homologation_htpasswd'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $entry) {
            [$user, $hash] = array_pad(explode(':', $entry, 3), 2, null);
            if ($user === $username && is_string($hash) && $hash !== '') {
                return $hash;
            }
        }

        return null;
    }
}
