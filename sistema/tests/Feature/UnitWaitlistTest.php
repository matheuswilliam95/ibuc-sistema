<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Accounts\AccountSession;
use App\Audit\AuditAction;
use App\Models\AccessAssignment;
use App\Models\Enrollment;
use App\Models\LocalUnit;
use App\Models\Person;
use App\Models\UnitWaitlist;
use App\Models\UnitWaitlistEntry;
use App\Models\User;
use Database\Seeders\StructureDemoSeeder;
use Illuminate\Support\Carbon;
use Tests\PostgresTestCase;

final class UnitWaitlistTest extends PostgresTestCase
{
    private LocalUnit $unit;

    private LocalUnit $otherUnit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-13 18:00:00', 'America/Sao_Paulo'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true, 'structure.examples_enabled' => false]);
        $this->seed(StructureDemoSeeder::class);
        $this->unit = LocalUnit::where('code', 'JARDIM')->sole();
        $this->otherUnit = LocalUnit::where('code', 'FAROL')->sole();
    }

    public function test_a_guest_can_join_the_right_waitlist_once_without_creating_people_accounts_or_enrollments(): void
    {
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $counts = [User::count(), Person::count(), Enrollment::count()];
        $this->get($public)->assertOk()->assertSee($this->unit->name)->assertSee('Data de nascimento')
            ->assertSee('privacidade@example.test')->assertHeaderContains('Cache-Control', 'no-store')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('Entrar');
        $this->post($public, $this->fields() + ['unit_id' => $this->otherUnit->id, 'classroom_id' => 1])
            ->assertStatus(303)->assertRedirect($public);
        $entry = $list->entries()->sole();
        $this->assertSame('Criança de Ensaio', $entry->details['child_name']);
        $this->assertSame('+5531999990000', $entry->details['guardian_phone']);
        $this->assertSame(90, $entry->details['notice']['retention_days']);
        $this->assertTrue($entry->expires_at->equalTo(now()->addDays(90)));
        $this->assertStringNotContainsString('Criança de Ensaio', $entry->getRawOriginal('details'));
        $this->assertStringNotContainsString('999990000', $entry->getRawOriginal('details'));
        $this->get($public)->assertOk()->assertSee('Solicitação recebida')->assertDontSee('Criança de Ensaio');

        $this->post($public, array_replace($this->fields(), ['guardian_phone' => '+55 31 99999-0000']))->assertStatus(303);
        $this->assertSame(1, $list->entries()->count());
        $this->post($public, array_replace($this->fields(), ['child_name' => 'Irmã de Ensaio']))->assertStatus(303);
        $this->assertSame(2, $list->entries()->count());
        $this->assertSame($counts, [User::count(), Person::count(), Enrollment::count()]);
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::WaitlistSubmitted->value,
            'local_unit_id' => $this->unit->id, 'actor_id' => null, 'resource_id' => $entry->id]);
    }

    public function test_the_public_form_requires_consent_and_current_notice_without_flashing_personal_data(): void
    {
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $invalid = array_replace($this->fields(), ['consent' => null, 'birth_date' => '2027-02-01', 'guardian_phone' => '((000))']);
        $this->post($public, $invalid)->assertUnprocessable()->assertSee('Informe uma data de nascimento válida.')
            ->assertSee('Informe um telefone com DDD.')->assertSee('Confirme que é responsável legal')
            ->assertSessionMissing('_old_input')->assertHeaderContains('Cache-Control', 'no-store');
        $list->update(['notice_version' => 2]);
        $this->post($public, $this->fields())->assertUnprocessable()->assertSee('O aviso de privacidade mudou.');
        $this->assertSame(0, $list->entries()->count());
    }

    public function test_a_draft_can_be_prepared_and_previewed_before_the_administrator_opens_it(): void
    {
        $this->enter('global_admin');
        $scope = ['unit' => $this->unit->id, 'region' => $this->unit->region_id];
        $index = route('waitlist.index', $scope);
        $save = route('waitlist.settings.update', $scope);
        $this->get(route('structure.units.show', $scope))->assertOk()->assertSee($index);
        $this->get(route('waitlist.preview', $scope))->assertOk()->assertSee('Prévia interna')->assertSee('Instituição a confirmar');
        $this->patch($save, ['operation' => 'save', 'privacy_email' => 'privacidade@example.test', 'retention_days' => 90])
            ->assertRedirect($index)->assertSessionHasNoErrors();
        $list = UnitWaitlist::where('local_unit_id', $this->unit->id)->sole();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $this->get($index)->assertOk()->assertSee('Link reservado')->assertSee($public)->assertDontSee('Copiar link');
        $this->get($public)->assertNotFound();

        $settings = ['operation' => 'open', 'retention_days' => 90, 'privacy_email' => 'privacidade@example.test'];
        $this->patch($save, $settings)->assertSessionHasErrors(['controller_name', 'authorized']);
        $this->patch($save, $settings + ['controller_name' => 'Instituição de Ensaio', 'authorized' => '1'])
            ->assertRedirect($index)->assertSessionHasNoErrors();
        $this->get($public)->assertOk()->assertSee('Instituição de Ensaio');
        $this->get($index)->assertOk()->assertSee('Copiar link')->assertSee($public);
        $this->post(route('waitlist.pause', $scope))->assertRedirect($index);
        $this->post($public, $this->fields())->assertNotFound();
        $this->assertSame(0, $list->entries()->count());
        $this->assertSame($list->public_token, $list->fresh()->public_token);
    }

    public function test_only_the_units_secretary_can_read_or_remove_waitlist_entries(): void
    {
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $this->post($public, $this->fields())->assertStatus(303);
        $entry = $list->entries()->sole();
        $scope = ['unit' => $this->unit->id, 'region' => $this->unit->region_id];
        $index = route('waitlist.index', $scope);
        $remove = route('waitlist.entries.remove', ['entry' => $entry->id] + $scope);
        $this->getJson($index)->assertUnauthorized();

        $this->enter('global_admin');
        $this->get($index)->assertOk()->assertDontSee('Criança de Ensaio');
        $this->delete($remove)->assertForbidden();
        $this->enter('local_director', $this->unit);
        $this->get($index)->assertOk()->assertSee('Configurar divulgação')->assertDontSee('Criança de Ensaio');
        $this->enter('secretary', $this->otherUnit);
        $this->get($index)->assertNotFound();
        $this->enter('secretary', $this->unit);
        $this->get($index)->assertOk()->assertSee('Criança de Ensaio')->assertSee('Responsável de Ensaio')->assertDontSee('Copiar link');
        $this->get(route('waitlist.settings.edit', $scope))->assertForbidden();

        $this->delete($remove)->assertRedirect($index);
        $this->assertDatabaseMissing('unit_waitlist_entries', ['id' => $entry->id]);
        $this->post($public, $this->fields())->assertStatus(303);
        $this->travel(91)->days();
        $this->assertSame(0, $list->entries()->unexpired()->count());
        $this->artisan('model:prune', ['--model' => [UnitWaitlistEntry::class]])->assertSuccessful();
        $this->assertSame(0, $list->entries()->count());
    }

    public function test_homologation_only_opens_the_public_route_at_its_https_origin(): void
    {
        $list = $this->openList();
        $this->app->instance('env', 'homologation');
        config(['app.url' => 'https://ibuc.example', 'structure.homologation_origin' => 'https://ibuc.example', 'app.debug' => false]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $tail = '/lista-de-espera/'.$list->public_token;
        $this->get('https://ibuc.example'.$tail)->assertOk()->assertSee('Lista de espera');
        $this->get('http://ibuc.example'.$tail)->assertNotFound();
        $this->get('https://other.example'.$tail)->assertNotFound();
        $this->get('https://ibuc.example/estrutura/nucleos/'.$this->unit->id.'/lista-de-espera')->assertNotFound();
    }

    private function openList(): UnitWaitlist
    {
        return UnitWaitlist::create([
            'local_unit_id' => $this->unit->id, 'public_token' => bin2hex(random_bytes(16)), 'controller_name' => 'Instituição de Ensaio',
            'privacy_email' => 'privacidade@example.test', 'retention_days' => 90, 'is_open' => true,
        ]);
    }

    private function fields(): array
    {
        return [
            'guardian_name' => 'Responsável de Ensaio', 'guardian_relationship' => 'father', 'guardian_phone' => '(31) 99999-0000',
            'guardian_email' => 'familia@example.test', 'child_name' => 'Criança de Ensaio', 'birth_date' => '2018-04-10',
            'consent' => '1', 'notice_version' => '1',
        ];
    }

    private function enter(string $role, ?LocalUnit $unit = null): void
    {
        $user = User::factory()->create(['is_active' => true, 'mfa_confirmed_at' => now()])->fresh();
        $operator = User::factory()->create(['is_active' => true]);
        $assignment = AccessAssignment::create([
            'user_id' => $user->id, 'role' => $role, 'scope' => $unit ? 'unit' : 'global',
            'region_id' => $unit?->region_id, 'local_unit_id' => $unit?->id, 'requested_by' => $operator->id,
            'approved_by' => $operator->id, 'starts_at' => now()->subDay(), 'approved_at' => now()->subDay(),
            'decision_reference' => 'DEMO-ESPERA', 'reason' => 'Atribuição de ensaio.', 'status' => 'active',
        ]);
        $this->actingAs($user)->withSession([
            AccountSession::KEY => ['user_id' => $user->id, 'version' => $user->auth_version, 'mfa' => true, 'password_at' => now()->timestamp],
            AccessControl::SESSION_KEY => (new AccessContext($user->id, 'assignment', $assignment->id))->toArray(),
        ]);
    }
}
