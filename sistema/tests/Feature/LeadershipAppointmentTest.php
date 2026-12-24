<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\LeadershipAppointments;
use App\Accounts\AccountLinks;
use App\Accounts\AccountSession;
use App\Accounts\LinkPurpose;
use App\Audit\AuditAction;
use App\Models\AccessAssignment;
use App\Models\LocalUnit;
use App\Models\Region;
use App\Models\UnitResponsibility;
use App\Models\User;
use App\Organization\ResponsibilityArea;
use Database\Seeders\StructureDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;
use Tests\PostgresTestCase;

final class LeadershipAppointmentTest extends PostgresTestCase
{
    private const PASSWORD = 'Senha fictícia liderança 123';

    private AccessAssignment $administrator;

    private Region $region;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-13 14:30:00', 'America/Sao_Paulo'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true, 'structure.examples_enabled' => false]);
        $this->seed(StructureDemoSeeder::class);
        $this->region = Region::where('code', 'DEMO-AURORA')->sole();
        $operator = User::factory()->create(['name' => 'Administração de Ensaio', 'email' => 'admin-ensaio@example.test',
            'is_active' => true, 'mfa_confirmed_at' => now()]);
        $custody = User::factory()->create(['name' => 'Referência de Custódia', 'email' => 'custodia-ensaio@example.test', 'is_active' => false]);
        $this->administrator = AccessAssignment::create([
            'user_id' => $operator->id, 'role' => 'global_admin', 'scope' => 'global',
            'requested_by' => $custody->id, 'approved_by' => $custody->id, 'starts_at' => now()->subDay(),
            'approved_at' => now()->subDay(), 'decision_reference' => 'DEMO-CUSTODIA', 'reason' => 'Administração inicial fictícia.',
            'status' => 'active',
        ]);
    }

    public function test_second_approver_independently_activates_regional_and_local_leadership(): void
    {
        $this->enter($this->administrator);
        $regionQuery = ['region' => $this->region->id];
        $list = route('access.assignments', $regionQuery);
        $regionalList = route('access.assignments.regional', $regionQuery);
        $regionalPage = route('structure.regions.show', $regionQuery);
        $this->get($list)->assertOk()->assertSee('Cadastrar segunda conta aprovadora')
            ->assertSee($regionalPage)->assertDontSee('Nomear Direção regional');
        $this->get(route('structure.regions', $regionQuery))->assertOk()->assertSee($regionalPage);
        $this->get($regionalPage)->assertOk()->assertSee($this->region->name)->assertSee($this->region->code)
            ->assertSee($this->region->timezone)->assertSee('Nomear Direção regional')
            ->assertSee(route('access.leadership.create', ['kind' => 'direcao-regional'] + $regionQuery))
            ->assertSee($regionalList)->assertSee(route('structure.units', $regionQuery))
            ->assertDontSee('Cadastrar segunda conta aprovadora');
        $second = $this->requestAppointment('segunda-conta', 'Aprovador Fictício', 'aprovador@example.test');

        $this->postJson(route('access.leadership.approve', ['assignment' => $second->id]), ['reference' => 'DEMO-PRIMEIRA'])
            ->assertNotFound();
        $this->assertFalse(AccessAssignment::inEffect()->whereKey($second->id)->exists());
        $this->acceptLeadership($second);
        try {
            $this->appointments()->authorizeInitialApprover($second->id, $second->user->email, 'DEMO-CUSTODIA-02');
            $this->fail('A segunda conta exige MFA antes da autorização.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('reference', $error->errors());
        }
        $this->enroll($second->user->email);
        $this->get(route('access.contexts'))->assertOk()->assertSee('Nomeação em conferência')->assertDontSee('Usar este contexto');
        $this->appointments()->authorizeInitialApprover($second->id, $second->user->email, 'DEMO-CUSTODIA-02');
        $this->assertDatabaseHas('audit_events', ['actor_id' => null, 'action' => AuditAction::InitialApproverAuthorized->value, 'resource_id' => $second->id]);
        $this->get(route('access.contexts'))->assertOk()->assertSee('Administração global · Estrutura global');

        $this->enter($this->administrator);
        $this->get($list)->assertOk()->assertDontSee('Cadastrar segunda conta aprovadora');
        $regional = $this->requestAppointment('direcao-regional', 'Direção Regional Fictícia', 'regional@example.test');
        $this->assertSame($this->region->id, $regional->region_id);
        $this->get($list)->assertOk()->assertSee($second->user->name)->assertDontSee($regional->user->name);
        $this->get($regionalList)->assertOk()->assertSee($regional->user->name)->assertSee('Conferir nomeação')
            ->assertSee($regionalPage)->assertDontSee($second->user->name);
        $this->acceptLeadership($regional);
        $this->post(route('accounts.authenticate'), ['email' => $regional->user->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('access.contexts'));
        $this->get(route('access.contexts'))->assertOk()->assertSee('Nomeação em conferência');
        $this->assertNull($regional->user->fresh()->mfa_confirmed_at);

        $approve = route('access.leadership.approve', ['assignment' => $regional->id, 'region' => $this->region->id]);
        $fields = ['reference' => 'DEMO-NOMEACAO-REGIONAL'];
        $this->enter($this->administrator);
        $this->postJson($approve, $fields)->assertForbidden();
        $this->enter($second->fresh(), false);
        $this->postJson($approve, $fields)->assertForbidden();
        $this->enter($second->fresh());
        $this->get(route('access.leadership.review', ['assignment' => $regional->id] + $regionQuery))
            ->assertOk()->assertSee('Aprovar Direção regional');
        $this->post($approve, $fields)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('access_assignments', ['id' => $regional->id, 'approved_by' => $second->user_id, 'status' => 'active']);

        $this->enter($regional->fresh(), false);
        $this->get(route('access.contexts'))->assertOk()->assertSee('Direção regional · '.$this->region->name);
        $this->get(route('access.leadership.create', ['kind' => 'segunda-conta', 'region' => $this->region->id]))->assertForbidden();
        $otherRegion = Region::where('code', 'DEMO-HORIZONTE')->sole();
        $this->get($regionalPage)->assertOk()->assertDontSee('Nomear Direção regional');
        $this->get(route('structure.regions'))->assertOk()->assertDontSee($otherRegion->name);
        $this->get(route('structure.regions.show', ['region' => $otherRegion->id]))->assertNotFound();
        $this->get(route('access.assignments.regional', ['region' => $otherRegion->id]))->assertNotFound();
        $this->completeLocalDirector($this->region->localUnits()->where('code', 'JARDIM')->sole(), $regional->fresh());
        $this->assertDatabaseCount('account_demo_mail', 0);
    }

    public function test_regional_nomination_and_revocation_require_the_opened_region(): void
    {
        $this->enter($this->administrator);
        $kind = ['kind' => 'direcao-regional'];
        $this->get(route('access.leadership.create', $kind))->assertRedirect(route('structure.regions'));
        $this->postJson(route('access.leadership.store', $kind))->assertNotFound();

        $appointment = $this->requestAppointment('direcao-regional', 'Direção de Teste', 'direcao@example.test');
        $otherRegion = Region::where('code', 'DEMO-HORIZONTE')->sole();
        $this->get(route('access.assignments.regional', ['region' => $otherRegion->id]))
            ->assertOk()->assertDontSee($appointment->user->name);

        $this->post(route('access.revoke.regional', ['region' => $otherRegion->id, 'assignment' => $appointment->id]))->assertNotFound();
        $this->assertSame('pending', $appointment->fresh()->status);

        $regional = ['region' => $this->region->id];
        $this->post(route('access.revoke.regional', $regional + ['assignment' => $appointment->id]))
            ->assertRedirect(route('access.assignments.regional', $regional));
        $this->assertSame('revoked', $appointment->fresh()->status);
    }

    public function test_renewed_code_is_bound_to_the_nominee_and_unusable_after_cancellation(): void
    {
        $this->enter($this->administrator);
        $second = $this->requestAppointment('segunda-conta', 'Pessoa Indicada Fictícia', 'pessoa@example.test');
        $original = $second->leadershipLink;
        $superseded = $this->links()->issueAssistedCode(LinkPurpose::LeadershipInvitation, $second->user->email, $original->id);
        $this->post(route('access.leadership.renew', ['assignment' => $second->id]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($original->fresh()->revoked_at);
        $link = $second->fresh()->leadershipLink;
        $code = $this->links()->issueAssistedCode(LinkPurpose::LeadershipInvitation, $second->user->email, $link->id);
        $this->post(route('access.logout'))->assertRedirect();
        $accept = route('accounts.accept-leadership');
        $fields = ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $this->postJson($accept, $fields + ['email' => $second->user->email, 'link_token' => $superseded])->assertUnprocessable();
        $this->postJson($accept, $fields + ['email' => 'outra@example.test', 'link_token' => $code])->assertUnprocessable();
        $this->assertFalse($second->user->fresh()->hasVerifiedEmail());

        $this->enter($this->administrator);
        $this->post(route('access.revoke', ['assignment' => $second->id]))->assertRedirect();
        $this->post(route('access.logout'))->assertRedirect();
        $this->postJson($accept, $fields + ['email' => $second->user->email, 'link_token' => $code])->assertUnprocessable();
        $this->assertFalse($second->user->fresh()->hasVerifiedEmail());
        $this->assertFalse(AccessAssignment::inEffect()->whereKey($second->id)->exists());
    }

    public function test_an_existing_account_accepts_its_invitation_after_sign_in_without_replacing_its_password(): void
    {
        $account = User::factory()->create(['name' => 'Conta Existente Fictícia', 'email' => 'existente@example.test',
            'password' => self::PASSWORD, 'is_active' => true]);
        $this->enter($this->administrator);
        $requestKey = (string) Str::uuid();
        $this->post(route('access.leadership.store', ['kind' => 'direcao-regional', 'region' => $this->region->id]), [
            'name' => $account->name, 'email' => $account->email, 'reason' => 'Nomeação fictícia de ensaio.',
            'request_key' => $requestKey, 'starts_at' => now()->setTimezone($this->region->timezone)->format('Y-m-d\TH:i'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $appointment = AccessAssignment::where('request_key', $requestKey)->sole();
        $this->assertSame($account->id, $appointment->user_id);
        $code = $this->links()->issueAssistedCode(LinkPurpose::LeadershipInvitation, $account->email, $appointment->leadership_link_id);
        $this->post(route('access.logout'))->assertRedirect();
        $fields = ['email' => $account->email, 'link_token' => $code];
        $this->postJson(route('accounts.accept-leadership'), $fields + [
            'password' => 'Outra senha fictícia', 'password_confirmation' => 'Outra senha fictícia',
        ])->assertUnprocessable();
        $this->post(route('accounts.authenticate'), ['email' => $account->email, 'password' => self::PASSWORD])->assertRedirect();
        $this->post(route('accounts.accept-leadership'), $fields)->assertRedirect(route('accounts.home'))
            ->assertSessionHas('status', 'Convite aceito. Acesse sua conta para acompanhar a aprovação da sua atribuição.')
            ->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check(self::PASSWORD, $account->fresh()->password));
        $this->assertNotNull($appointment->leadershipLink->fresh()->consumed_at);
        $this->get(route('accounts.home'))->assertRedirect(route('access.contexts'));
    }

    private function requestAppointment(string $kind, string $name, string $email): AccessAssignment
    {
        $fields = ['name' => $name, 'email' => $email, 'reason' => 'Nomeação fictícia de ensaio.',
            'request_key' => (string) Str::uuid(), 'starts_at' => now()->setTimezone($this->region->timezone)->format('Y-m-d\TH:i')];
        $form = ['kind' => $kind, 'region' => $this->region->id];
        $initial = $kind === 'segunda-conta';
        $this->get(route('access.leadership.create', $form))->assertOk()->assertSee('E-mail individual')
            ->assertSee(route($initial ? 'access.assignments' : 'structure.regions.show', ['region' => $this->region->id]));
        $response = $this->post(route('access.leadership.store', $form), $fields)->assertRedirect()->assertSessionHasNoErrors();
        $appointment = AccessAssignment::where('request_key', $fields['request_key'])->sole();
        $review = route('access.leadership.review', ['assignment' => $appointment->id, 'region' => $this->region->id]);
        $response->assertRedirect($review);
        $this->post(route('access.leadership.store', $form), $fields)->assertRedirect($review);
        $this->get($review)->assertOk()->assertSee('Protocolo de entrega')->assertSee($name)
            ->assertSee(route($initial ? 'access.assignments' : 'access.assignments.regional', ['region' => $this->region->id]))
            ->assertDontSee($appointment->leadershipLink->digest);
        $this->assertFalse($appointment->user->hasVerifiedEmail());

        return $appointment;
    }

    private function acceptLeadership(AccessAssignment $appointment): void
    {
        $code = $this->links()->issueAssistedCode(LinkPurpose::LeadershipInvitation, $appointment->user->email, $appointment->leadership_link_id);
        $this->post(route('access.logout'))->assertRedirect();
        $fields = ['email' => $appointment->user->email, 'link_token' => $code, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $this->post(route('accounts.accept-leadership'), $fields)->assertRedirect(route('accounts.login'))->assertSessionHasNoErrors();
        $this->postJson(route('accounts.accept-leadership'), $fields)->assertUnprocessable();
        $this->assertTrue($appointment->user->fresh()->hasVerifiedEmail());
    }

    private function completeLocalDirector(LocalUnit $unit, AccessAssignment $regional): void
    {
        $email = 'diretor-local@example.test';
        $requestKey = (string) Str::uuid();
        $this->post(route('responsibilities.store', ['unit' => $unit->id]), [
            'area' => ResponsibilityArea::Directorate->value, 'member_count' => 1, 'starts_at' => now()->setTimezone($unit->region->timezone)->format('Y-m-d\TH:i'),
            'members' => [['name' => 'Direção Local Fictícia', 'email' => $email]], 'request_key' => $requestKey,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $designation = UnitResponsibility::where('request_key', $requestKey)->sole();
        $invitation = $designation->members()->sole()->invitation;
        $code = $this->links()->issueAssistedCode(LinkPurpose::StaffInvitation, $email, $invitation->account_link_id);
        $this->post(route('access.logout'))->assertRedirect();
        $this->post(route('accounts.accept-staff'), ['unit_code' => $unit->code,
            'link_token' => $code, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])
            ->assertRedirect(route('accounts.login'))->assertSessionHasNoErrors();
        $verification = $this->links()->issueAssistedCode(LinkPurpose::Verification, $email, null);
        $this->post(route('accounts.verify'), ['link_token' => $verification])->assertRedirect(route('accounts.login'))->assertSessionHasNoErrors();
        $this->enter($regional, false);
        $this->post(route('responsibilities.approve', ['unit' => $unit->id, 'designation' => $designation->id]),
            ['reference' => 'DEMO-NOMEACAO-LOCAL', 'unit_operations' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('access.logout'))->assertRedirect();
        $this->post(route('accounts.authenticate'), ['email' => $email, 'password' => self::PASSWORD])
            ->assertRedirect(route('access.contexts'));
        $this->get(route('access.contexts'))->assertOk()->assertSee('Direção local · '.$this->region->name.' · '.$unit->name);
    }

    private function enter(AccessAssignment $assignment, bool $mfa = true): void
    {
        $user = $assignment->user;
        $this->actingAs($user)->withSession([
            AccountSession::KEY => ['user_id' => $user->id, 'version' => $user->auth_version, 'mfa' => $mfa, 'password_at' => now()->timestamp],
            AccessControl::SESSION_KEY => (new AccessContext($user->id, 'assignment', $assignment->id))->toArray(),
        ]);
    }

    private function enroll(string $email): void
    {
        $this->post(route('accounts.authenticate'), ['email' => $email, 'password' => self::PASSWORD])->assertRedirect(route('accounts.mfa.setup'));
        $this->post(route('accounts.mfa.start'))->assertRedirect(route('accounts.mfa.setup'));
        $totp = new Google2FA;
        $secret = Crypt::decryptString(session('ibuc.mfa_enrollment'));
        $code = $totp->oathTotp($secret, intdiv(now()->timestamp, $totp->getKeyRegeneration()));
        $this->post(route('accounts.mfa.enable'), ['mfa_code' => $code])->assertRedirect(route('accounts.mfa.codes'));
    }

    private function links(): AccountLinks
    {
        return app(AccountLinks::class);
    }

    private function appointments(): LeadershipAppointments
    {
        return app(LeadershipAppointments::class);
    }
}
