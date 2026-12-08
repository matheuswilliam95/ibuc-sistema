<?php

namespace App\Http\Middleware;

use App\Access\AccessControl;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class RequireAccessContext
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()) {
            return $request->expectsJson() ? abort(401) : redirect()->route('access.demo');
        }
        try {
            app(AccessControl::class)->current($request->user());
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 403) {
                throw $exception;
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
