<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\AssignmentManager;
use App\Actions\Structure\CreateStructureRecord;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\GuardianLink;
use App\Models\Level;
use App\Models\Person;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\AccessDemoSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Mechanisms\HandleComponents\CorruptComponentPayloadException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\PostgresTestCase;

class ScopedAccessTest extends PostgresTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-07T12:00:00-03:00'));
        config(['structure.demo_enabled' => true]);
        $this->seed(AccessDemoSeeder::class);
    }

    private function account(string $code): User
    {
        return User::where('demo_code', $code)->firstOrFail();
    }

    private function context(string $code, ?string $child = null): AccessContext
    {
        $user = $this->account($code);
        $id = $child ? GuardianLink::where('guardian_person_id', $user->person_id)->where('dependent_person_id', $this->person($child)->id)->value('id')
            : AccessAssignment::where('user_id', $user->id)->value('id');

        return new AccessContext($user->id, $child ? 'family' : 'assignment', $id);
    }

    private function enter(string $code, ?string $child = null): AccessContext
    {
        $context = $this->context($code, $child);
        $this->actingAs($this->account($code))->withSession([AccessControl::SESSION_KEY => $context->toArray()]);

        return $context;
    }

    private function person(string $code): Person
    {
        return Person::where('reference', 'DEMO-T07-'.$code)->firstOrFail();
    }

    private function assignedClassroom(): Classroom
    {
        return AccessAssignment::findOrFail($this->context('ana')->id)->classroom;
    }

    private function rosterSnapshot(): string
    {
        $html = $this->get('/estrutura/turmas/'.$this->assignedClassroom()->id.'/alunos')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/wire:snapshot="([^"]+)"/', $html, $matches));

        return html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
    }

    private function updateRoster(string $snapshot, array $updates = [], array $calls = []): TestResponse
    {
        // Each browser update is a new request; clear Livewire's per-request state in this shared test container.
        app('livewire')->flushState();

        $response = $this->withHeader('X-Livewire', 'true')->postJson(app('livewire')->getUpdateUri(), [
            '_token' => session()->token(),
            'components' => [['snapshot' => $snapshot, 'updates' => $updates, 'calls' => $calls]],
        ]);
        $this->flushHeaders();

        return $response;
    }

    public function test_anonymous_visitor_cannot_open_structure_or_nominal_pages(): void
    {
        $this->get('/estrutura/turmas')->assertRedirect(route('access.demo'));
        $this->get('/pessoas/'.$this->person('lia')->id)->assertRedirect(route('access.demo'));
        $this->post('/acessos/demonstracao', ['account' => 'not-a-demo-account'])->assertSessionHasErrors('account');
    }

    public function test_disabling_examples_closes_demo_sign_in_and_revokes_an_open_demo_context(): void
    {
        $this->enter('dora');
        config(['structure.examples_enabled' => false, 'accounts.demo_enabled' => true]);
        $this->getJson('/estrutura/nucleos')->assertForbidden();
        $this->get('/acessos/demonstracao')->assertRedirect(route('pwa.start'));
        $this->post('/acessos/demonstracao', ['account' => 'dora'])->assertNotFound();
        $this->get('/conta/entrar')->assertOk()->assertDontSee('Perfis de demonstração')->assertDontSee('Caixa de demonstração');
    }

    public function test_teacher_sees_only_assigned_classroom_in_lists_filters_counts_and_urls(): void
    {
        $this->enter('ana');
        $own = $this->assignedClassroom();
        $response = $this->get('/estrutura/turmas')->assertOk()->assertSee('Sementes')->assertDontSee('Núcleo Farol')->assertDontSee('Nova turma');
        $this->assertSame(1, substr_count($response->getContent(), 'data-classroom='));
        $this->get('/estrutura/turmas?region='.Region::where('code', 'DEMO-HORIZONTE')->value('id'))->assertNotFound();
        foreach (Classroom::where('id', '<>', $own->id)->get() as $other) {
            $this->get('/estrutura/turmas/'.$other->id.'/alunos')->assertNotFound()->assertDontSee('Nina Exemplo');
        }
        $this->get('/estrutura/turmas/'.$own->id.'/alunos')->assertOk()->assertSee('Lia Exemplo')->assertDontSee('Lucas Exemplo')->assertDontSee('Nina Exemplo');
    }

    public function test_policies_deny_neighbor_classroom_and_unknown_permissions(): void
    {
        $context = $this->context('ana');
        $user = $this->account('ana');
        $own = $this->assignedClassroom();
        $this->assertTrue(Gate::forUser($user)->allows('view', [$own, $context]));
        $other = Classroom::where('id', '<>', $own->id)->firstOrFail();
        $this->assertFalse(Gate::forUser($user)->allows('view', [$other, $context]));
        $this->assertFalse(app(AccessControl::class)->permits($user, $context, 'care.instructions.view'));
        $this->assertFalse(app(AccessControl::class)->permits($user, $context, 'media_consents.decide'));
        $this->assertFalse(app(AccessControl::class)->permits($user, $context, 'invented.permission'));
    }

    public function test_professional_and_family_contexts_never_combine_permissions(): void
    {
        $this->enter('ana');
        $this->get('/pessoas/'.$this->person('lia')->id)->assertOk();
        $this->get('/pessoas/'.$this->person('lucas')->id)->assertNotFound();
        $family = $this->context('ana', 'lucas');
        $this->post('/acessos/contexto', ['kind' => 'family', 'reference_id' => $family->id])->assertRedirect(route('home.family'));
        $this->get('/familia/dependente')->assertOk()->assertSee('Lucas Exemplo')->assertDontSee('Lia Exemplo');
        $this->get('/pessoas/'.$this->person('lia')->id)->assertNotFound();
        $this->get('/estrutura/turmas')->assertForbidden();
        $this->post('/estrutura/classroom', ['region_id' => $this->assignedClassroom()->region_id])->assertForbidden();
        $this->assertFalse(app(AccessControl::class)->permits($this->account('ana'), $family, 'attendance.manage'));
    }

    public function test_header_shows_the_signed_in_account_and_updates_to_the_selected_context(): void
    {
        $header = 'aria-label="Contexto atual e conta"';
        $this->get(route('design-system'))->assertOk()->assertDontSee($header, false);

        $user = $this->account('ana');
        $name = '<strong>'.e($user->name).'</strong>';
        $this->actingAs($user)->get(route('access.contexts'))->assertOk()
            ->assertSeeInOrder([$header, '<span>Nenhum contexto selecionado</span> - '.$name], false);

        $teaching = $this->context('ana');
        $this->post(route('access.activate'), ['kind' => $teaching->kind, 'reference_id' => $teaching->id])
            ->assertRedirect(route('home.work'));
        $teachingLabel = '<span>'.e(app(AccessControl::class)->label($user, $teaching)).'</span>';
        $this->get(route('home.work'))->assertOk()->assertSeeInOrder([$header, $teachingLabel.' - '.$name], false);
        $this->get(route('access.contexts'))->assertOk()->assertSeeInOrder([$header, $teachingLabel.' - '.$name], false);

        $family = $this->context('ana', 'lucas');
        $this->post(route('access.activate'), ['kind' => $family->kind, 'reference_id' => $family->id])
            ->assertRedirect(route('home.family'));
        $familyLabel = '<span>Responsável por '.e($this->person('lucas')->name).'</span>';
        $this->get(route('home.family'))->assertOk()->assertSeeInOrder([$header, $familyLabel.' - '.$name], false)
            ->assertDontSee($teachingLabel, false);
    }

    public function test_guardian_selects_each_child_independently_without_access_to_classmates(): void
    {
        $this->enter('bruno', 'lia');
        $this->get('/familia/dependente')->assertSee('Lia Exemplo')->assertDontSee('Lucas Exemplo')->assertDontSee('Mateus Exemplo');
        $this->get('/pessoas/'.$this->person('lucas')->id)->assertNotFound();
        $this->get('/pessoas/'.$this->person('mateus')->id)->assertNotFound();
        $this->post('/acessos/contexto', ['kind' => 'family', 'reference_id' => $this->context('bruno', 'lucas')->id])->assertRedirect();
        $this->get('/familia/dependente')->assertSee('Lucas Exemplo')->assertDontSee('Lia Exemplo');
    }

    public function test_forged_context_owned_by_another_account_is_denied(): void
    {
        $this->enter('ana');
        $this->post('/acessos/contexto', ['kind' => 'assignment', 'reference_id' => $this->context('fabio')->id])->assertForbidden();
        $this->post('/acessos/contexto', ['kind' => 'family', 'reference_id' => $this->context('bruno', 'lia')->id])->assertForbidden();
    }

    public function test_global_administration_does_not_grant_nominal_access(): void
    {
        $this->enter('fabio');
        $this->get('/estrutura')->assertOk();
        $this->get('/estrutura/turmas/'.$this->assignedClassroom()->id.'/alunos')->assertForbidden();
        $this->get('/pessoas/'.$this->person('lia')->id)->assertForbidden();
    }

    public function test_assistant_has_draft_capability_without_attendance_closing_or_sensitive_data(): void
    {
        $user = $this->account('gabi');
        $context = $this->context('gabi');
        $access = app(AccessControl::class);
        $this->assertTrue($access->permits($user, $context, 'attendance.draft'));
        $this->assertFalse($access->permits($user, $context, 'attendance.manage'));
        $this->assertFalse($access->permits($user, $context, 'care.instructions.view'));
    }

    public function test_livewire_search_and_person_action_recheck_scope(): void
    {
        $this->enter('ana');
        $snapshot = $this->rosterSnapshot();
        $response = $this->updateRoster($snapshot, ['search' => 'Nina'])->assertOk()->assertDontSee('Lia Exemplo')->assertSee('0 resultado(s)');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->updateRoster($snapshot, [], [['method' => 'openPerson', 'params' => [$this->person('nina')->id]]])->assertNotFound();
    }

    public function test_client_cannot_change_locked_classroom_id(): void
    {
        $this->enter('ana');
        $snapshot = $this->rosterSnapshot();
        $this->withoutExceptionHandling();
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $this->updateRoster($snapshot, ['classroomId' => Classroom::where('id', '<>', $this->assignedClassroom()->id)->value('id')]);
    }

    public function test_livewire_denies_old_component_after_context_switch(): void
    {
        $this->enter('ana');
        $snapshot = $this->rosterSnapshot();
        session()->put(AccessControl::SESSION_KEY, $this->context('ana', 'lucas')->toArray());
        $this->updateRoster($snapshot)->assertForbidden()->assertDontSee('Lia Exemplo');
    }

    public function test_revoked_assignment_denies_open_session_and_livewire_component(): void
    {
        $this->enter('ana');
        $snapshot = $this->rosterSnapshot();
        app(AssignmentManager::class)->revoke($this->account('dora'), $this->context('dora'), $this->context('ana')->id);
        $this->updateRoster($snapshot)->assertForbidden()->assertDontSee('Lia Exemplo');
        $this->get('/estrutura/turmas')->assertRedirect(route('access.contexts'));
    }

    public function test_livewire_snapshot_from_previous_account_cannot_be_reused(): void
    {
        $this->enter('ana');
        $snapshot = $this->rosterSnapshot();
        $this->enter('dora');
        $this->updateRoster($snapshot)->assertForbidden()->assertDontSee('Lia Exemplo');
    }

    public function test_livewire_rejects_tampered_signed_context(): void
    {
        $this->enter('ana');
        $snapshot = json_decode($this->rosterSnapshot(), true, flags: JSON_THROW_ON_ERROR);
        $snapshot['data']['contextKey'] = $this->context('dora')->key();
        $this->withoutExceptionHandling();
        $this->expectException(CorruptComponentPayloadException::class);
        $this->updateRoster(json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    public function test_substitution_ends_at_exclusive_instant_even_with_open_session(): void
    {
        $this->travelTo(Carbon::parse('2026-11-24T23:59:59-03:00'));
        $this->enter('caio');
        $snapshot = $this->rosterSnapshot();
        $this->travelTo(Carbon::parse('2026-11-25T00:00:00-03:00'));
        $this->updateRoster($snapshot)->assertForbidden();
    }

    public function test_disabled_account_and_revoked_guardian_link_do_not_use_cached_authority(): void
    {
        $context = $this->enter('ana', 'lucas');
        $this->get('/familia/dependente')->assertOk();
        GuardianLink::whereKey($context->id)->update(['can_view' => false]);
        $this->get('/familia/dependente')->assertRedirect(route('access.contexts'));
        $actor = $this->account('ana');
        User::whereKey($actor->id)->update(['is_active' => false]);
        $this->assertTrue($actor->is_active);
        $this->expectException(HttpException::class);
        app(AccessControl::class)->resolve($actor, $this->context('ana'));
    }

    public function test_stale_context_cannot_be_reused_by_an_action_after_revocation(): void
    {
        $actor = $this->account('dora');
        $context = $this->context('dora');
        $classroom = $this->assignedClassroom();
        app(AssignmentManager::class)->revoke($this->account('renata'), $this->context('renata'), $context->id);
        $count = Classroom::count();
        try {
            app(CreateStructureRecord::class)->handle($actor, $context, 'classroom', $classroom->region, ['code' => 'FORGED', 'name' => 'Indevida', 'module_offering_id' => $classroom->module_offering_id, 'level_id' => $classroom->level_id, 'capacity' => 20]);
            $this->fail('Ação aceita com atribuição revogada.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame($count, Classroom::count());
    }

    public function test_local_director_cannot_create_classroom_in_neighbor_unit(): void
    {
        $this->enter('dora');
        $other = Classroom::where('name', 'Caminhos')->firstOrFail();
        $this->post('/estrutura/classroom', ['region_id' => $other->region_id, 'name' => 'Turma indevida', 'code' => 'FORGED', 'module_offering_id' => $other->module_offering_id, 'level_id' => $other->level_id, 'capacity' => 20])->assertSessionHasErrors();
        $this->assertDatabaseMissing('classrooms', ['code' => 'FORGED']);
    }

    public function test_local_director_creates_offerings_only_in_the_assigned_unit(): void
    {
        $context = $this->enter('dora');
        $unit = AccessAssignment::findOrFail($context->id)->localUnit;
        $region = $unit->region;
        $neighbor = $region->localUnits()->where('code', 'PONTE')->sole();
        $edition = $region->editions()->sole();
        $module = $edition->modules()->sole();
        $rule = $edition->rules()->sole();
        $formFilters = ['type' => 'offering', 'region' => $region->id, 'back' => 'offerings'];
        $form = route('structure.create', $formFilters);
        $neighborForm = route('structure.create', $formFilters + ['unit' => $neighbor->id]);

        $this->get(route('structure.offerings', ['region' => $region->id]))->assertOk()->assertSee($form);
        $this->get($form)->assertOk()
            ->assertSee('<option value="'.$unit->id.'" selected>'.$unit->name.'</option>', false)
            ->assertSeeText($module->name)->assertDontSeeText($neighbor->name);
        $this->get($neighborForm)->assertNotFound();
        $this->get(route('structure.create', ['type' => 'module', 'region' => $region->id]))->assertForbidden();

        $store = route('structure.store', ['type' => 'offering']);
        $input = [
            'region_id' => $region->id, 'code' => 'OFERTA-DIRECAO-LOCAL', 'name' => 'Oferta fictícia da Direção local',
            'curriculum_edition_id' => $edition->id, 'curriculum_module_id' => $module->id, 'pedagogical_rule_id' => $rule->id,
            'starts_on' => '2027-03-01', 'ends_on' => '2027-05-31', 'capacity' => 40,
        ];
        $this->postJson($store, $input + ['local_unit_id' => $neighbor->id])->assertUnprocessable()->assertJsonValidationErrors('local_unit_id');

        $this->enter('eva');
        $this->postJson($store, $input + ['local_unit_id' => $unit->id])->assertForbidden();
        $this->assertDatabaseMissing('module_offerings', ['code' => $input['code']]);

        $this->enter('renata');
        $this->get($neighborForm)->assertOk();

        $this->enter('dora');
        $this->post($store, $input + ['local_unit_id' => $unit->id])
            ->assertRedirect(route('structure.offerings', ['region' => $region->id, 'unit' => $unit->id]));
        $this->assertDatabaseHas('module_offerings', [
            'code' => $input['code'], 'local_unit_id' => $unit->id, 'curriculum_module_id' => $module->id, 'status' => 'draft',
        ]);
    }

    public function test_local_context_sees_only_its_sublevels_and_curriculum_management_controls_edits(): void
    {
        $context = $this->enter('dora');
        $unit = AccessAssignment::findOrFail($context->id)->localUnit;
        $neighbor = $unit->region->localUnits()->where('code', 'PONTE')->sole();
        $parent = Level::forRegion($unit->region_id)->where('code', 'N4')->sole();
        $shared = [
            'region_id' => $unit->region_id, 'curriculum_edition_id' => $parent->curriculum_edition_id,
            'parent_level_id' => $parent->id, 'code' => '4.1', 'position' => 1, 'min_age' => 12, 'max_age' => 14,
        ];
        $local = Level::create(['local_unit_id' => $unit->id, 'name' => 'Faixa de ensaio do Jardim'] + $shared);
        $outside = Level::create(['local_unit_id' => $neighbor->id, 'name' => 'Faixa de ensaio da Ponte'] + $shared);

        $this->get(route('structure.curriculum', ['region' => $unit->region_id]))->assertOk()
            ->assertSeeText($local->name)->assertDontSeeText($outside->name)->assertDontSeeText('Novo subnível');
        $this->get(route('structure.create', ['type' => 'classroom', 'region' => $unit->region_id]))->assertOk()
            ->assertSeeText($local->name)->assertDontSeeText($outside->name);
        $this->get(route('structure.levels.edit', $local))->assertForbidden();
        $this->patchJson(route('structure.levels.update', $local), ['name' => 'Edição fora da permissão'])->assertForbidden();
        $this->get(route('structure.levels.edit', $outside))->assertNotFound();

        $this->enter('renata');
        $this->get(route('structure.levels.edit', $outside))->assertOk()->assertSeeText($outside->name);
    }

    public function test_nomination_is_pending_repeatable_and_cannot_be_self_approved_for_privilege(): void
    {
        $manager = app(AssignmentManager::class);
        $input = ['user_id' => $this->account('dora')->id, 'role' => 'regional_director', 'region_id' => Region::where('code', 'DEMO-AURORA')->value('id'), 'starts_at' => now()->toIso8601String(), 'ends_at' => null, 'is_substitute' => false, 'reason' => 'Solicitação fictícia para teste de revisão.', 'request_key' => (string) Str::uuid()];
        $request = $manager->request($this->account('fabio'), $this->context('fabio'), $input);
        $this->assertSame($request->id, $manager->request($this->account('fabio'), $this->context('fabio'), $input)->id);
        $this->assertSame('pending', $request->status);
        try {
            $manager->approve($this->account('fabio'), $this->context('fabio'), $request->id, 'TEST-DECISION');
            $this->fail('Solicitante aprovou o próprio pedido privilegiado.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $approved = $manager->approve($this->account('helena'), $this->context('helena'), $request->id, 'TEST-DECISION');
        $this->assertSame('active', $approved->status);
        $this->assertSame($this->account('helena')->id, $approved->approved_by);
    }

    public function test_unapproved_future_or_expired_assignment_never_opens_a_context(): void
    {
        $manager = app(AssignmentManager::class);
        $own = $this->assignedClassroom();
        $request = $manager->request($this->account('dora'), $this->context('dora'), ['user_id' => $this->account('ana')->id, 'role' => 'coordinator', 'region_id' => $own->region_id, 'local_unit_id' => $own->local_unit_id, 'classroom_id' => $own->id, 'starts_at' => now()->addDay()->toIso8601String(), 'is_substitute' => false, 'reason' => 'Teste de atribuição futura e pendente.', 'request_key' => (string) Str::uuid()]);
        $context = new AccessContext($this->account('ana')->id, 'assignment', $request->id);
        foreach (['pending', 'future'] as $state) {
            try {
                app(AccessControl::class)->resolve($this->account('ana'), $context);
                $this->fail('Contexto ainda não vigente foi aceito: '.$state);
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
            if ($state === 'pending') {
                $manager->approve($this->account('dora'), $this->context('dora'), $request->id, 'TEST-LOCAL');
            }
        }
    }

    public function test_last_global_administrator_cannot_be_revoked_without_successor(): void
    {
        $manager = app(AssignmentManager::class);
        $manager->revoke($this->account('fabio'), $this->context('fabio'), $this->context('helena')->id);
        $this->expectException(ValidationException::class);
        $manager->revoke($this->account('fabio'), $this->context('fabio'), $this->context('fabio')->id);
    }

    public function test_database_rejects_teacher_with_broader_scope(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23514');
        AccessAssignment::whereKey($this->context('ana')->id)->update(['scope' => 'unit', 'classroom_id' => null]);
    }

    public function test_database_rejects_assignment_to_classroom_in_another_unit(): void
    {
        $foreign = Classroom::where('name', 'Caminhos')->firstOrFail();
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23503');
        AccessAssignment::whereKey($this->context('ana')->id)->update(['classroom_id' => $foreign->id]);
    }

    public function test_database_rejects_self_approval_of_active_assignment(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23514');
        AccessAssignment::whereKey($this->context('ana')->id)->update(['approved_by' => $this->account('ana')->id]);
    }

    public function test_director_cannot_revoke_or_nominate_outside_delegated_scope(): void
    {
        $this->enter('dora');
        $this->get('/acessos/atribuicoes')->assertOk()->assertSee('Ana Exemplo')->assertDontSee('Renata Exemplo');
        $this->post('/acessos/atribuicoes/'.$this->context('renata')->id.'/revogar')->assertNotFound();
        $this->enter('ana');
        $this->post('/acessos/atribuicoes/'.$this->context('dora')->id.'/revogar')->assertForbidden();
        $foreign = Classroom::where('name', 'Caminhos')->firstOrFail();
        $this->expectException(ModelNotFoundException::class);
        app(AssignmentManager::class)->request($this->account('dora'), $this->context('dora'), [
            'user_id' => $this->account('ana')->id, 'role' => 'teacher', 'region_id' => $foreign->region_id,
            'local_unit_id' => $foreign->local_unit_id, 'classroom_id' => $foreign->id,
            'starts_at' => now()->toIso8601String(), 'is_substitute' => false,
            'reason' => 'Tentativa fictícia fora do próprio núcleo.', 'request_key' => (string) Str::uuid(),
        ]);
    }

    public function test_seeding_again_does_not_restore_revoked_or_disabled_access(): void
    {
        app(AssignmentManager::class)->revoke($this->account('dora'), $this->context('dora'), $this->context('ana')->id);
        User::whereKey($this->account('ana')->id)->update(['is_active' => false]);
        $before = AccessAssignment::count();
        $this->seed(AccessDemoSeeder::class);
        $this->assertSame($before, AccessAssignment::count());
        $this->assertFalse($this->account('ana')->is_active);
        $this->assertSame('revoked', AccessAssignment::findOrFail($this->context('ana')->id)->status);
    }

    public function test_logout_clears_identity_context_and_private_cache_headers(): void
    {
        $this->enter('ana');
        $this->get('/estrutura/turmas')->assertHeader('Cache-Control', 'no-store, private');
        $this->post('/acessos/sair')->assertRedirect(route('access.demo'))->assertSessionMissing(AccessControl::SESSION_KEY);
        $this->assertGuest();
        $this->get('/estrutura/turmas')->assertRedirect(route('access.demo'));
    }

    public function test_production_cannot_render_or_execute_the_demo_component(): void
    {
        $this->enter('ana');
        $snapshot = $this->rosterSnapshot();
        $this->app['env'] = 'production';
        $this->updateRoster($snapshot)->assertNotFound();
    }
}
