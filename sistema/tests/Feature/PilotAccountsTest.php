<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Accounts\AccountLinks;
use App\Accounts\AccountSession;
use App\Accounts\HomologationAccess;
use App\Accounts\LinkPurpose;
use App\Audit\AuditAction;
use App\Models\AccessAssignment;
use App\Models\AccountLink;
use App\Models\Classroom;
use App\Models\LocalUnit;
use App\Models\UnitResponsibility;
use App\Models\UnitWaitlist;
use App\Models\User;
use App\Organization\ResponsibilityArea;
use App\Waitlist\UnitWaitlists;
use Database\Seeders\StructureDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\PostgresTestCase;

final class PilotAccountsTest extends PostgresTestCase
{
    private const PASSWORD = 'Senha ficticia de ensaio 123';

    private const NEW_PASSWORD = 'Nova senha de ensaio 456';

    private AccessAssignment $administrator;

    private LocalUnit $unit;

    private LocalUnit $otherUnit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-21 16:00:00', 'America/Sao_Paulo'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true, 'accounts.direct_pilot_enabled' => true, 'structure.examples_enabled' => false]);
        $this->seed(StructureDemoSeeder::class);
        $this->unit = LocalUnit::where('code', 'JARDIM')->sole();
        $this->otherUnit = LocalUnit::where('code', 'FAROL')->sole();
        $operator = User::factory()->create(['is_active' => true, 'mfa_confirmed_at' => now()]);
        $custody = User::factory()->create(['is_active' => false]);
        $this->administrator = AccessAssignment::create([
            'user_id' => $operator->id, 'role' => 'global_admin', 'scope' => 'global',
            'requested_by' => $custody->id, 'approved_by' => $custody->id, 'starts_at' => now()->subDay(),
            'approved_at' => now()->subDay(), 'decision_reference' => 'DEMO-CUSTODIA',
            'reason' => 'Atribuição fictícia para ensaio.', 'status' => 'active',
        ]);
        $this->enter($this->administrator);
    }

    public function test_the_directly_created_secretary_can_sign_in_and_consult_the_scoped_waitlist(): void
    {
        $this->get(route('access.assignments'))->assertOk()->assertSee('Cadastrar conta do piloto');
        $this->get(route('accounts.pilot.create'))->assertOk()->assertSee('E-mail de acesso')->assertSee('Secretaria');
        $account = $this->createAccount('secretaria@example.test', 'secretary', 'unit:'.$this->unit->id);
        $grant = $account->accessAssignments()->sole();
        $this->assertFalse($account->hasVerifiedEmail());
        $this->assertTrue($account->hasAccessEmail());
        $this->assertTrue(Hash::check(self::PASSWORD, $account->password));
        $this->assertTrue($grant->pilot_grant);
        $this->assertSame($this->unit->id, $grant->local_unit_id);
        $this->assertSame(0, AccountLink::where('recipient', $account->email)->count());
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::PilotAccountCreated->value, 'resource_id' => $account->id, 'local_unit_id' => $this->unit->id]);
        $this->get(route('accounts.pilot.index'))->assertOk()->assertSee('E-mail provisório')->assertSee($account->email);
        $this->postJson(route('accounts.pilot.store'), $this->fields($account->email, 'secretary', 'unit:'.$this->unit->id))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame(1, $account->accessAssignments()->count());

        $list = UnitWaitlist::create([
            'local_unit_id' => $this->unit->id, 'public_token' => bin2hex(random_bytes(16)),
            'controller_name' => 'Instituição de Ensaio', 'privacy_email' => 'privacidade@example.test',
            'retention_days' => 90, 'is_open' => true,
        ]);
        $this->post(route('access.logout'))->assertRedirect();
        $this->post(route('waitlist.public.store', ['token' => $list->public_token]), [
            'guardian_name' => 'Responsável de Ensaio', 'guardian_relationship' => 'father', 'guardian_phone' => '(31) 99999-0000',
            'child_name' => 'Criança de Ensaio', 'birth_date' => '2018-04-10',
            'consent' => '1', 'notice_version' => '1', 'notice_text_version' => (string) UnitWaitlists::NOTICE_TEXT_VERSION,
        ])->assertStatus(303);
        $this->post(route('accounts.authenticate'), ['email' => $account->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('accounts.mfa.setup'));
        $this->get(route('access.contexts'))->assertRedirect(route('accounts.mfa.setup'));
        $this->post(route('accounts.mfa.start'))->assertRedirect(route('accounts.mfa.setup'));
        $totp = new Google2FA;
        $secret = Crypt::decryptString(session('ibuc.mfa_enrollment'));
        $code = $totp->oathTotp($secret, intdiv(now()->timestamp, $totp->getKeyRegeneration()));
        $this->post(route('accounts.mfa.enable'), ['mfa_code' => $code])->assertRedirect(route('accounts.mfa.codes'));
        $this->get(route('access.contexts'))->assertOk()->assertSee('Secretaria')->assertSee($this->unit->name);
        $this->post(route('access.activate'), ['kind' => 'assignment', 'reference_id' => $grant->id])->assertRedirect(route('home.work'));
        $this->get(route('waitlist.queue', ['unit' => $this->unit->id]))->assertOk()->assertSee('Criança de Ensaio')->assertSee('Responsável de Ensaio');
        $this->get(route('waitlist.queue', ['unit' => $this->otherUnit->id]))->assertNotFound();
        $this->get(route('accounts.pilot.index'))->assertForbidden();
        $this->assertFalse($account->fresh()->hasVerifiedEmail());

        config(['accounts.direct_pilot_enabled' => false]);
        $this->get(route('waitlist.queue', ['unit' => $this->unit->id]))->assertRedirect(route('accounts.verification.notice'));
        $this->post(route('access.logout'))->assertRedirect();
        $this->post(route('accounts.authenticate'), ['email' => $account->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('accounts.mfa.challenge'));
        $this->travel(31)->seconds();
        $challenge = $totp->oathTotp($secret, intdiv(now()->timestamp, $totp->getKeyRegeneration()));
        $this->post(route('accounts.mfa.verify'), ['mfa_code' => $challenge])->assertRedirect(route('access.contexts'));
        $this->get(route('accounts.credentials'))->assertOk();
    }

    public function test_directors_can_assign_multiple_functions_and_use_the_responsibility_board_with_pilot_accounts(): void
    {
        $director = $this->createAccount('direcao@example.test', 'local_director', 'unit:'.$this->unit->id);
        $this->enter($director->accessAssignments()->sole());
        $this->postJson(route('accounts.pilot.store'), $this->fields('outra-unidade@example.test', 'secretary', 'unit:'.$this->otherUnit->id))
            ->assertNotFound();
        $this->postJson(route('accounts.pilot.store'), $this->fields('superior@example.test', 'regional_director', 'region:'.$this->unit->region_id))
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'outra-unidade@example.test']);
        $account = $this->createAccount('colaborador@example.test', 'unit_team', 'unit:'.$this->unit->id);
        $this->assertSame(0, $account->accessAssignments()->count());
        $this->get(route('responsibilities.create', ['unit' => $this->unit->id]))->assertOk()->assertSee($account->name);
        $this->post(route('responsibilities.store', ['unit' => $this->unit->id]), [
            'area' => ResponsibilityArea::Media->value, 'member_count' => 1,
            'starts_at' => now()->setTimezone($this->unit->region->timezone)->format('Y-m-d\TH:i'),
            'members' => [['user_id' => $account->id]], 'request_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $designation = UnitResponsibility::where('local_unit_id', $this->unit->id)->where('area', ResponsibilityArea::Media)->sole();
        $this->post(route('responsibilities.approve', ['unit' => $this->unit->id, 'designation' => $designation->id]), [
            'reference' => 'DEMO-PILOTO-MIDIA',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('active', $designation->fresh()->state());

        $this->get(route('accounts.pilot.contexts.create', ['account' => $account->id]))->assertOk()->assertSee('Adicionar contexto');
        $contextRoute = route('accounts.pilot.contexts.store', ['account' => $account->id]);
        $this->post($contextRoute, ['role' => 'secretary', 'scope_key' => 'unit:'.$this->unit->id])->assertRedirect();
        $classroom = Classroom::where('local_unit_id', $this->unit->id)->firstOrFail();
        $this->post($contextRoute, ['role' => 'teacher', 'scope_key' => 'classroom:'.$classroom->id])->assertRedirect();
        $this->post($contextRoute, ['role' => 'teacher', 'scope_key' => 'classroom:'.$classroom->id])->assertRedirect();
        $this->assertSame(3, $account->accessAssignments()->inEffect()->count());
        $secretary = $account->accessAssignments()->where('role', 'secretary')->sole();
        $this->post(route('accounts.pilot.contexts.revoke', ['account' => $account->id, 'assignment' => $secretary->id]))->assertRedirect();
        $this->assertSame('revoked', $secretary->fresh()->status);
        $this->assertSame(2, $account->accessAssignments()->inEffect()->count());
        $this->get(route('accounts.pilot.index'))->assertOk()->assertSee('Revogado');
    }

    public function test_a_pilot_global_context_does_not_replace_the_independent_institutional_approver(): void
    {
        $account = $this->createAccount('administracao-piloto@example.test', 'global_admin', null);
        $grant = $account->accessAssignments()->sole();
        $this->get(route('access.assignments'))->assertOk()->assertSee('Cadastrar segunda conta aprovadora');
        $this->enter($grant);
        $this->get(route('accounts.pilot.create'))->assertOk()->assertSee('Direção regional');
        $this->get(route('access.leadership.create', ['kind' => 'segunda-conta']))->assertForbidden();
        $this->postJson(route('access.revoke', ['assignment' => $this->administrator->id]))->assertNotFound();
        $this->postJson(route('accounts.pilot.store'), $this->fields('outro-global@example.test', 'global_admin', null))
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->enter($this->administrator);
        $this->get(route('access.assignments'))->assertOk()->assertSee('Cadastrar segunda conta aprovadora');
    }

    public function test_a_family_account_can_confirm_a_new_email_and_change_its_password_without_losing_its_registration(): void
    {
        $account = $this->createAccount('familia-piloto@example.test', 'family', 'unit:'.$this->unit->id);
        $registration = $account->registrationRequest()->sole();
        $this->assertNotNull($registration->invitation->consumed_at);
        $this->post(route('access.logout'))->assertRedirect();
        $this->post(route('accounts.authenticate'), ['email' => $account->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('accounts.request'));
        $this->get(route('accounts.request'))->assertOk()->assertSee('Solicitar vínculo')->assertSee('Minha conta');
        $this->get(route('accounts.credentials'))->assertOk()->assertSee('E-mail provisório');
        $this->postJson(route('accounts.credentials.password'), [
            'current_password' => 'Senha ficticia incorreta', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->post(route('accounts.credentials.password'), [
            'current_password' => self::PASSWORD, 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ])->assertRedirect(route('accounts.login'));
        $this->postJson(route('accounts.authenticate'), ['email' => $account->email, 'password' => self::PASSWORD])->assertUnprocessable();
        $this->post(route('accounts.authenticate'), ['email' => $account->email, 'password' => self::NEW_PASSWORD])->assertRedirect(route('accounts.request'));

        $newEmail = 'familia-confirmada@example.test';
        $this->post(route('accounts.credentials.email'), ['current_password' => self::NEW_PASSWORD, 'new_email' => $newEmail])
            ->assertRedirect(route('accounts.credentials'));
        $this->assertSame($account->email, $account->fresh()->email);
        $this->assertSame($newEmail, $account->fresh()->pending_email);
        $this->assertFalse($account->fresh()->hasVerifiedEmail());
        $token = app(AccountLinks::class)->issueAssistedCode(LinkPurpose::Verification, $newEmail, null);
        $this->post(route('accounts.verify'), ['link_token' => $token])->assertRedirect(route('accounts.login'));
        $this->assertSame($newEmail, $account->fresh()->email);
        $this->assertNull($account->fresh()->pending_email);
        $this->assertTrue($account->fresh()->hasVerifiedEmail());
        $this->assertSame($registration->id, $account->registrationRequest()->sole()->id);
        config(['accounts.direct_pilot_enabled' => false]);
        $this->post(route('accounts.authenticate'), ['email' => $newEmail, 'password' => self::NEW_PASSWORD])
            ->assertRedirect(route('accounts.request'));
        $this->get(route('accounts.request'))->assertOk();
    }

    public function test_only_direct_accounts_gain_unverified_access_and_the_feature_can_be_disabled(): void
    {
        $account = $this->createAccount('temporaria@example.test', 'secretary', 'unit:'.$this->unit->id);
        $this->post(route('access.logout'))->assertRedirect();
        $regular = User::factory()->unverified()->create(['is_active' => true, 'password' => self::PASSWORD, 'mfa_confirmed_at' => now()]);
        $this->post(route('accounts.authenticate'), ['email' => $regular->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('accounts.verification.notice'));
        $this->post(route('access.logout'))->assertRedirect();
        config(['accounts.direct_pilot_enabled' => false]);
        $this->post(route('accounts.authenticate'), ['email' => $account->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('accounts.verification.notice'));
        $this->get(route('accounts.credentials'))->assertOk()->assertSee('Minha conta');
        $this->get(route('access.contexts'))->assertRedirect(route('accounts.verification.notice'));
        $this->enter($this->administrator);
        $this->get(route('accounts.pilot.index'))->assertForbidden();
    }

    public function test_a_direct_account_can_use_its_own_credentials_at_the_homologation_gate(): void
    {
        $account = $this->createAccount('entrada-piloto@example.test', 'secretary', 'unit:'.$this->unit->id);
        $this->post(route('access.logout'))->assertRedirect();
        $file = tempnam(sys_get_temp_dir(), 'ibuc-pilot-access-');
        try {
            file_put_contents($file, 'avaliacao-teste:'.password_hash('Senha de ambiente ficticia', PASSWORD_BCRYPT, ['cost' => 4])."\n");
            $this->app->instance('env', 'homologation');
            config([
                'app.url' => 'https://ibuc.example', 'structure.homologation_origin' => 'https://ibuc.example',
                'app.debug' => false, 'structure.homologation_htpasswd' => $file,
            ]);
            $form = 'https://ibuc.example/homologacao/entrar';
            $this->get($form)->assertOk()->assertSee('Usuário ou e-mail');
            $csrf = 'csrf-conta-piloto';
            $response = $this->withSession(['_token' => $csrf])->post($form, [
                '_token' => $csrf, 'homologation_user' => $account->email, 'homologation_password' => self::PASSWORD,
            ]);
            $response->assertRedirect(route('accounts.mfa.setup'))->assertCookie(HomologationAccess::COOKIE, encrypted: false);
            $cookie = $response->getCookie(HomologationAccess::COOKIE, decrypt: false);
            $this->assertTrue($cookie->isSecure());
            $this->assertTrue($cookie->isHttpOnly());
            $this->withUnencryptedCookie(HomologationAccess::COOKIE, $cookie->getValue())
                ->withServerVariables(['IBUC_HOMOLOGATION_CHECK' => '1'])
                ->get('https://ibuc.example/homologacao/verificar')->assertNoContent();
            $account->forceFill(['password' => self::NEW_PASSWORD])->save();
            $this->get('https://ibuc.example/homologacao/verificar')->assertUnauthorized();
        } finally {
            unlink($file);
        }
    }

    private function createAccount(string $email, string $role, ?string $scope): User
    {
        $this->post(route('accounts.pilot.store'), $this->fields($email, $role, $scope))
            ->assertRedirect(route('accounts.pilot.index', ['region' => session(AccessControl::SESSION_KEY.'.id') === $this->administrator->id ? null : $this->unit->region_id]))
            ->assertSessionHasNoErrors();

        return User::where('email', $email)->sole();
    }

    private function fields(string $email, string $role, ?string $scope): array
    {
        return [
            'name' => 'Conta de Ensaio '.Str::before($email, '@'), 'email' => $email,
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
            'role' => $role, 'scope_key' => $scope,
        ];
    }

    private function enter(AccessAssignment $assignment): void
    {
        $user = $assignment->user;
        if (! $user->mfa_confirmed_at) {
            $user->forceFill(['mfa_confirmed_at' => now()])->save();
        }
        $this->actingAs($user)->withSession([
            AccountSession::KEY => ['user_id' => $user->id, 'version' => $user->auth_version, 'mfa' => true, 'password_at' => now()->timestamp],
            AccessControl::SESSION_KEY => (new AccessContext($user->id, 'assignment', $assignment->id))->toArray(),
        ]);
    }
}
