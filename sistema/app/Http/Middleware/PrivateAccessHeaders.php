<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PrivateAccessHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->user() || $request->hasHeader('X-Livewire') || $request->is('acessos/*', 'estrutura*', 'familia/*', 'minha-familia', 'meu-trabalho', 'pessoas/*', 'conta', 'conta/*', 'acervo', 'acervo/*', 'avisos', 'avisos/*', 'topicos', 'topicos/*', 'agenda', 'agenda/*', 'materiais', 'materiais/*', 'homologacao/*', 'lista-de-espera/*')) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }

        return $response;
    }
}
