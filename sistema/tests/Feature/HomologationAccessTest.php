<?php

namespace Tests\Feature;

use App\Accounts\HomologationAccess;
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
            'structure.examples_enabled' => true,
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
            ->assertSee(route('accounts.invitation'), false)
            ->assertDontSee('Perfis de demonstração')
            ->assertDontSee('Caixa de demonstração');
        $this->get('https://ibuc.example/acessos/demonstracao')->assertRedirect(route('pwa.start'));
        $csrf = 'csrf-demonstracao';
        $this->withSession(['_token' => $csrf])->post('https://ibuc.example/acessos/demonstracao', [
            '_token' => $csrf, 'account' => 'ana',
        ])->assertNotFound();
        $this->get('https://ibuc.example/conta/caixa')->assertNotFound();
        $this->get('https://ibuc.example/jornadas')->assertRedirect(route('pwa.start'));
        $this->get('https://ibuc.example/identidade-visual')->assertRedirect(route('pwa.start'));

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

    public function test_the_branded_form_requires_valid_credentials_and_a_verified_cookie_at_nginx(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ibuc-access-');
        $form = 'https://ibuc.example/homologacao/entrar';
        $verification = 'https://ibuc.example/homologacao/verificar';
        $password = 'senha-ficticia-de-homologacao';
        $csrf = 'token-csrf-de-teste';

        try {
            config(['structure.homologation_htpasswd' => $file]);
            file_put_contents($file, 'avaliacao-teste:'.password_hash($password, PASSWORD_BCRYPT, ['cost' => 4])."\n");

            $this->get($form)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
                ->assertSee('data:image/webp;base64,', false)
                ->assertSee('brand/entrada-estudo-biblico-480.avif', false)
                ->assertSee('brand/entrada-estudo-biblico.webp', false)->assertSee('Acessar homologação');
            $this->get('http://ibuc.example/homologacao/entrar')->assertNotFound();
            $this->get('https://other.example/homologacao/entrar')->assertNotFound();
            $this->post($form, ['homologation_user' => 'avaliacao-teste', 'homologation_password' => $password])->assertStatus(419);
            $this->withSession(['_token' => $csrf])->from($form)
                ->post($form, ['_token' => $csrf, 'homologation_user' => 'avaliacao-teste', 'homologation_password' => 'senha-incorreta'])
                ->assertRedirect($form)->assertSessionHasErrors('homologation_password')
                ->assertSessionMissing('_old_input.homologation_password')->assertCookieMissing(HomologationAccess::COOKIE);

            $response = $this->post($form, ['_token' => $csrf, 'homologation_user' => 'avaliacao-teste', 'homologation_password' => $password]);
            $response->assertRedirect(route('accounts.login'))->assertCookie(HomologationAccess::COOKIE, encrypted: false);
            $cookie = $response->getCookie(HomologationAccess::COOKIE, decrypt: false);
            $this->assertTrue($cookie->isSecure());
            $this->assertTrue($cookie->isHttpOnly());
            $this->assertSame('lax', $cookie->getSameSite());

            $this->withUnencryptedCookie(HomologationAccess::COOKIE, $cookie->getValue());
            $this->get($verification, ['Ibuc-Homologation-Check' => '1'])->assertNotFound();
            $this->get('https://ibuc.example/conta/entrar')->assertNotFound();
            $this->withServerVariables(['IBUC_HOMOLOGATION_CHECK' => '1']);
            $this->get($verification)->assertNoContent();

            $this->travel(9)->hours();
            $this->get($verification)->assertUnauthorized();
            $this->travelBack();

            file_put_contents($file, 'avaliacao-teste:'.password_hash('senha-ficticia-renovada', PASSWORD_BCRYPT, ['cost' => 4])."\n");
            $this->get($verification)->assertUnauthorized();
            $this->withUnencryptedCookie(HomologationAccess::COOKIE, 'cookie-invalido')->get($verification)->assertUnauthorized();
        } finally {
            unlink($file);
        }
    }
}
