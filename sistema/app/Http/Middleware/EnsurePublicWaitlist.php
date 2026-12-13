<?php

namespace App\Http\Middleware;

use App\Support\EvaluationEnvironment;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsurePublicWaitlist
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(EvaluationEnvironment::allowsRequest($request) || EvaluationEnvironment::isHomologationOrigin($request), 404);
        app(EnsureStructureDemo::class)->assertDedicatedDatabase();

        return $next($request);
    }
}
