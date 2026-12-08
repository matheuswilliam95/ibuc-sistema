<?php

namespace App\Http\Middleware;

use App\Accounts\AccountSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class RequireAccountLogin
{
    public function __construct(private readonly AccountSession $session) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->session->user($request);
        if (! $user) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort_if($request->expectsJson(), 401);

            return redirect()->route('accounts.login');
        }
        // Downstream handlers use the same fresh account that matched the session version.
        Auth::setUser($user);

        return $next($request);
    }
}
