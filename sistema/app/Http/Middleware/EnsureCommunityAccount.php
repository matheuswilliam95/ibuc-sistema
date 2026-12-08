<?php

namespace App\Http\Middleware;

use App\Access\DemoAccounts;
use App\Accounts\AccountSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureCommunityAccount
{
    public function __construct(private readonly AccountSession $session) {}

    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        // T07's simulated identities remain available only within the loopback demo guard.
        if (! $actor || array_key_exists($actor->demo_code ?? '', DemoAccounts::NAMES)) {
            return $next($request);
        }

        $user = config('accounts.demo_enabled') ? $this->session->user($request) : null;
        $destination = $user ? $this->session->next($request, $user) : 'accounts.login';
        if ($destination === 'access.contexts') {
            return $next($request);
        }
        abort_if($request->expectsJson() || $request->hasHeader('X-Livewire'), 403);

        return redirect()->route(config('accounts.demo_enabled') ? $destination : 'access.demo');
    }
}
