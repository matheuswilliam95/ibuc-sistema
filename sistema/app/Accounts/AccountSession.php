<?php

namespace App\Accounts;

use App\Access\AccessControl;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class AccountSession
{
    public const KEY = 'ibuc.account_login';

    public function start(Request $request, User $user): void
    {
        $request->session()->invalidate();
        Auth::login($user);
        $request->session()->put(self::KEY, [
            'user_id' => $user->id, 'version' => $user->auth_version,
            'password_at' => now()->timestamp, 'mfa' => false,
        ]);
    }

    public function user(Request $request): ?User
    {
        $login = $request->session()->get(self::KEY);
        if (! is_array($login) || ! $request->user() || ($login['user_id'] ?? null) !== $request->user()->id) {
            return null;
        }
        $user = User::whereKey($request->user()->id)->whereNull('demo_code')->where('is_active', true)->first();

        return $user && $user->auth_version === ($login['version'] ?? null) ? $user : null;
    }

    public function next(Request $request, User $user): string
    {
        if (! $user->hasVerifiedEmail()) {
            return 'accounts.verification.notice';
        }
        if ($user->mfa_confirmed_at && ! $request->session()->get(self::KEY.'.mfa')) {
            return 'accounts.mfa.challenge';
        }
        $access = app(AccessControl::class);
        if ($access->professionalAssignments($user)->inEffect()->exists()) {
            return $user->mfa_confirmed_at ? 'access.contexts' : 'accounts.mfa.setup';
        }
        if ($user->registrationRequest()->exists()) {
            return $access->hasFamilyContext($user) ? 'access.contexts' : 'accounts.request';
        }

        return 'access.contexts';
    }

    public function recentlyAuthenticated(Request $request): bool
    {
        return (int) $request->session()->get(self::KEY.'.password_at', 0) > now()->subMinutes(10)->timestamp;
    }

    public function passMfa(Request $request, User $user): void
    {
        $request->session()->forget(AccessControl::SESSION_KEY);
        $request->session()->regenerate(true);
        $request->session()->put(self::KEY.'.version', $user->auth_version);
        $request->session()->put(self::KEY.'.mfa', true);
    }
}
