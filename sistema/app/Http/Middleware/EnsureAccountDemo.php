<?php

namespace App\Http\Middleware;

use App\Support\EvaluationEnvironment;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureAccountDemo
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('accounts.demo_enabled') && EvaluationEnvironment::enabled(), 404);
        app()->setLocale('pt_BR');

        return $next($request);
    }
}
