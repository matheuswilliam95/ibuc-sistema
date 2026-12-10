<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;

final class PwaController extends Controller
{
    public function manifest(): JsonResponse
    {
        return response()->json([
            'id' => '/app',
            'name' => 'IBUC · Instituto Bíblico Único Caminho',
            'short_name' => 'IBUC',
            'lang' => 'pt-BR',
            'start_url' => '/app',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#f7f8f5',
            'theme_color' => '#326748',
            'icons' => [
                ['src' => '/brand/pwa/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/brand/pwa/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/brand/pwa/maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], headers: ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-cache']);
    }

    public function offline(): Response
    {
        $html = $this->offlinePage();
        $styleHash = base64_encode(hash('sha256', $html['styles'], binary: true));

        return response($html['body'], headers: [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "default-src 'none'; style-src 'sha256-{$styleHash}'; img-src data:; base-uri 'none'; frame-ancestors 'none'",
            'Cache-Control' => 'no-cache',
            'X-IBUC-Offline' => 'public',
        ]);
    }

    public function worker(): Response
    {
        $source = File::get(resource_path('js/pwa-worker.js'));
        $version = substr(hash('sha256', $source.$this->offlinePage()['body']), 0, 20);

        return response('const offlineVersion = '.json_encode($version, JSON_THROW_ON_ERROR).";\n".$source, headers: [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'Cache-Control' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function assetLinks(Request $request): JsonResponse
    {
        $origin = rtrim((string) config('pwa.android_origin'), '/');
        $package = (string) config('pwa.android_package');
        $certificates = array_map(static fn (string $fingerprint): string => strtoupper(trim($fingerprint)),
            explode(',', (string) config('pwa.android_fingerprints')));

        abort_unless($request->isSecure() && $request->getSchemeAndHttpHost() === $origin
            && preg_match('/\A[A-Za-z][A-Za-z0-9_]*(\.[A-Za-z][A-Za-z0-9_]*)+\z/', $package) === 1
            && collect($certificates)->every(fn (string $value) => preg_match('/\A(?:[0-9A-F]{2}:){31}[0-9A-F]{2}\z/', $value) === 1), 404);

        return response()->json([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => ['namespace' => 'android_app', 'package_name' => $package, 'sha256_cert_fingerprints' => array_values(array_unique($certificates))],
        ]], headers: ['Cache-Control' => 'public, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function offlinePage(): array
    {
        // Use the shared tokens and controls with system fonts, so the page needs no other requests.
        $tokens = preg_replace('/@font-face\s*\{[^}]*\}/', '', File::get(resource_path('css/tokens.css')));
        $styles = str_replace(["\r\n", "\r"], "\n", $tokens.File::get(resource_path('css/base.css'))
            .File::get(resource_path('css/components.css')).File::get(resource_path('css/offline.css')));
        $icon = base64_encode(File::get(public_path('brand/pwa/icon-192.png')));

        return ['styles' => $styles, 'body' => view('pwa.offline', compact('styles', 'icon'))->render()];
    }
}
