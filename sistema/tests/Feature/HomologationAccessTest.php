<?php

namespace Tests\Feature;

use Tests\TestCase;

final class HomologationAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('env', 'homologation');
        config([
            'app.url' => 'https://ibuc.example',
            'app.debug' => false,
            'structure.demo_enabled' => true,
            'structure.homologation_origin' => 'https://ibuc.example',
            'accounts.demo_enabled' => true,
            'session.driver' => 'array',
            'database.default' => 'pgsql',
            'database.connections.pgsql.host' => '127.0.0.1',
            'database.connections.pgsql.url' => null,
            'database.connections.pgsql.database' => 'ibuc_structure_demo',
        ]);
    }

    public function test_homologation_requires_https_at_the_configured_origin_and_server_authorization(): void
    {
        $this->get('https://ibuc.example/app')->assertNotFound();
        $this->get('https://ibuc.example/app', ['Ibuc-Homologation-Authorized' => '1'])->assertNotFound();

        $this->withServerVariables(['IBUC_HOMOLOGATION_AUTHORIZED' => '1', 'REMOTE_ADDR' => '192.0.2.27']);
        $this->get('http://ibuc.example/app')->assertNotFound();
        $this->get('https://other.example/app')->assertNotFound();
        $this->get('https://ibuc.example/')->assertRedirect(route('pwa.start'));
        $this->get('https://ibuc.example/app')->assertRedirect(route('accounts.login'));
        $this->get('https://ibuc.example/conta/entrar')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('brand/entrada-estudo-biblico.webp', false)
            ->assertSee('aria-controls="password"', false)
            ->assertSee(route('accounts.forgot'), false)
            ->assertSee(route('accounts.invitation'), false);

        config(['app.debug' => true]);
        $this->get('https://ibuc.example/app')->assertNotFound();
    }

    public function test_homologation_limits_the_database_and_keeps_public_pwa_resources_accessible(): void
    {
        config(['database.connections.pgsql.database' => 'ibuc_production']);
        $this->withServerVariables(['IBUC_HOMOLOGATION_AUTHORIZED' => '1']);
        $this->get('https://ibuc.example/app')->assertNotFound();

        $this->withServerVariables([]);
        $this->get('https://ibuc.example/manifest.webmanifest')->assertOk();
        $this->get('https://ibuc.example/sem-conexao')->assertOk()->assertHeader('X-IBUC-Offline', 'public');
    }
}
