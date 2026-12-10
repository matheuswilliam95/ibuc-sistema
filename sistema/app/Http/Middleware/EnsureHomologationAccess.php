<?php

namespace App\Http\Middleware;

use App\Support\EvaluationEnvironment;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureHomologationAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment('homologation')) {
            return $next($request);
        }

        abort_unless(EvaluationEnvironment::allowsRequest($request), 404);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
