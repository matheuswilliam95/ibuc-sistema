<?php

namespace App\Http\Middleware;

use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditResult;
use App\Audit\AuditTrail;
use App\Support\EvaluationEnvironment;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class RequireAccessContext
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()) {
            abort_if($request->expectsJson(), 401);

            return redirect()->route(EvaluationEnvironment::examplesEnabled() ? 'access.demo' : 'accounts.login');
        }
        try {
            app(AccessControl::class)->current($request->user());
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 403) {
                throw $exception;
            }
            if ($request->session()->has(AccessControl::SESSION_KEY)) {
                AuditTrail::record(AuditAction::ContextRejected, $request->user()->id, result: AuditResult::Denied);
            }
            $request->session()->forget(AccessControl::SESSION_KEY);
            if (! $request->isMethod('GET') || $request->expectsJson() || $request->hasHeader('X-Livewire')) {
                abort(403);
            }

            return redirect()->route('access.contexts')->with('status', 'Escolha um contexto vigente. O acesso anterior pode ter sido encerrado.');
        }

        return $next($request);
    }
}
