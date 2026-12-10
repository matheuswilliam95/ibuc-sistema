<?php

namespace Tests\Feature;

use Tests\TestCase;

class PwaTest extends TestCase
{
    public function test_the_manifest_installs_at_the_application_entry_with_real_png_icons(): void
    {
        $manifest = $this->get('/manifest.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')
            ->assertHeaderMissing('Set-Cookie')->assertJsonPath('start_url', '/app')->assertJsonPath('scope', '/')
            ->assertJsonPath('display', 'standalone')->assertJsonPath('icons.2.purpose', 'maskable')->json();
        foreach ($manifest['icons'] as $icon) {
            [$width, $height, $format] = getimagesize(public_path(ltrim($icon['src'], '/')));
            $this->assertSame($icon['sizes'], "{$width}x{$height}");
            $this->assertSame(IMAGETYPE_PNG, $format);
        }
    }

    public function test_the_worker_and_independent_offline_page_are_served_without_sessions(): void
    {
        $offline = $this->get('/sem-conexao')->assertOk()->assertHeader('X-IBUC-Offline', 'public')->assertHeaderMissing('Set-Cookie')
            ->assertSee('Sem conexão')->assertSee('Tentar novamente')->assertSee('href="/app"', false);
        $this->assertSame(1, preg_match('~<style>(.*?)</style>~s', $offline->getContent(), $styles));
        $hash = base64_encode(hash('sha256', $styles[1], binary: true));
        $this->assertStringContainsString("'sha256-{$hash}'", $offline->headers->get('Content-Security-Policy'));

        $worker = $this->get('/service-worker.js')->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=UTF-8')
            ->assertHeaderMissing('Set-Cookie')->assertSee("const offlineUrl = '/sem-conexao';", false);
        $this->assertMatchesRegularExpression('/\Aconst offlineVersion = "[0-9a-f]{20}";/', $worker->getContent());
    }

    public function test_association_is_only_published_on_the_configured_https_origin_with_valid_signers(): void
    {
        $path = '/.well-known/assetlinks.json';
        $host = 'piloto.ibuc.example';
        $fingerprint = str_repeat('AB:', 31).'AB';
        $this->get('https://'.$host.$path)->assertNotFound();

        config(['pwa.android_origin' => 'https://'.$host, 'pwa.android_package' => 'org.example.ibuc',
            'pwa.android_fingerprints' => strtolower($fingerprint).','.$fingerprint]);
        $this->get('http://'.$host.$path)->assertNotFound();
        $this->get('https://outro.example'.$path)->assertNotFound();
        $this->get('https://'.$host.$path)->assertOk()->assertHeader('Content-Type', 'application/json')
            ->assertHeaderMissing('Set-Cookie')->assertExactJson([[
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => ['namespace' => 'android_app', 'package_name' => 'org.example.ibuc', 'sha256_cert_fingerprints' => [$fingerprint]],
            ]]);
        config(['pwa.android_fingerprints' => $fingerprint.', inválida']);
        $this->get('https://'.$host.$path)->assertNotFound();
    }
}
