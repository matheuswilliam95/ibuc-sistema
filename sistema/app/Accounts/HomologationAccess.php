<?php

namespace App\Accounts;

use App\Http\Middleware\EnsureStructureDemo;
use App\Models\User;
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

        return $this->cookie([
            'username' => $username,
            'credential' => hash('sha256', $hash),
        ]);
    }

    public function grantAccount(User $account): Cookie
    {
        abort_unless(config('accounts.demo_enabled') && $account->isPilotProvisioned() && $account->is_active, 403);

        return $this->cookie([
            'account_id' => $account->id,
            'credential' => hash('sha256', $account->password),
        ]);
    }

    public function allows(Request $request): bool
    {
        $payload = $this->payload($request);
        if (! $payload) {
            return false;
        }

        if (is_int($payload['account_id'] ?? null) && config('accounts.demo_enabled')) {
            app(EnsureStructureDemo::class)->assertDedicatedDatabase();
            $account = User::whereKey($payload['account_id'])->whereNull('demo_code')->whereNotNull('pilot_provisioned_by')
                ->where('is_active', true)->first();

            return $account !== null && hash_equals(hash('sha256', $account->password), $payload['credential']);
        }

        $hash = is_string($payload['username'] ?? null) ? $this->passwordHash($payload['username']) : null;

        return $hash !== null && hash_equals(hash('sha256', $hash), $payload['credential']);
    }

    public function grantedByAccount(Request $request): bool
    {
        return is_int($this->payload($request)['account_id'] ?? null);
    }

    private function payload(Request $request): ?array
    {
        $value = $request->cookie(self::COOKIE);
        if (! is_string($value)) {
            return null;
        }
        try {
            $payload = json_decode(Crypt::decryptString($value), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }

        if (! is_array($payload) || ! is_string($payload['credential'] ?? null)
            || ! is_int($payload['expires_at'] ?? null) || $payload['expires_at'] <= now()->timestamp) {
            return null;
        }

        return $payload;
    }

    private function cookie(array $payload): Cookie
    {
        $expiresAt = now()->addHours(8);
        $value = Crypt::encryptString(json_encode($payload + ['expires_at' => $expiresAt->timestamp], JSON_THROW_ON_ERROR));

        return new Cookie(self::COOKIE, $value, $expiresAt, '/', null, true, true, false, Cookie::SAMESITE_LAX);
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
