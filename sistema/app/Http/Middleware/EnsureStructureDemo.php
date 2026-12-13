<?php

namespace App\Http\Middleware;

use App\Audit\RejectedOperationAudit;
use App\Support\EvaluationEnvironment;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureStructureDemo
{
    public function handle(Request $request, Closure $next): Response
    {
        $this->assertAllowed($request);
        $response = $next($request);
        RejectedOperationAudit::record($request, $response);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    public function assertAllowed(Request $request): void
    {
        abort_unless(EvaluationEnvironment::allowsRequest($request), 404);
        $this->assertDedicatedDatabase();
    }

    public function assertDedicatedDatabase(): void
    {
        $connection = config('database.default');
        $database = config("database.connections.$connection.database");
        $dedicated = in_array($database, ['ibuc_structure_demo', 'ibuc_structure_test'], true)
            || (app()->environment('local') && $database === 'ibuc_structure_local');
        abort_unless(
            EvaluationEnvironment::enabled()
            && config('structure.demo_enabled')
            && config("database.connections.$connection.driver") === 'pgsql'
            && in_array(config("database.connections.$connection.host"), ['127.0.0.1', '::1', 'localhost'], true)
            && in_array(config("database.connections.$connection.url"), [null, ''], true)
            && $dedicated,
            404,
        );

    }
}
