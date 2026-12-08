<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureAccountDemo
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('accounts.demo_enabled') && app()->environment(['local', 'testing']), 404);
        app()->setLocale('pt_BR');

        return $next($request);
    }
}
