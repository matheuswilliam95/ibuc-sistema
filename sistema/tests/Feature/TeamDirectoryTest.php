<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Accounts\AccountSession;
use App\Accounts\PilotAccounts;
use App\Audit\AuditAction;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\LocalUnit;
use App\Models\UnitResponsibility;
use App\Models\User;
use App\Organization\ResponsibilityArea;
use App\Treasury\TreasuryAccess;
use Database\Seeders\StructureDemoSeeder;
use Illuminate\Support\Str;
use Tests\PostgresTestCase;

final class TeamDirectoryTest extends PostgresTestCase
{
    private LocalUnit $unit;

    private AccessAssignment $director;

    protected function setUp(): void
    {
        parent::setUp();
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true, 'accounts.direct_pilot_enabled' => true]);
        $this->seed(StructureDemoSeeder::class);
        $this->unit = LocalUnit::where('code', 'JARDIM')->sole();
        $this->director = $this->assignment($this->person('Diretora de ensaio'), 'local_director', $this->unit);
        $this->enter($this->director);
    }

    public function test_directory_groups_multiple_functions_and_pilot_accounts_without_exposing_another_unit_or_families(): void
    {
        $person = $this->person('Colaborador de duas funções');
        $this->assignment($person, 'local_director', $this->unit);
        $this->assignment($person, 'secretary', $this->unit);
        $neighbor = $this->person('Colaboradora do núcleo vizinho');
        $nextUnit = LocalUnit::where('code', 'PONTE')->sole();
        $this->assignment($neighbor, 'secretary', $nextUnit);
        $pilot = $this->pilotAccount('Conta de equipe sem função', 'unit_team');
        $family = $this->pilotAccount('Conta somente familiar', 'family');

        $this->get(route('team.index'))->assertOk()->assertSee('Equipe e acessos')
            ->assertSee('Colaborador de duas funções')->assertSee('Conta de equipe sem função')
            ->assertDontSee('Colaboradora do núcleo vizinho')->assertDontSee('Conta somente familiar')
            ->assertSee(route('team.functions.create', ['account' => $person->id, 'region' => $this->unit->region_id, 'unit' => $this->unit->id]))
            ->assertViewHas('people', fn ($people) => $people->getCollection()->where('id', $person->id)->count() === 1)
            ->assertViewHas('functions', fn ($functions) => $functions->get($person->id)->pluck('name')->sort()->values()->all() === ['Direção local', 'Secretaria']);
        $this->get(route('team.show', $pilot))->assertOk()->assertSee('Conta provisória');
        $this->get(route('team.show', $family))->assertNotFound();
        $this->get(route('team.show', $neighbor))->assertNotFound();
        $this->get(route('team.index', ['unit' => $nextUnit->id]))->assertNotFound();
        $this->get(route('team.functions.create', ['account' => $neighbor->id, 'function' => 'area:7']))->assertNotFound();
    }

    public function test_adding_treasury_from_the_person_opens_the_board_flow_and_preserves_approval_and_history(): void
    {
        $person = $this->person('Tesoureiro fictício');
        $this->assignment($person, 'local_director', $this->unit);
        $params = ['account' => $person->id, 'region' => $this->unit->region_id, 'unit' => $this->unit->id, 'q' => 'Tesoureiro', 'page' => 2];
        $this->get(route('team.functions.create', $params))->assertOk()->assertSee('Tesouraria')
            ->assertDontSee('value="area:1"', false);
        $response = $this->get(route('team.functions.create', $params + ['function' => 'area:7']));
        $response->assertRedirectContains('/responsaveis/nova-designacao');
        $form = $this->get($response->headers->get('Location'))->assertOk()->assertViewHas('memberId', $person->id)
            ->assertViewHas('boardFilters', fn ($filters) => (int) $filters['area_filter'] === 7);
        $this->assertSame(route('team.show', $params), $form->viewData('teamBack'));

        $origin = ['from_team' => 1, 'team_q' => 'Tesoureiro', 'team_page' => 2];
        $create = $this->post(route('responsibilities.store', ['unit' => $this->unit->id, 'area_filter' => 7] + $origin), [
            'area' => ResponsibilityArea::Treasury->value, 'member_count' => 1, 'members' => [['user_id' => $person->id]],
            'starts_at' => now()->subHour()->setTimezone($this->unit->region->timezone)->format('Y-m-d\TH:i'),
            'request_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $record = UnitResponsibility::sole();
        $this->get($create->headers->get('Location'))->assertOk()->assertSee('Voltar à equipe')->assertSee('Aguardando aprovação');
        $this->get(route('team.show', $params))->assertOk()->assertSee('Aguardando aprovação')->assertSee('Tesouraria');
        $this->assertDatabaseMissing('access_assignments', ['user_id' => $person->id, 'role' => 'unit_team']);
        $chooser = route('team.functions.create', $params);
        $this->get($chooser)->assertOk()->assertSee('value="area:7" disabled', false)->assertSee('Tesouraria · Aguardando aprovação');
        $this->get(route('team.functions.create', $params + ['function' => 'area:7']))
            ->assertRedirect($chooser)->assertSessionHasErrors(['function' => 'Função indisponível no núcleo. Aguardando aprovação.']);

        $approval = $this->post(route('responsibilities.approve', ['unit' => $this->unit->id, 'designation' => $record->id] + $origin),
            ['reference' => 'Nomeação fictícia do ensaio.'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($approval->headers->get('Location'))->assertOk()->assertSee('Designação aprovada')->assertSee('Voltar à equipe');
        $this->get($chooser)->assertOk()->assertSee('value="area:7" disabled', false)->assertSee('Tesouraria · Vigente');
        $member = AccessAssignment::where('user_id', $person->id)->where('role', 'unit_team')->sole();
        $this->assertTrue(TreasuryAccess::allows($member, TreasuryAccess::EXPENSES));
        $this->assertDatabaseHas('audit_events', [
            'action' => AuditAction::ResponsibilityApproved->value, 'actor_id' => $this->director->user_id,
            'resource_id' => $record->id, 'local_unit_id' => $this->unit->id,
        ]);
        $this->post(route('responsibilities.end', ['unit' => $this->unit->id, 'designation' => $record->id]),
            ['end_reason' => 'Encerramento fictício do ensaio.'])->assertRedirect()->assertSessionHasNoErrors();
        $detail = $this->get(route('team.show', $params))->assertOk()->assertSee('Encerrada')->assertSee('Tesouraria')->assertSee('Direção local');
        $functions = $detail->viewData('functions')->get($person->id)->keyBy('name');
        $this->get($functions['Tesouraria']['link'])->assertOk()->assertViewHas('teamBack', route('team.show', $params));
        $this->get($functions['Direção local']['profile'])->assertOk()->assertViewHas('teamBack', route('team.show', $params));
        $this->assertFalse(AccessAssignment::inEffect()->whereKey($member->id)->exists());
        $this->get($chooser)->assertOk()->assertViewHas('areas', fn ($areas) => $areas['area:7']['reason'] === null);
    }

    public function test_pilot_function_keeps_the_existing_grant_rules_and_returns_to_the_person(): void
    {
        $person = $this->pilotAccount('Colaborador com credencial provisória', 'unit_team');
        $params = ['account' => $person->id, 'region' => $this->unit->region_id, 'unit' => $this->unit->id];
        $next = $this->get(route('team.functions.create', $params + ['function' => 'pilot:secretary']));
        $next->assertRedirectContains('/contextos/novo');
        $this->get($next->headers->get('Location'))->assertOk()->assertViewHas('presetRole', 'secretary')
            ->assertViewHas('presetScope', 'unit:'.$this->unit->id);
        $action = route('accounts.pilot.contexts.store', ['account' => $person->id, 'region' => $this->unit->region_id, 'from_team' => 1, 'team_unit' => $this->unit->id]);
        $neighbor = LocalUnit::where('code', 'PONTE')->sole();
        $this->postJson($action, ['role' => 'secretary', 'scope_key' => 'unit:'.$neighbor->id])
            ->assertUnprocessable()->assertJsonValidationErrors('scope_key');
        $this->post($action, ['role' => 'secretary', 'scope_key' => 'unit:'.$this->unit->id])
            ->assertRedirect(route('team.show', $params));
        $this->assertDatabaseHas('access_assignments', [
            'user_id' => $person->id, 'local_unit_id' => $this->unit->id, 'role' => 'secretary', 'pilot_grant' => true,
        ]);
        $this->get(route('team.functions.create', $params))->assertOk()
            ->assertSee('value="pilot:secretary" disabled', false)->assertSee('Secretaria · Piloto · Vigente')
            ->assertSee('value="area:2" disabled', false)->assertSee('Secretaria · Atribuição vigente');
        $this->get(route('team.functions.create', $params + ['function' => 'pilot:global_admin']))->assertForbidden();
        $this->get(route('team.functions.create', $params + ['function' => 'area:1']))->assertForbidden();
    }

    public function test_function_choices_distinguish_levels_classrooms_and_pending_invites_in_the_unit(): void
    {
        $person = $this->pilotAccount('Colaborador fictício de níveis e turmas', 'unit_team');
        [$firstClass, $otherClass] = Classroom::where('local_unit_id', $this->unit->id)->orderBy('id')->get()->all();
        $starts = now($this->unit->region->timezone)->subHour()->format('Y-m-d\TH:i');
        $store = route('responsibilities.store', ['unit' => $this->unit->id]);
        $this->post($store, [
            'area' => ResponsibilityArea::Teachers->value, 'level_id' => $firstClass->level_id,
            'member_count' => 1, 'members' => [['user_id' => $person->id]], 'starts_at' => $starts, 'request_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $designation = UnitResponsibility::sole();
        $this->post(route('responsibilities.approve', ['unit' => $this->unit->id, 'designation' => $designation->id]),
            ['reference' => 'Nomeação fictícia de nível.'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($store, [
            'area' => ResponsibilityArea::Media->value, 'member_count' => 1, 'members' => [['name' => $person->name, 'email' => $person->email]],
            'starts_at' => $starts, 'request_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        app(PilotAccounts::class)->addContext($this->director->user, new AccessContext($this->director->user_id, 'assignment', $this->director->id),
            $person->id, ['role' => 'teacher', 'scope_key' => 'classroom:'.$firstClass->id]);

        $params = ['account' => $person->id, 'region' => $this->unit->region_id, 'unit' => $this->unit->id];
        $this->get(route('team.functions.create', $params))->assertOk()
            ->assertSee('value="area:3" disabled', false)->assertSee('Marketing e Mídia · Aguardando aprovação')
            ->assertSee('value="area:12:'.$firstClass->level_id.'" disabled', false)
            ->assertSee('value="pilot:teacher:'.$firstClass->id.'" disabled', false)
            ->assertViewHas('areas', fn ($areas) => $areas['area:12:'.$otherClass->level_id]['reason'] === null)
            ->assertViewHas('roles', fn ($roles) => $roles['pilot:teacher:'.$otherClass->id]['reason'] === null);
        $teacher = $this->get(route('team.functions.create', $params + ['function' => 'area:12:'.$otherClass->level_id]))
            ->assertRedirectContains('/responsaveis/nova-designacao');
        $this->get($teacher->headers->get('Location'))->assertOk()
            ->assertSee('value="'.$otherClass->level_id.'" selected>'.$otherClass->level->name, false);
        $classroom = $this->get(route('team.functions.create', $params + ['function' => 'pilot:teacher:'.$otherClass->id]))
            ->assertRedirectContains('/contextos/novo');
        $this->get($classroom->headers->get('Location'))->assertOk()->assertViewHas('presetScope', 'classroom:'.$otherClass->id);
    }

    public function test_a_global_context_can_read_its_allowed_directory_without_gain_of_board_power(): void
    {
        $person = $this->pilotAccount('Conta de equipe da regional', 'unit_team');
        $authority = $this->assignment($this->person('Administradora global fictícia'), 'global_admin');
        $this->enter($authority);
        $params = ['account' => $person->id, 'region' => $this->unit->region_id, 'unit' => $this->unit->id];

        $this->get(route('team.show', $params))->assertOk()->assertSee('Conta de equipe da regional');
        $this->get(route('team.functions.create', $params))->assertOk()->assertDontSee('value="area:7"', false);
        $this->get(route('team.functions.create', $params + ['function' => 'area:7']))->assertForbidden();
        $this->assertDatabaseCount('unit_responsibilities', 0);
    }

    private function person(string $name): User
    {
        return User::factory()->create(['name' => $name, 'is_active' => true, 'mfa_confirmed_at' => now()]);
    }

    private function assignment(User $person, string $role, ?LocalUnit $unit = null): AccessAssignment
    {
        $authority = $this->person('Autoridade de ensaio');

        return AccessAssignment::create([
            'user_id' => $person->id, 'role' => $role, 'scope' => $unit ? 'unit' : 'global',
            'region_id' => $unit?->region_id, 'local_unit_id' => $unit?->id,
            'starts_at' => now()->subDay(), 'approved_at' => now()->subDay(), 'status' => 'active',
            'requested_by' => $authority->id, 'approved_by' => $authority->id, 'reason' => 'Atribuição fictícia do laboratório.',
            'decision_reference' => 'TESTE-EQUIPE',
        ]);
    }

    private function pilotAccount(string $name, string $role): User
    {
        $password = Str::random(25);

        return app(PilotAccounts::class)->create($this->director->user, new AccessContext($this->director->user_id, 'assignment', $this->director->id), [
            'name' => $name, 'email' => Str::lower(Str::random(12)).'@example.invalid', 'password' => $password,
            'password_confirmation' => $password, 'role' => $role, 'scope_key' => 'unit:'.$this->unit->id,
        ]);
    }

    private function enter(AccessAssignment $assignment): void
    {
        $person = $assignment->user;
        $this->actingAs($person)->withSession([
            AccountSession::KEY => ['user_id' => $person->id, 'version' => $person->auth_version, 'mfa' => true, 'password_at' => now()->timestamp],
            AccessControl::SESSION_KEY => (new AccessContext($person->id, 'assignment', $assignment->id))->toArray(),
        ]);
    }
}
