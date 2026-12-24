<?php

namespace Tests\Feature;

use App\Actions\Structure\CreateStructureRecord;
use App\Models\Classroom;
use App\Models\CurriculumEdition;
use App\Models\Level;
use App\Models\ModuleOffering;
use App\Models\PedagogicalRule;
use App\Models\Region;
use App\Queries\ClassroomDirectory;
use Database\Seeders\StructureDemoSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\HasStructureAccess;
use Tests\PostgresTestCase;

class StructureTest extends PostgresTestCase
{
    use HasStructureAccess;

    private function scenario(): array
    {
        config(['structure.demo_enabled' => true]);
        $this->seed(StructureDemoSeeder::class);

        return [Region::where('code', 'DEMO-AURORA')->firstOrFail(), Region::where('code', 'DEMO-HORIZONTE')->firstOrFail()];
    }

    public function test_demo_seed_is_repeatable_and_creates_no_user_or_approved_rule(): void
    {
        $this->scenario();
        $this->seed(StructureDemoSeeder::class);
        foreach (['regions' => 2, 'local_units' => 3, 'curriculum_editions' => 2, 'levels' => 8, 'curriculum_modules' => 2, 'pedagogical_rules' => 2, 'module_offerings' => 3, 'classrooms' => 6, 'users' => 0] as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
        $this->assertNull(PedagogicalRule::first()->cutoff_policy);
        $this->assertNull(PedagogicalRule::first()->valid_from);
        $this->assertSame('draft', CurriculumEdition::first()->status);
        $this->assertSame([[2, 5], [6, 8], [9, 11], [12, 17]], Level::forRegion(Region::first()->id)->orderBy('position')->get()->map(fn ($level) => [$level->min_age, $level->max_age])->all());
    }

    public function test_all_records_can_be_created_and_relationships_are_derived_from_the_offering(): void
    {
        $region = $this->createStructure('region', null, ['code' => 'nova', 'name' => 'Regional Exemplo', 'timezone' => 'America/Manaus']);
        $unit = $this->createStructure('unit', $region, ['code' => 'SEDE', 'name' => 'Núcleo Exemplo']);
        $edition = $this->createStructure('edition', $region, ['code' => 'CURSO', 'name' => 'Edição Exemplo', 'version' => 2]);
        $level = $this->createStructure('level', $region, ['code' => 'N1', 'name' => 'Nível Exemplo', 'curriculum_edition_id' => $edition->id, 'position' => 1, 'min_age' => 2, 'max_age' => 5]);
        $module = $this->createStructure('module', $region, ['code' => 'M1', 'name' => 'Módulo Exemplo', 'curriculum_edition_id' => $edition->id, 'position' => 1, 'lesson_count' => 12]);
        $rule = $this->createStructure('rule', $region, ['curriculum_edition_id' => $edition->id, 'version' => 1, 'cutoff_policy' => 'birthday', 'status' => 'active']);
        $offering = $this->createStructure('offering', $region, ['code' => 'OF-01', 'name' => 'Oferta Exemplo', 'local_unit_id' => $unit->id, 'curriculum_edition_id' => $edition->id, 'curriculum_module_id' => $module->id, 'pedagogical_rule_id' => $rule->id, 'starts_on' => '2027-02-02', 'ends_on' => '2027-04-27', 'capacity' => 50]);
        $classroom = $this->createStructure('classroom', $region, ['code' => 'S1', 'name' => 'Sementes', 'module_offering_id' => $offering->id, 'level_id' => $level->id, 'capacity' => 25, 'local_unit_id' => 999, 'curriculum_edition_id' => 999, 'status' => 'active']);
        $this->assertSame('NOVA', $region->code);
        $this->assertTrue($classroom->localUnit->is($unit));
        $this->assertTrue($classroom->offering->module->is($module));
        $this->assertTrue($classroom->edition->is($edition));
        $this->assertSame('America/Manaus', $offering->timezone);
        $this->assertSame('draft', $classroom->status);
        $this->assertSame('draft', $rule->status);
        $this->assertNull($rule->cutoff_policy);
        $this->assertNull($offering->actual_started_at);
    }

    public function test_homonymous_classrooms_are_separated_by_region_and_unit(): void
    {
        [$aurora, $horizonte] = $this->scenario();
        $directory = app(ClassroomDirectory::class);
        $first = $directory->search($this->structureActor(), $this->structureContext(), $aurora, null, 'sementes');
        $second = $directory->search($this->structureActor(), $this->structureContext(), $horizonte, null, 'Sementes');
        $this->assertCount(1, $first);
        $this->assertCount(1, $second);
        $this->assertNotSame($first[0]->id, $second[0]->id);
        $this->assertSame('Núcleo Jardim', $first[0]->localUnit->name);
        $this->assertSame('Núcleo Farol', $second[0]->localUnit->name);
        $this->assertCount(0, $directory->search($this->structureActor(), $this->structureContext(), $aurora, $aurora->localUnits()->where('code', 'PONTE')->first()->id, 'Sementes'));
        $this->assertCount(0, $directory->search($this->structureActor(), $this->structureContext(), $aurora, null, '%'));
        $this->assertCount(0, $directory->search($this->structureActor(), $this->structureContext(), $aurora, null, '_'));
        $this->expectException(ModelNotFoundException::class);
        $directory->search($this->structureActor(), $this->structureContext(), $aurora, $horizonte->localUnits()->first()->id);
    }

    public static function invalidClassroomScopes(): array
    {
        return [['region_id'], ['local_unit_id'], ['curriculum_edition_id'], ['level_id'], ['module_offering_id']];
    }

    #[DataProvider('invalidClassroomScopes')]
    public function test_database_rejects_forged_classroom_scope_even_without_the_action(string $field): void
    {
        [$aurora, $horizonte] = $this->scenario();
        $source = Classroom::forRegion($aurora->id)->first()->getAttributes();
        $foreign = Classroom::forRegion($horizonte->id)->first();
        unset($source['id']);
        $source['code'] = 'FORGED';
        $source[$field] = $foreign->$field;
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23503');
        DB::table('classrooms')->insert($source);
    }

    public static function invalidOfferingScopes(): array
    {
        return [['local_unit_id'], ['curriculum_module_id'], ['pedagogical_rule_id']];
    }

    #[DataProvider('invalidOfferingScopes')]
    public function test_database_rejects_offering_with_foreign_unit_module_or_rule(string $field): void
    {
        [$aurora, $horizonte] = $this->scenario();
        $source = ModuleOffering::forRegion($aurora->id)->first()->getAttributes();
        $foreign = ModuleOffering::forRegion($horizonte->id)->first();
        unset($source['id']);
        $source['code'] = 'FORGED';
        $source[$field] = $foreign->$field;
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23503');
        DB::table('module_offerings')->insert($source);
    }

    public function test_database_prevents_moving_a_unit_with_existing_offerings_to_another_region(): void
    {
        [$aurora, $horizonte] = $this->scenario();
        $unit = $aurora->localUnits()->first();
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23503');
        DB::table('local_units')->where('id', $unit->id)->update(['region_id' => $horizonte->id]);
    }

    public function test_referenced_edition_cannot_be_deleted(): void
    {
        [$region] = $this->scenario();
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23503');
        $region->editions()->first()->delete();
    }

    public static function incompatibleEditionReferences(): array
    {
        return [['classrooms', 'level_id', 'level'], ['module_offerings', 'curriculum_module_id', 'module'], ['module_offerings', 'pedagogical_rule_id', 'rule']];
    }

    #[DataProvider('incompatibleEditionReferences')]
    public function test_same_region_still_cannot_mix_editions(string $table, string $column, string $type): void
    {
        [$region] = $this->scenario();
        $edition = $this->createStructure('edition', $region, ['code' => 'OUTRA', 'name' => 'Outra edição', 'version' => 1]);
        $related = $this->createStructure($type, $region, ['curriculum_edition_id' => $edition->id, 'code' => 'ITEM-01', 'name' => 'Outro item', 'version' => 1, 'position' => 1, 'min_age' => 2, 'max_age' => 5, 'lesson_count' => 12]);
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23503');
        DB::table($table)->where('id', DB::table($table)->value('id'))->update([$column => $related->id]);
    }

    public function test_structure_migration_can_be_reverted_and_reapplied_in_isolated_transaction(): void
    {
        $this->scenario();
        $migrator = app(Migrator::class);
        $migrations = array_filter(
            $migrator->getMigrationFiles(database_path('migrations')),
            static fn (string $name): bool => $name >= '2026_11_14_000001_create_organization_and_curriculum_tables',
            ARRAY_FILTER_USE_KEY,
        );
        $migrations = array_map(static fn (string $path) => require $path, $migrations);
        foreach (array_reverse($migrations) as $migration) {
            $migration->down();
        }
        $this->assertFalse(Schema::hasTable('classrooms'));
        $this->assertTrue(Schema::hasTable('users'));
        foreach ($migrations as $migration) {
            $migration->up();
        }
        $this->assertDatabaseCount('calendar_municipalities', 0);
        $this->assertDatabaseCount('calendar_holiday_catalog', 0);
        $this->assertDatabaseCount('unit_responsibilities', 0);
        $this->assertDatabaseCount('calendar_events', 0);
        $this->assertDatabaseCount('classroom_topics', 0);
        $this->assertDatabaseCount('announcement_versions', 0);
        $this->assertDatabaseCount('announcement_version_files', 0);
        $this->assertDatabaseCount('private_files', 0);
        $this->assertDatabaseCount('audit_events', 0);
        foreach (['regions', 'local_units', 'curriculum_editions', 'levels', 'curriculum_modules', 'pedagogical_rules', 'module_offerings', 'classrooms'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_overlapping_age_ranges_are_rejected_and_reported_without_sql_details(): void
    {
        [$region] = $this->scenario();
        try {
            $this->createStructure('level', $region, ['code' => 'OVERLAP', 'name' => 'Faixa conflitante', 'curriculum_edition_id' => $region->editions()->first()->id, 'position' => 5, 'min_age' => 5, 'max_age' => 6]);
            $this->fail('Uma faixa sobreposta foi aceita.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('min_age', $exception->errors());
            $this->assertStringNotContainsString('SQLSTATE', $exception->getMessage());
        }
        $this->assertSame(4, Level::forRegion($region->id)->count());
    }

    public function test_curriculum_creates_and_edits_a_sublevel_and_preserves_existing_links(): void
    {
        [$region] = $this->scenario();
        $this->signInStructureAdmin();
        $unit = $region->localUnits()->where('code', 'JARDIM')->sole();
        $parent = Level::forRegion($region->id)->where('code', 'N4')->sole();
        $context = ['region' => $region->id, 'unit' => $unit->id];
        $curriculum = route('structure.curriculum', $context);
        $returnUrl = $curriculum.'#edicao-'.$parent->curriculum_edition_id;

        $this->get($curriculum)->assertOk()->assertSee('Novo subnível')->assertSee('Editar nível N4');
        $this->get(route('structure.create', ['type' => 'level', 'parent' => $parent->id] + $context))
            ->assertOk()->assertSee('Núcleo do subnível')->assertSee('name="parent_level_id" value="'.$parent->id.'"', false)
            ->assertSee($returnUrl);
        $this->post(route('structure.store', ['type' => 'level']), $this->sublevelInput($parent, $unit->id))
            ->assertRedirect($returnUrl)->assertSessionHasNoErrors();
        $level = Level::where('parent_level_id', $parent->id)->sole();
        $this->assertDatabaseHas('levels', ['id' => $level->id, 'code' => '4.1', 'local_unit_id' => $unit->id, 'min_age' => 12, 'max_age' => 14]);
        $this->get($curriculum)->assertOk()->assertSee('Subníveis de Nível 4')->assertSee('Editar subnível 4.1');

        $offering = ModuleOffering::where('local_unit_id', $unit->id)->sole();
        $class = $this->createStructure('classroom', $region, [
            'code' => 'SUB-01', 'name' => 'Turma fictícia do subnível', 'module_offering_id' => $offering->id,
            'level_id' => $level->id, 'capacity' => 20,
        ]);
        $this->get(route('structure.levels.edit', ['level' => $level->id] + $context))
            ->assertOk()->assertSee('Editar subnível')->assertSee('value="4.1"', false)->assertSee('Núcleo Jardim');
        $this->patch(route('structure.levels.update', ['level' => $level->id] + $context), [
            'name' => 'Faixa inicial revisada', 'code' => '4.1', 'position' => 2, 'min_age' => 13, 'max_age' => 14,
        ])->assertRedirect($returnUrl)->assertSessionHasNoErrors();
        $this->patch(route('structure.levels.update', ['level' => $parent->id] + $context), [
            'name' => 'Nível principal revisado', 'code' => 'N4', 'position' => 4, 'min_age' => 12, 'max_age' => 17,
        ])->assertRedirect($returnUrl)->assertSessionHasNoErrors();

        $this->assertSame('Nível principal revisado', $parent->fresh()->name);
        $this->assertSame('Faixa inicial revisada', $class->fresh()->level->name);
        $this->assertSame($level->id, $class->fresh()->level_id);
        $this->assertSame($parent->id, $level->fresh()->parent_level_id);
    }

    public function test_sublevel_age_ranges_stay_inside_the_parent_and_are_independent_between_units(): void
    {
        [$region] = $this->scenario();
        $this->signInStructureAdmin();
        $parent = Level::forRegion($region->id)->where('code', 'N4')->sole();
        $jardim = $region->localUnits()->where('code', 'JARDIM')->sole();
        $ponte = $region->localUnits()->where('code', 'PONTE')->sole();
        $store = route('structure.store', ['type' => 'level']);
        $first = $this->createStructure('level', $region, $this->sublevelInput($parent, $jardim->id));
        $this->createStructure('level', $region, $this->sublevelInput($parent, $ponte->id));

        $this->postJson($store, $this->sublevelInput($parent, $jardim->id, ['code' => '4.2', 'position' => 2, 'min_age' => 14, 'max_age' => 17]))
            ->assertUnprocessable()->assertJsonValidationErrors('min_age');
        $this->postJson($store, $this->sublevelInput($parent, $jardim->id, ['code' => '4.2', 'position' => 2, 'min_age' => 11, 'max_age' => 12]))
            ->assertUnprocessable()->assertJsonValidationErrors('min_age');
        $this->postJson($store, $this->sublevelInput($parent, $jardim->id, ['parent_level_id' => $first->id, 'code' => '4.2']))
            ->assertUnprocessable()->assertJsonValidationErrors('parent_level_id');
        $this->patchJson(route('structure.levels.update', ['level' => $parent->id, 'region' => $region->id]), [
            'code' => 'N4', 'name' => 'Nível 4', 'position' => 4, 'min_age' => 13, 'max_age' => 17,
        ])->assertUnprocessable()->assertJsonValidationErrors('min_age');
        $this->createStructure('level', $region, $this->sublevelInput($parent, $jardim->id, ['code' => '4.2', 'position' => 2, 'min_age' => 15, 'max_age' => 17]));

        $this->assertSame(3, Level::where('parent_level_id', $parent->id)->count());
        $this->assertSame(12, $parent->fresh()->min_age);
    }

    public function test_another_unit_cannot_use_a_sublevel_in_classroom_registration_or_in_the_database(): void
    {
        [$region] = $this->scenario();
        $this->signInStructureAdmin();
        $parent = Level::forRegion($region->id)->where('code', 'N4')->sole();
        $jardim = $region->localUnits()->where('code', 'JARDIM')->sole();
        $ponte = $region->localUnits()->where('code', 'PONTE')->sole();
        $level = $this->createStructure('level', $region, $this->sublevelInput($parent, $jardim->id));
        $offering = ModuleOffering::where('local_unit_id', $ponte->id)->sole();
        $this->get(route('structure.curriculum', ['region' => $region->id, 'unit' => $ponte->id]))->assertOk()->assertDontSee('Faixa inicial do núcleo');
        $this->postJson(route('structure.store', ['type' => 'classroom']), [
            'region_id' => $region->id, 'code' => 'WRONG-UNIT', 'name' => 'Turma fictícia de outro núcleo',
            'module_offering_id' => $offering->id, 'level_id' => $level->id, 'capacity' => 20,
        ])->assertUnprocessable()->assertJsonValidationErrors('level_id');

        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23503');
        DB::table('classrooms')->where('id', Classroom::where('module_offering_id', $offering->id)->firstOrFail()->id)->update(['level_id' => $level->id]);
    }

    private function sublevelInput(Level $parent, int $unit, array $overrides = []): array
    {
        return $overrides + [
            'region_id' => $parent->region_id, 'curriculum_edition_id' => $parent->curriculum_edition_id,
            'parent_level_id' => $parent->id, 'local_unit_id' => $unit, 'code' => '4.1',
            'name' => 'Faixa inicial do núcleo', 'position' => 1, 'min_age' => 12, 'max_age' => 14,
        ];
    }

    public static function invalidDatabaseValues(): array
    {
        return [
            ['levels', 'min_age', -1], ['levels', 'max_age', 1], ['levels', 'position', 0],
            ['curriculum_modules', 'lesson_count', 0], ['curriculum_editions', 'version', 0],
            ['module_offerings', 'capacity', 0], ['module_offerings', 'ends_on', '2020-01-01'],
            ['module_offerings', 'actual_started_at', '2027-02-02 12:00:00+00'],
            ['classrooms', 'capacity', 0], ['classrooms', 'status', 'active'],
            ['curriculum_editions', 'status', 'active'], ['pedagogical_rules', 'status', 'approved'],
        ];
    }

    #[DataProvider('invalidDatabaseValues')]
    public function test_database_rejects_invalid_values_and_unapproved_activation(string $table, string $field, mixed $value): void
    {
        $this->scenario();
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23514');
        DB::table($table)->where('id', DB::table($table)->value('id'))->update([$field => $value]);
    }

    public function test_http_page_and_options_use_only_the_selected_region(): void
    {
        $this->signInStructureAdmin();
        [$aurora, $horizonte] = $this->scenario();
        $this->get('/estrutura/turmas?region='.$aurora->id.'&q=Sementes')->assertOk()->assertSee('Núcleo Jardim')->assertDontSee('Núcleo Farol')->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/estrutura/turmas?region='.$horizonte->id.'&q=Sementes')->assertOk()->assertSee('Núcleo Farol')->assertDontSee('Núcleo Jardim');
        $this->get('/estrutura/turmas?region='.$aurora->id.'&unit='.$horizonte->localUnits()->first()->id)->assertNotFound();
    }

    public function test_http_store_persists_a_classroom_and_rejects_a_foreign_level(): void
    {
        $this->signInStructureAdmin();
        [$aurora, $horizonte] = $this->scenario();
        $offering = ModuleOffering::forRegion($aurora->id)->first();
        $input = ['region_id' => $aurora->id, 'name' => 'Turma de teste', 'code' => 'HTTP-01', 'module_offering_id' => $offering->id, 'level_id' => Level::forRegion($horizonte->id)->first()->id, 'capacity' => 20];
        $formUrl = route('structure.create', ['type' => 'classroom', 'region' => $aurora->id]);
        $this->from($formUrl)->post('/estrutura/classroom', $input)->assertRedirect($formUrl)->assertSessionHasErrors('level_id');
        $this->assertDatabaseMissing('classrooms', ['code' => 'HTTP-01']);
        $input['level_id'] = Level::forRegion($aurora->id)->first()->id;
        $this->post('/estrutura/classroom', $input)->assertRedirect(route('structure.classrooms', ['region' => $aurora->id]));
        $this->assertDatabaseHas('classrooms', ['code' => 'HTTP-01', 'region_id' => $aurora->id, 'local_unit_id' => $offering->local_unit_id, 'status' => 'draft']);
        $this->post('/estrutura/classroom', $input)->assertSessionHasErrors([
            'code' => 'Já existe uma turma com esse código nesta oferta. Informe outro código.',
        ]);
        $this->assertSame(1, Classroom::where('code', 'HTTP-01')->count());
    }

    public function test_classroom_registration_keeps_the_selected_unit_and_validates_its_offering(): void
    {
        $this->signInStructureAdmin();
        [$region] = $this->scenario();
        $unit = $region->localUnits()->where('code', 'JARDIM')->firstOrFail();
        $other = $region->localUnits()->where('code', 'PONTE')->firstOrFail();
        $offering = $unit->offerings()->firstOrFail();
        $context = ['region' => $region->id, 'unit' => $unit->id];
        $filters = $context + ['q' => 'Sementes'];
        $form = route('structure.create', ['type' => 'classroom', 'region' => $region->id, 'back' => 'classrooms'] + $filters);

        $this->get(route('structure.classrooms', $filters))->assertOk()->assertDontSee('Ambiente local de demonstração')
            ->assertSee('structure-context--featured', false)->assertSee('id="unit"', false)->assertSee($form);
        $this->get($form)->assertOk()->assertDontSee('Ambiente local de demonstração')
            ->assertSee('Dados da turma')->assertSee('Núcleo da turma')->assertSee('Nome da turma')->assertSee('Código da turma')
            ->assertSee('<option value="'.$unit->id.'" selected>'.$unit->name.'</option>', false)
            ->assertSee('data-unit="'.$unit->id.'" data-edition="'.$offering->curriculum_edition_id.'"', false)
            ->assertSee(route('structure.classrooms', $filters));

        $input = ['region_id' => $region->id, 'name' => 'Turma de exemplo', 'code' => 'TURMA-NOVA', 'module_offering_id' => $offering->id,
            'level_id' => Level::where('curriculum_edition_id', $offering->curriculum_edition_id)->firstOrFail()->id, 'capacity' => 20];
        $store = route('structure.store', ['type' => 'classroom']);
        $this->from($form)->post($store, $input + ['classroom_unit_id' => $other->id])->assertRedirect($form)
            ->assertSessionHasErrors(['module_offering_id' => 'Escolha uma oferta do núcleo selecionado.']);
        $this->assertDatabaseMissing('classrooms', ['code' => 'TURMA-NOVA']);
        $this->post($store, $input + ['classroom_unit_id' => $unit->id])->assertRedirect(route('structure.classrooms', $context))
            ->assertSessionHas('status', 'Turma cadastrada com sucesso.');
        $this->assertDatabaseHas('classrooms', ['code' => 'TURMA-NOVA', 'local_unit_id' => $unit->id, 'module_offering_id' => $offering->id]);
    }

    public function test_offering_form_keeps_the_selected_nucleus_and_returns_to_the_saved_nucleus(): void
    {
        $this->signInStructureAdmin();
        [$region] = $this->scenario();
        $unit = $region->localUnits()->where('code', 'JARDIM')->firstOrFail();
        $other = $region->localUnits()->where('code', 'PONTE')->firstOrFail();
        $offering = $unit->offerings()->firstOrFail();
        $otherOffering = $other->offerings()->firstOrFail();
        $list = route('structure.offerings', ['region' => $region->id, 'unit' => $unit->id]);
        $form = route('structure.create', ['type' => 'offering', 'region' => $region->id, 'back' => 'offerings', 'unit' => $unit->id]);

        $this->get($list)->assertOk()->assertDontSee('Ambiente local de demonstração')
            ->assertSee('structure-context--featured', false)->assertSee('O que é uma oferta?')->assertSee($form)
            ->assertSee('id="offering-'.$offering->id.'-name"', false)->assertDontSee('id="offering-'.$otherOffering->id.'-name"', false);
        $this->get($form)->assertOk()->assertDontSee('Ambiente local de demonstração')
            ->assertSee('Dados da oferta')->assertSee('Núcleo da oferta')->assertSee('Total de vagas planejadas')
            ->assertSee('O que é uma oferta?')->assertSee($list)
            ->assertSee('<option value="'.$unit->id.'" selected>'.$unit->name.'</option>', false);

        $input = ['region_id' => $region->id, 'local_unit_id' => $other->id, 'name' => 'Módulo no próximo período',
            'code' => 'OFERTA-NOVA', 'curriculum_edition_id' => $offering->curriculum_edition_id,
            'curriculum_module_id' => $offering->curriculum_module_id, 'pedagogical_rule_id' => $offering->pedagogical_rule_id,
            'starts_on' => '2027-03-01', 'ends_on' => '2027-05-31', 'capacity' => 40];

        $store = route('structure.store', ['type' => 'offering']);
        $this->from($form)->post($store, $input)->assertRedirect(route('structure.offerings', ['region' => $region->id, 'unit' => $other->id]))
            ->assertSessionHas('status', 'Oferta cadastrada em rascunho.');
        $this->assertDatabaseHas('module_offerings', ['code' => 'OFERTA-NOVA', 'local_unit_id' => $other->id, 'capacity' => 40]);
        $this->from($form)->post($store, $input)->assertRedirect($form)
            ->assertSessionHasErrors(['code' => 'Já existe uma oferta com esse código neste núcleo. Informe outro código.']);
    }

    public function test_new_offering_preselects_the_only_nucleus_and_guides_incomplete_curriculum(): void
    {
        $this->signInStructureAdmin();
        $region = $this->createStructure('region', null, ['name' => 'Regional Exemplo', 'code' => 'EXEMPLO', 'timezone' => 'America/Sao_Paulo']);
        $unit = $this->createStructure('unit', $region, ['name' => 'Núcleo Jardim', 'code' => 'JARDIM']);

        $list = route('structure.offerings', ['region' => $region->id]);
        $form = route('structure.create', ['type' => 'offering', 'region' => $region->id, 'back' => 'offerings']);
        $this->get($list)->assertOk()->assertSee('Nenhuma oferta encontrada')->assertSee($form)
            ->assertSee(asset('brand/cadastros/offering.webp'));
        $this->get($form)->assertOk()->assertSee('<option value="'.$unit->id.'" selected>'.$unit->name.'</option>', false)
            ->assertSee('cadastre um módulo e um regulamento na mesma edição')
            ->assertSee(route('structure.curriculum', ['region' => $region->id]));
    }

    public function test_curriculum_links_to_separate_forms_with_the_edition_selected(): void
    {
        $this->signInStructureAdmin();
        [$region, $otherRegion] = $this->scenario();
        $edition = $region->editions()->firstOrFail();
        $otherEdition = $otherRegion->editions()->firstOrFail();
        $curriculum = route('structure.curriculum', ['region' => $region->id]);
        $query = ['region' => $region->id, 'back' => 'curriculum', 'edition' => $edition->id];

        $page = $this->get($curriculum)->assertOk()->assertDontSee('Ambiente local de demonstração')
            ->assertSee('structure-context--featured', false)->assertSee('Como o currículo é organizado?')
            ->assertSee($edition->name)->assertSee('Módulo de demonstração')->assertSee('12 lições')
            ->assertSee('id="edicao-'.$edition->id.'"', false)->assertDontSee('id="edicao-'.$otherEdition->id.'"', false)
            ->assertDontSee('data-structure-form', false);

        foreach (['level' => 'Dados do nível', 'module' => 'Dados do módulo', 'rule' => 'Dados do regulamento'] as $type => $title) {
            $form = route('structure.create', ['type' => $type] + $query);
            $page->assertSee($form);
            $this->get($form)->assertOk()->assertSee($title)
                ->assertSee('<option value="'.$edition->id.'" selected>'.$edition->name.' · v'.$edition->version.'</option>', false)
                ->assertSee($curriculum.'#edicao-'.$edition->id);
        }

        $this->get(route('structure.create', ['type' => 'module', 'edition' => $otherEdition->id] + $query))->assertNotFound();
        $this->post(route('structure.store', ['type' => 'module']), [
            'region_id' => $region->id, 'curriculum_edition_id' => $edition->id, 'name' => 'Histórias de Jesus',
            'code' => 'MOD-02', 'position' => 2, 'lesson_count' => 1,
        ])->assertRedirect($curriculum)->assertSessionHas('status', 'Módulo cadastrado com sucesso.');
        $this->get($curriculum)->assertOk()->assertSee('Histórias de Jesus')->assertSee('1 lição');
    }

    public function test_empty_curriculum_guides_creation_of_the_first_edition(): void
    {
        $this->signInStructureAdmin();
        $region = $this->createStructure('region', null, ['name' => 'Regional Exemplo', 'code' => 'EXEMPLO', 'timezone' => 'America/Sao_Paulo']);
        $form = route('structure.create', ['type' => 'edition', 'region' => $region->id, 'back' => 'curriculum']);

        $this->get(route('structure.curriculum', ['region' => $region->id]))->assertOk()
            ->assertSee('O currículo começa com uma edição')->assertSee(asset('brand/cadastros/edition.webp'))
            ->assertSee($form)->assertDontSee('Novo nível');
        $this->get($form)->assertOk()->assertSee('Dados da edição')->assertDontSee('Ambiente local de demonstração');
    }

    public function test_post_rejects_malformed_ids_instead_of_using_another_scope(): void
    {
        $this->signInStructureAdmin();
        [$region] = $this->scenario();
        $this->postJson('/estrutura/classroom', ['region_id' => $region->id, 'module_offering_id' => ['bad'], 'level_id' => ['bad']])->assertUnprocessable()->assertJsonValidationErrors(['module_offering_id', 'level_id']);
    }

    public function test_browsing_pages_and_new_record_form_have_separate_content(): void
    {
        $this->signInStructureAdmin();
        [$region] = $this->scenario();
        $regionQuery = ['region' => $region->id];
        $overview = $this->get(route('structure.index', $regionQuery))->assertOk()
            ->assertDontSee('data-structure-form', false)
            ->assertSee('structure-context--featured', false)
            ->assertDontSee('Ambiente local de demonstração')
            ->assertDontSee('data-preview-person', false)
            ->assertSee('2 núcleos')
            ->assertSee('1 edição')
            ->assertSee('Escolher tipo');

        foreach ([
            'units' => ['structure.units', 'unit'],
            'classrooms' => ['structure.classrooms', 'classroom'],
            'offerings' => ['structure.offerings', 'offering'],
            'curriculum' => ['structure.curriculum', 'edition'],
            'create' => ['structure.create.index', 'rule'],
        ] as $key => [$destination, $illustration]) {
            $helpId = 'organizacao-ajuda-'.$key;
            $overview->assertSeeInOrder([
                'data-open-dialog="'.$helpId.'"',
                'href="'.route($destination, $regionQuery).'"',
                'class="structure-registration-art" src="'.asset('brand/cadastros/'.$illustration.'.webp').'"',
                'id="'.$helpId.'" class="structure-registration-help"',
            ], false);
        }

        foreach (['/estrutura/nucleos', '/estrutura/turmas', '/estrutura/ofertas', '/estrutura/curriculo', '/estrutura/novo-cadastro'] as $path) {
            $this->get($path.'?region='.$region->id)->assertOk()->assertDontSee('data-structure-form', false);
        }
        $this->get('/estrutura/turmas?region='.$region->id)->assertSee('data-classroom=', false)->assertDontSee('structure-levels', false);
        $this->get('/estrutura/curriculo?region='.$region->id)->assertSee('structure-levels', false)->assertDontSee('data-classroom=', false);
        $this->get('/estrutura/novo-cadastro/classroom?region='.$region->id)->assertOk()->assertSee('Nova turma')->assertSee('data-structure-form', false)->assertDontSee('data-classroom=', false)->assertDontSee('structure-levels', false)->assertDontSee('structure-form-tabs', false);
    }

    public function test_cancel_link_returns_to_classroom_filters_and_preserves_region_in_navigation(): void
    {
        $this->signInStructureAdmin();
        [$region] = $this->scenario();
        $unit = $region->localUnits()->first();
        $query = ['region' => $region->id, 'unit' => $unit->id, 'q' => 'Sementes'];
        $this->get(route('structure.create', ['type' => 'classroom', 'back' => 'classrooms'] + $query))
            ->assertOk()
            ->assertSee(route('structure.classrooms', $query))
            ->assertSee(route('structure.units', ['region' => $region->id]));
        $this->getJson(route('structure.create', ['type' => 'classroom', 'region' => $region->id, 'back' => 'https://example.com']))->assertUnprocessable();
    }

    public function test_unit_directory_guides_registration_in_the_selected_region(): void
    {
        $this->signInStructureAdmin();
        [$aurora] = $this->scenario();
        $unit = $aurora->localUnits()->firstOrFail();
        $this->get(route('structure.units', ['region' => $aurora->id]))->assertOk()
            ->assertDontSee('Ambiente local de demonstração')
            ->assertSee('structure-context--featured', false)
            ->assertSee($unit->name)->assertSee($unit->code)->assertDontSee('Núcleo Farol')
            ->assertSee(route('structure.units.show', ['region' => $aurora->id, 'unit' => $unit->id]))
            ->assertSee(route('structure.classrooms', ['region' => $aurora->id, 'unit' => $unit->id]))
            ->assertSee(route('structure.offerings', ['region' => $aurora->id, 'unit' => $unit->id]));

        $region = $this->createStructure('region', null, ['name' => 'Regional Exemplo', 'code' => 'EXEMPLO', 'timezone' => 'America/Sao_Paulo']);
        $directory = route('structure.units', ['region' => $region->id]);
        $form = route('structure.create', ['type' => 'unit', 'region' => $region->id]);
        $this->get($directory)->assertOk()->assertSee('Nenhum núcleo cadastrado')->assertSee($form)
            ->assertSee(asset('brand/cadastros/unit.webp'))->assertDontSee('data-structure-form', false);
        $this->get($form)->assertOk()->assertDontSee('Ambiente local de demonstração')
            ->assertSee('Nome do núcleo')->assertSee('Código do núcleo')->assertSee($directory)
            ->assertSee('id="code-message"', false);

        $store = route('structure.store', ['type' => 'unit']);
        $fields = ['region_id' => $region->id, 'name' => 'Igreja de exemplo', 'code' => strtolower($unit->code)];
        $this->post($store, $fields)->assertRedirect($directory)->assertSessionHas('status', 'Núcleo cadastrado em Regional Exemplo.');
        $this->assertDatabaseHas('local_units', ['region_id' => $region->id, 'name' => $fields['name'], 'code' => $unit->code]);
        $this->from($form)->post($store, $fields)->assertRedirect($form)
            ->assertSessionHasErrors(['code' => 'Já existe um núcleo com esse código nesta regional. Informe outro código.']);
    }

    public function test_unit_page_uses_its_own_region_and_requires_permission_for_the_board(): void
    {
        $this->signInStructureAdmin();
        [$aurora, $horizonte] = $this->scenario();
        $unit = $horizonte->localUnits()->sole();
        $query = ['region' => $horizonte->id, 'unit' => $unit->id];

        $this->get(route('structure.units.show', ['unit' => $unit->id]))->assertOk()
            ->assertSeeInOrder([$unit->name, 'Informações do núcleo', $unit->code, $horizonte->timezone, 'Equipe e acessos'])
            ->assertSee(route('structure.units', ['region' => $horizonte->id]))
            ->assertSee(route('structure.classrooms', $query))
            ->assertSee(route('structure.curriculum', $query))
            ->assertSee(route('structure.offerings', $query))
            ->assertSee('Trocar contexto')
            ->assertDontSee('Ver responsáveis')
            ->assertDontSee(route('responsibilities.index', $query));
        $this->get(route('structure.units.show', ['unit' => $unit->id, 'region' => $aurora->id]))->assertNotFound();
    }

    public function test_registration_help_and_form_links_are_available_for_each_record_type(): void
    {
        $this->signInStructureAdmin();
        [$region] = $this->scenario();
        $filters = ['region' => $region->id, 'back' => 'classrooms', 'unit' => $region->localUnits()->firstOrFail()->id, 'q' => 'Sementes'];
        $page = $this->get(route('structure.create.index', $filters))->assertOk()
            ->assertSee('structure-context--featured', false)
            ->assertDontSee('class="structure-page structure-create-page"', false)
            ->assertDontSee('Ambiente local de demonstração')
            ->assertDontSee('Contexto ativo')
            ->assertDontSee('data-preview-person', false)
            ->assertDontSee('Abrir formulário');
        $this->assertSame(count(CreateStructureRecord::TYPES), substr_count(strip_tags($page->getContent()), 'Criar novo'));

        foreach (CreateStructureRecord::TYPES as $type) {
            $helpId = 'cadastro-ajuda-'.$type;
            $illustration = 'brand/cadastros/'.$type.'.webp';
            $formUrl = route('structure.create', ['type' => $type] + $filters);
            $page->assertSee('data-open-dialog="'.$helpId.'"', false)
                ->assertSee('id="'.$helpId.'" class="structure-registration-help"', false)
                ->assertSee('class="structure-registration-art" src="'.asset($illustration).'"', false)
                ->assertSee($formUrl);
            $this->assertFileExists(public_path($illustration));

            $form = $this->get($formUrl)->assertOk()
                ->assertSee('class="structure-page structure-create-page"', false)
                ->assertSee('structure-create-heading', false)
                ->assertSee('<img src="'.asset($illustration).'" width="720" height="480"', false)
                ->assertSee('data-structure-form', false)
                ->assertDontSee('Ambiente local de demonstração')
                ->assertDontSee('Contexto ativo')
                ->assertDontSee('data-preview-person', false);

            if ($type === 'region') {
                $form->assertDontSee('id="structure-parents-title"', false)
                    ->assertDontSee('id="context-region"', false)
                    ->assertDontSee('name="region_id"', false);

                continue;
            }

            $parentFields = match ($type) {
                'level', 'module', 'rule' => ['name="curriculum_edition_id"'],
                'offering' => ['name="local_unit_id"', 'name="curriculum_edition_id"', 'name="curriculum_module_id"', 'name="pedagogical_rule_id"'],
                'classroom' => ['name="module_offering_id"', 'name="level_id"'],
                default => [],
            };
            $form->assertSee('structure-context--featured', false)
                ->assertSeeInOrder(['id="structure-parents-title"', 'id="context-region"', ...$parentFields, 'id="cadastro"'], false)
                ->assertSee('<input type="hidden" name="back" value="classrooms">', false);
            $this->assertSame(2, substr_count($form->getContent(), 'form="structure-region-switch"'));
        }
    }

    public function test_bookmarks_from_combined_screen_redirect_to_the_corresponding_page(): void
    {
        $this->signInStructureAdmin();
        [$region] = $this->scenario();
        $this->get('/estrutura?region='.$region->id.'&form=classroom')->assertRedirect(route('structure.create', ['type' => 'classroom', 'region' => $region->id]));
        $this->get('/estrutura?region='.$region->id.'&q=Sementes')->assertRedirect(route('structure.classrooms', ['region' => $region->id, 'q' => 'Sementes']));
    }

    public function test_demo_entry_denies_remote_requests_disabled_mode_and_production(): void
    {
        $this->signInStructureAdmin();
        $this->scenario();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.5'])->get('/estrutura')->assertNotFound();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        config(['structure.demo_enabled' => false]);
        $this->get('/estrutura')->assertNotFound();
        $this->post('/estrutura/region', ['code' => 'REAL', 'name' => 'Inacessível', 'timezone' => 'America/Sao_Paulo'])->assertNotFound();
        config(['structure.demo_enabled' => true]);
        $this->app['env'] = 'production';
        $this->get('/estrutura')->assertNotFound();
    }

    public function test_demo_seeder_refuses_production(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(\RuntimeException::class);
        (new StructureDemoSeeder)->run();
    }
}
