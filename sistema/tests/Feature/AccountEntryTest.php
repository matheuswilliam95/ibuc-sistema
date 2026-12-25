<?php

namespace Tests\Feature;

use App\Access\AccessControl;
use App\Accounts\AccountLinks;
use App\Accounts\AccountSession;
use App\Accounts\LinkPurpose;
use App\Accounts\LocalAccountMailbox;
use App\Models\AccessAssignment;
use App\Models\AccountLink;
use App\Models\Classroom;
use App\Models\LocalUnit;
use App\Models\User;
use Database\Seeders\AccountEntryDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\PostgresTestCase;

class AccountEntryTest extends PostgresTestCase
{
    private const FAMILY = AccountEntryDemoSeeder::FAMILY_EMAIL;

    private const OPERATOR = AccountEntryDemoSeeder::OPERATOR_EMAIL;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-07T12:00:00-03:00')->utc());
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(AccountEntryDemoSeeder::class);
    }

    private function link(LinkPurpose $purpose, string $email = self::FAMILY): AccountLink
    {
        return AccountLink::available()->where('purpose', $purpose)->where('recipient', $email)->latest('id')->firstOrFail();
    }

    private function token(LinkPurpose $purpose, string $email = self::FAMILY): string
    {
        return app(LocalAccountMailbox::class)->token($this->link($purpose, $email));
    }

    private function accept(string $password, array $extra = []): void
    {
        $this->post(route('accounts.accept'), $extra + [
            'name' => 'Responsável Fictício', 'unit_code' => 'JARDIM',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertRedirect(route('accounts.login'));
    }

    private function passwordForOperator(): string
    {
        $password = Str::random(28);
        User::where('email', self::OPERATOR)->firstOrFail()->forceFill(['password' => $password])->save();

        return $password;
    }

    private function login(string $email, string $password, string $next): void
    {
        $this->post(route('accounts.authenticate'), ['email' => $email, 'password' => $password])
            ->assertRedirect(route($next));
    }

    private function grantGlobalRoleToOperator(): AccessAssignment
    {
        $local = AccessAssignment::whereRelation('user', 'email', self::OPERATOR)->where('role', 'secretary')->sole();

        return AccessAssignment::create([
            'user_id' => $local->user_id, 'role' => 'global_admin', 'scope' => 'global', 'status' => 'active',
            'starts_at' => now(), 'approved_at' => now(), 'requested_by' => $local->requested_by,
            'approved_by' => $local->approved_by, 'reason' => 'Administração global fictícia para ensaio.',
            'decision_reference' => 'DEMO-T08-GLOBAL',
        ]);
    }

    private function otp(string $secret): string
    {
        $totp = new Google2FA;

        return $totp->oathTotp($secret, intdiv(now()->timestamp, $totp->getKeyRegeneration()));
    }

    private function enroll(): array
    {
        $this->post(route('accounts.mfa.start'))->assertRedirect(route('accounts.mfa.setup'));
        $secret = Crypt::decryptString(session('ibuc.mfa_enrollment'));
        $this->post(route('accounts.mfa.enable'), ['mfa_code' => $this->otp($secret)])
            ->assertRedirect(route('accounts.mfa.codes'));
        $codes = json_decode(Crypt::decryptString(session('ibuc.mfa_new_codes')), true, flags: JSON_THROW_ON_ERROR);

        return [$secret, $codes];
    }

    private function activateOperator(): void
    {
        $assignment = AccessAssignment::whereRelation('user', 'email', self::OPERATOR)->where('role', 'secretary')->sole();
        $this->post(route('access.activate'), ['kind' => 'assignment', 'reference_id' => $assignment->id])
            ->assertRedirect(route('home.work'));
    }

    public function test_invitation_and_email_confirmation_leave_only_the_owners_pending_request(): void
    {
        $invite = $this->link(LinkPurpose::Invitation);
        $this->get(route('accounts.mailbox', ['email' => self::FAMILY]))->assertOk()->assertSee('Código do núcleo')->assertSee('JARDIM');
        $this->post(route('accounts.mailbox.open'), ['email' => self::FAMILY, 'message' => $invite->id])
            ->assertRedirect(route('accounts.invitation'));
        $form = $this->get(route('accounts.invitation'))->assertOk()->assertSee('Código carregado')
            ->assertDontSee($this->token(LinkPurpose::Invitation))->assertSee('Use pelo menos 8 caracteres.');
        $this->assertSame(2, substr_count($form->getContent(), 'minlength="8"'));
        $shortPassword = Str::random(7);
        $this->post(route('accounts.accept'), [
            'name' => 'Responsável Fictício', 'unit_code' => 'JARDIM',
            'password' => $shortPassword, 'password_confirmation' => $shortPassword,
        ])->assertSessionHasErrors('password');
        $this->assertNull($invite->fresh()->consumed_at);
        $password = Str::random(8);
        $this->accept($password, ['role' => 'global_admin', 'is_active' => true, 'local_unit_id' => LocalUnit::where('code', 'FAROL')->value('id')]);
        $this->assertGuest();
        $user = User::where('email', self::FAMILY)->firstOrFail();
        $this->assertNull($user->person_id);
        $this->assertNull($user->email_verified_at);
        $this->assertDatabaseMissing('access_assignments', ['user_id' => $user->id]);
        $this->assertDatabaseHas('registration_requests', ['user_id' => $user->id, 'invitation_id' => $invite->id]);
        $this->assertNotNull($invite->fresh()->consumed_at);
        $this->login(strtoupper(self::FAMILY), $password, 'accounts.verification.notice');
        $this->get(route('accounts.request'))->assertRedirect(route('accounts.verification.notice'));
        $this->get(route('structure.classrooms'))->assertRedirect(route('accounts.verification.notice'));
        $verification = $this->link(LinkPurpose::Verification);
        $this->post(route('accounts.mailbox.open'), ['email' => self::FAMILY, 'message' => $verification->id])
            ->assertRedirect(route('accounts.verification'));
        $this->get(route('accounts.verification'))->assertOk()->assertSee('Confirmar e-mail');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->post(route('accounts.verify'))->assertRedirect(route('accounts.home'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->get(route('accounts.request', ['user_id' => 999, 'unit' => 'FAROL']))
            ->assertOk()->assertSee('Aguardando conferência')->assertSee('Núcleo Jardim')->assertDontSee('Núcleo Farol')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get(route('access.contexts'))->assertRedirect(route('accounts.request'));
        $this->post(route('access.activate'), ['kind' => 'assignment', 'reference_id' => AccessAssignment::value('id')])
            ->assertRedirect(route('accounts.request'));
        $this->get(route('accounts.invitations'))->assertRedirect(route('accounts.request'));
    }

    public function test_invitation_checks_the_destination_then_rejects_repeated_use(): void
    {
        $invite = $this->link(LinkPurpose::Invitation);
        $token = $this->token(LinkPurpose::Invitation);
        $this->assertTrue(hash_equals(hash('sha256', $token), $invite->digest));
        $this->assertFalse(str_contains(DB::table('account_demo_mail')->where('link_id', $invite->id)->value('ciphertext'), $token));
        $password = Str::random(24);
        $input = ['link_token' => $token, 'unit_code' => 'FAROL', 'name' => 'Teste Fictício', 'password' => $password, 'password_confirmation' => $password];
        $this->post(route('accounts.accept'), $input)->assertSessionHasErrors('unit_code');
        $this->assertNull($invite->fresh()->consumed_at);
        $this->assertDatabaseMissing('users', ['email' => self::FAMILY]);
        $input['unit_code'] = 'jardim';
        $this->post(route('accounts.accept'), $input)->assertRedirect(route('accounts.login'));
        $this->post(route('accounts.accept'), $input)->assertSessionHasErrors(['link_token' => AccountLinks::UNAVAILABLE]);
        $this->assertDatabaseCount('registration_requests', 1);
        $this->assertDatabaseMissing('account_demo_mail', ['link_id' => $invite->id]);
        $this->assertFalse(session()->has('_old_input.link_token'));
        $this->assertFalse(session()->has('_old_input.password'));
    }

    public function test_invitation_cannot_be_used_at_its_expiry_or_for_a_different_purpose(): void
    {
        $invite = $this->link(LinkPurpose::Invitation);
        $token = $this->token(LinkPurpose::Invitation);
        $this->post(route('accounts.verify'), ['link_token' => $token])->assertSessionHasErrors('link_token');
        $this->travelTo($invite->expires_at);
        $password = Str::random(24);
        $this->post(route('accounts.accept'), [
            'link_token' => $token, 'unit_code' => 'JARDIM', 'name' => 'Teste Fictício',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertSessionHasErrors(['link_token' => AccountLinks::UNAVAILABLE]);
        $this->assertDatabaseMissing('users', ['email' => self::FAMILY]);
    }

    public function test_an_invite_for_an_existing_email_has_the_same_result_without_modifying_the_account(): void
    {
        $existing = User::factory()->create(['email' => self::FAMILY, 'is_active' => true]);
        $passwordHash = $existing->password;
        $this->accept(Str::random(24), ['link_token' => $this->token(LinkPurpose::Invitation)]);
        $this->assertTrue(hash_equals($passwordHash, $existing->fresh()->password));
        $this->assertDatabaseMissing('registration_requests', ['user_id' => $existing->id]);
        $this->assertDatabaseMissing('account_links', ['purpose' => 'verify', 'user_id' => $existing->id]);
        $this->assertGuest();
    }

    public function test_verification_reissue_replaces_its_token_and_claim_does_not_log_in(): void
    {
        $password = Str::random(24);
        $this->accept($password, ['link_token' => $this->token(LinkPurpose::Invitation)]);
        $old = $this->token(LinkPurpose::Verification);
        $this->login(self::FAMILY, $password, 'accounts.verification.notice');
        $this->travel(61)->seconds();
        $this->post(route('accounts.verification.resend'))->assertRedirect(route('accounts.verification.notice'));
        $current = $this->token(LinkPurpose::Verification);
        $this->assertFalse(hash_equals($old, $current));
        $this->post(route('accounts.verify'), ['link_token' => $old])->assertSessionHasErrors('link_token');
        $this->post(route('access.logout'))->assertRedirect(route('accounts.login'));
        $this->post(route('accounts.verify'), ['link_token' => $current])->assertRedirect(route('accounts.login'));
        $this->assertGuest();
        $this->post(route('accounts.verify'), ['link_token' => $current])->assertSessionHasErrors('link_token');
    }

    public function test_password_recovery_response_is_the_same_for_unknown_and_existing_addresses(): void
    {
        $this->post(route('accounts.send-reset'), ['email' => self::OPERATOR])->assertRedirect(route('accounts.forgot'));
        $notice = session('status');
        $this->post(route('accounts.send-reset'), ['email' => 'desconhecido@example.invalid'])->assertRedirect(route('accounts.forgot'))
            ->assertSessionHas('status', $notice);
        $this->assertDatabaseCount('account_links', 2);
        $this->assertDatabaseMissing('account_links', ['recipient' => 'desconhecido@example.invalid']);
        $this->assertGuest();
    }

    public function test_a_global_administrator_needs_mfa_even_when_using_a_local_context(): void
    {
        $global = $this->grantGlobalRoleToOperator();
        $password = $this->passwordForOperator();
        $this->login(self::OPERATOR, $password, 'accounts.mfa.setup');
        $assignment = AccessAssignment::where('user_id', auth()->id())->where('role', 'secretary')->sole();
        $this->get(route('access.contexts'))->assertRedirect(route('accounts.mfa.setup'));
        $this->post(route('access.activate'), ['kind' => 'assignment', 'reference_id' => $global->id])
            ->assertRedirect(route('accounts.mfa.setup'));
        $this->post(route('access.activate'), ['kind' => 'assignment', 'reference_id' => $assignment->id])
            ->assertRedirect(route('accounts.mfa.setup'));
        $this->withSession([AccessControl::SESSION_KEY => ['user_id' => auth()->id(), 'kind' => 'assignment', 'id' => $assignment->id]]);
        $this->getJson(route('structure.classrooms'))->assertForbidden();
        $this->post(route('accounts.invitations.store'), ['local_unit_id' => $assignment->local_unit_id, 'email' => 'teste@example.invalid'])
            ->assertRedirect(route('accounts.mfa.setup'));
        $this->assertDatabaseMissing('account_links', ['recipient' => 'teste@example.invalid']);
        $this->get(route('accounts.mfa.setup'))->assertOk()->assertSee('Começar configuração');
        $this->post(route('accounts.mfa.start'))->assertRedirect(route('accounts.mfa.setup'));
        $this->get(route('accounts.mfa.setup'))->assertOk()->assertSee('QR code para adicionar');
        $this->post(route('accounts.mfa.enable'), ['mfa_code' => 'abc'])->assertSessionHasErrors('mfa_code');
        $this->assertNull(User::findOrFail(auth()->id())->mfa_confirmed_at);
        $this->assertFalse(session()->has('_old_input.mfa_code'));
    }

    public function test_staff_with_previously_enrolled_mfa_can_enter_with_their_password(): void
    {
        $password = $this->passwordForOperator();
        $operator = User::where('email', self::OPERATOR)->sole();
        $operator->forceFill(['mfa_secret' => (new Google2FA)->generateSecretKey(), 'mfa_confirmed_at' => now()])->save();

        $this->login(self::OPERATOR, $password, 'access.contexts');
        $this->get(route('accounts.mfa.setup'))->assertRedirect(route('access.contexts'));
        $this->get(route('accounts.mfa.challenge'))->assertRedirect(route('access.contexts'));
        $this->post(route('accounts.mfa.start'))->assertRedirect(route('access.contexts'));
        $this->post(route('accounts.mfa.verify'), ['mfa_code' => $this->otp($operator->mfa_secret)])
            ->assertRedirect(route('access.contexts'));
        $this->assertFalse(session(AccountSession::KEY.'.mfa'));
        $this->activateOperator();
        $this->get(route('accounts.invitations'))->assertOk();
        $this->assertNotNull($operator->fresh()->mfa_confirmed_at);
    }

    public function test_mfa_enrollment_displays_recovery_codes_once_and_totp_cannot_be_replayed(): void
    {
        $this->grantGlobalRoleToOperator();
        $password = $this->passwordForOperator();
        $this->login(self::OPERATOR, $password, 'accounts.mfa.setup');
        [$secret, $codes] = $this->enroll();
        $this->assertCount(8, $codes);
        $this->assertFalse(str_contains(DB::table('users')->where('email', self::OPERATOR)->value('mfa_secret'), $secret));
        $this->get(route('accounts.mfa.codes'))->assertOk()->assertSee('Guarde seus códigos');
        $this->get(route('accounts.mfa.codes'))->assertRedirect(route('accounts.home'));
        $this->post(route('access.logout'))->assertRedirect(route('accounts.login'));
        $this->login(self::OPERATOR, $password, 'accounts.mfa.challenge');
        $this->post(route('accounts.mfa.verify'), ['mfa_code' => $this->otp($secret)])->assertSessionHasErrors('mfa_code');
        $this->travel(30)->seconds();
        $this->post(route('accounts.mfa.verify'), ['mfa_code' => $this->otp($secret)])->assertRedirect(route('access.contexts'));
        $this->activateOperator();
        $this->get(route('structure.classrooms'))->assertOk();
    }

    public function test_mfa_challenge_can_cancel_the_pending_login(): void
    {
        $this->grantGlobalRoleToOperator();
        $password = $this->passwordForOperator();
        $this->login(self::OPERATOR, $password, 'accounts.mfa.setup');
        [$secret] = $this->enroll();
        $this->post(route('access.logout'))->assertRedirect(route('accounts.login'));
        $this->login(self::OPERATOR, $password, 'accounts.mfa.challenge');

        $cancelForm = [
            'class="account-actions account-secondary"',
            'method="POST" action="'.route('access.logout').'"',
            'name="_token"',
            'Cancelar login',
        ];
        $this->get(route('accounts.mfa.challenge'))->assertOk()->assertSeeInOrder($cancelForm, false);
        $this->get(route('accounts.mfa.recovery'))->assertOk()->assertSeeInOrder($cancelForm, false);

        $this->post(route('access.logout'))->assertRedirect(route('accounts.login'))
            ->assertSessionMissing(AccountSession::KEY);
        $this->assertGuest();
        $this->get(route('accounts.mfa.challenge'))->assertRedirect(route('accounts.login'));
        $this->travel(30)->seconds();
        $this->post(route('accounts.mfa.verify'), ['mfa_code' => $this->otp($secret)])
            ->assertRedirect(route('accounts.login'));
        $this->login(self::OPERATOR, $password, 'accounts.mfa.challenge');
    }

    public function test_recovery_code_works_once_across_sessions(): void
    {
        $this->grantGlobalRoleToOperator();
        $password = $this->passwordForOperator();
        $this->login(self::OPERATOR, $password, 'accounts.mfa.setup');
        [, $codes] = $this->enroll();
        $user = User::where('email', self::OPERATOR)->firstOrFail();
        $this->assertContains(hash('sha256', $codes[0]), $user->mfa_recovery_hashes);
        $this->post(route('access.logout'));
        $this->login(self::OPERATOR, $password, 'accounts.mfa.challenge');
        $this->post(route('accounts.mfa.use-recovery'), ['recovery_code' => $codes[0]])->assertRedirect(route('access.contexts'));
        $this->assertCount(7, $user->fresh()->mfa_recovery_hashes);
        $this->post(route('access.logout'));
        $this->login(self::OPERATOR, $password, 'accounts.mfa.challenge');
        $this->post(route('accounts.mfa.use-recovery'), ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');
        $this->assertFalse(session()->has('_old_input.recovery_code'));
    }

    public function test_reset_invalidates_previous_context_and_livewire_without_resetting_mfa(): void
    {
        $this->grantGlobalRoleToOperator();
        $this->login(self::OPERATOR, $this->passwordForOperator(), 'accounts.mfa.setup');
        $this->enroll();
        $this->activateOperator();
        $classroom = Classroom::where('local_unit_id', LocalUnit::where('code', 'JARDIM')->value('id'))->firstOrFail();
        $html = $this->get(route('access.roster', ['classroom' => $classroom->id]))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/wire:snapshot="([^"]+)"/', $html, $matches));
        $snapshot = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
        $this->post(route('accounts.send-reset'), ['email' => self::OPERATOR])->assertRedirect(route('accounts.forgot'));
        $reset = $this->token(LinkPurpose::PasswordReset, self::OPERATOR);
        $this->get(route('accounts.reset'))->assertOk()->assertSee('Use pelo menos 8 caracteres.');
        $password = Str::random(8);
        $data = ['link_token' => $reset, 'password' => $password, 'password_confirmation' => $password];
        $this->post(route('accounts.reset-password'), $data)->assertRedirect(route('accounts.login'));
        $this->post(route('accounts.reset-password'), $data)->assertSessionHasErrors('link_token');
        $this->get(route('structure.classrooms'))->assertRedirect(route('accounts.login'));
        app('livewire')->flushState();
        $this->postJson(app('livewire')->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => []]],
        ], ['X-Livewire' => 'true'])->assertForbidden();
        $this->login(self::OPERATOR, $password, 'accounts.mfa.challenge');
        $user = User::where('email', self::OPERATOR)->firstOrFail();
        $this->assertNotNull($user->mfa_confirmed_at);
        $this->assertSame($user->auth_version, session(AccountSession::KEY.'.version'));
        $this->assertFalse(session(AccountSession::KEY.'.mfa'));
    }

    public function test_invitation_operator_can_only_invite_in_her_unit_and_reissue_replaces_existing_invite(): void
    {
        $this->login(self::OPERATOR, $this->passwordForOperator(), 'access.contexts');
        $this->activateOperator();
        $oldInvite = $this->link(LinkPurpose::Invitation);
        $other = LocalUnit::where('code', 'PONTE')->firstOrFail();
        $this->get(route('accounts.invitations'))->assertOk()->assertSee('Novo convite')->assertDontSee('Destinatário e núcleo');
        $this->get(route('accounts.invitations.create'))->assertOk()->assertSee('Núcleo Jardim')->assertDontSee('Núcleo Ponte');
        $this->post(route('accounts.invitations.store'), ['email' => self::FAMILY, 'local_unit_id' => $other->id])->assertNotFound();
        $this->post(route('accounts.invitations.store'), ['email' => self::FAMILY, 'local_unit_id' => $oldInvite->local_unit_id])
            ->assertRedirect(route('accounts.invitations', ['region' => $oldInvite->localUnit->region_id]));
        $this->assertNotNull($oldInvite->fresh()->revoked_at);
        $this->assertNotSame($oldInvite->id, $this->link(LinkPurpose::Invitation)->id);
    }

    public function test_demo_profiles_cannot_act_as_a_password_and_mfa_session(): void
    {
        $this->post(route('access.enter-demo'), ['account' => 'dora'])->assertRedirect(route('access.contexts'));
        $this->get(route('accounts.invitations'))->assertRedirect(route('accounts.login'));
        $this->assertGuest();
    }

    public function test_account_routes_refuse_nonfictional_contact_remote_access_and_disabled_mode(): void
    {
        $this->post(route('accounts.send-reset'), ['email' => 'adulto@example.com'])->assertSessionHasErrors('email');
        $this->assertFalse(session()->has('_old_input.email'));
        $this->get(route('accounts.mailbox', ['email' => 'adulto@example.com']))
            ->assertOk()->assertSee('Use um endereço de demonstração')->assertDontSee('adulto@example.com');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.45'])
            ->get(route('accounts.login'))->assertNotFound();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        config(['accounts.demo_enabled' => false]);
        $this->get(route('accounts.login'))->assertNotFound();
        $this->get(route('accounts.mailbox'))->assertNotFound();
    }

    public function test_a_provisioned_staff_account_can_sign_in_with_an_external_address(): void
    {
        $email = 'operador@example.net';
        $password = $this->passwordForOperator();
        User::where('email', self::OPERATOR)->update(['email' => $email]);

        $this->login(strtoupper($email), $password, 'access.contexts');
        $this->get(route('access.contexts'))->assertOk()->assertSee('Secretaria');
        $this->post(route('accounts.send-reset'), ['email' => $email])->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('account_links', ['recipient' => $email]);
    }

    public function test_login_throttle_groups_email_case_variants(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $address = $attempt % 2 ? strtoupper(self::OPERATOR) : self::OPERATOR;
            $this->post(route('accounts.authenticate'), ['email' => $address, 'password' => Str::random(24)])
                ->assertSessionHasErrors(['email' => 'Confira o e-mail e a senha.']);
        }
        $this->post(route('accounts.authenticate'), ['email' => self::OPERATOR, 'password' => Str::random(24)])
            ->assertTooManyRequests();
    }
}
