<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Calendar\CalendarStatus;
use App\Calendar\RegistrationAccess;
use App\Calendar\StaffOccurrenceAccess;
use App\Models\AccessAssignment;
use App\Models\Announcement;
use App\Models\CalendarEvent;
use App\Models\CalendarMunicipality;
use App\Models\CalendarOccurrence;
use App\Models\CalendarOccurrenceChange;
use App\Models\CalendarPublication;
use App\Models\CalendarSetting;
use App\Models\Classroom;
use App\Models\ClassroomPersonLink;
use App\Models\GuardianLink;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\AccessDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\PostgresTestCase;

class CalendarTest extends PostgresTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-09T09:00:00-03:00'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(AccessDemoSeeder::class);
    }

    private function assignment(string $code): AccessAssignment
    {
        return AccessAssignment::whereRelation('user', 'demo_code', $code)->sole();
    }

    private function staff(string $code): AccessAssignment
    {
        $assignment = $this->assignment($code);
        $this->enter($assignment->user, 'assignment', $assignment->id);

        return $assignment;
    }

    private function family(string $child): GuardianLink
    {
        $actor = User::where('demo_code', 'bruno')->sole();
        $link = GuardianLink::where('guardian_person_id', $actor->person_id)
            ->whereRelation('dependent', 'reference', 'DEMO-T07-'.$child)->sole();
        $this->enter($actor, 'family', $link->id);

        return $link;
    }

    private function enter(User $actor, string $kind, int $id): void
    {
        $this->actingAs($actor)->withSession([AccessControl::SESSION_KEY => (new AccessContext($actor->id, $kind, $id))->toArray()]);
    }

    private function garden(): Classroom
    {
        return $this->assignment('ana')->classroom;
    }

    private function bridge(): Classroom
    {
        return Classroom::where('region_id', $this->garden()->region_id)->where('name', 'Caminhos')->sole();
    }

    private function fields(string $scope, array $overrides = []): array
    {
        return $overrides + ['origin_scope' => $scope, 'title' => 'Encontro fictício da agenda', 'body' => 'Orientação original do evento.',
            'location' => 'Salão de demonstração', 'audience' => 'community', 'mandatory' => '0', 'timezone' => 'America/Sao_Paulo',
            'starts_at' => '2026-12-15T09:00', 'ends_at' => '2026-12-15T10:00', 'request_key' => (string) Str::uuid()];
    }

    private function publish(string $actor, string $scope, array $overrides = []): CalendarEvent
    {
        $this->staff($actor);
        $fields = $this->fields($scope, $overrides);
        $this->post(route('calendar.store'), $fields)->assertRedirect()->assertSessionHasNoErrors();

        return CalendarEvent::where('public_id', $fields['request_key'])->sole();
    }

    private function eventUrl(CalendarEvent $event, array $filters = []): string
    {
        return route('calendar.show', ['event' => $event->public_id] + $filters);
    }

    private function configure(AccessAssignment $approver, bool $required = true): void
    {
        $this->staff('renata');
        $this->post(route('calendar.pastoral.update', $approver->local_unit_id), [
            'requires_approval' => $required ? '1' : '0', 'approver_assignment_id' => $approver->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function reviewUrl(CalendarPublication $publication, bool $post = true): string
    {
        return route($post ? 'calendar.pastoral.decide' : 'calendar.pastoral.show', [
            'kind' => match (true) {
                $publication instanceof CalendarEvent => 'evento',
                $publication instanceof CalendarOccurrenceChange => 'alteracao',
                default => 'orientacao',
            },
            'publication' => $publication->public_id,
        ]);
    }

    public function test_holidays_use_the_active_scope_keep_event_counts_and_can_be_hidden(): void
    {
        $region = $this->garden()->region;
        $other = Region::whereKeyNot($region->id)->sole();
        $region->calendarMunicipalities()->create(['ibge_code' => 3106200, 'name' => 'Belo Horizonte', 'uf' => 'MG']);
        $region->calendarMunicipalities()->create(['ibge_code' => 3131307, 'name' => 'Ipatinga', 'uf' => 'MG']);
        $other->calendarMunicipalities()->create(['ibge_code' => 3550308, 'name' => 'São Paulo', 'uf' => 'SP']);
        $source = config('calendar_holidays.data_url');
        Http::preventStrayRequests();
        Http::fake([
            "{$source}/holidays-national.json" => Http::sequence()->push([
                ['scope' => 'national', 'kind' => 'feriado', 'rule' => 'fixed:12-25', 'name' => 'Natal', 'status' => 'verified'],
                ['scope' => 'national', 'kind' => 'feriado', 'rule' => 'fixed:01-01', 'name' => 'Confraternização Universal'],
                ['scope' => 'national', 'kind' => 'facultativo', 'rule' => 'fixed:12-24', 'name' => 'Véspera facultativa'],
            ])->pushStatus(503),
            "{$source}/holidays-state.json" => Http::response([
                ['scope' => 'state', 'kind' => 'feriado', 'uf' => 'MG', 'rule' => 'fixed:12-15', 'name' => 'Feriado estadual de teste'],
            ]),
            "{$source}/holidays-municipal.json" => Http::response([
                ['scope' => 'municipal', 'kind' => 'feriado', 'ibge' => 3106200, 'rule' => 'fixed:12-08', 'name' => 'Feriado da primeira cidade'],
                ['scope' => 'municipal', 'kind' => 'feriado', 'ibge' => 3131307, 'rule' => 'easter:+60', 'name' => 'Corpus Christi'],
                ['scope' => 'municipal', 'kind' => 'feriado', 'ibge' => 3550308, 'rule' => 'fixed:12-08', 'name' => 'Feriado de outra regional'],
            ]),
        ]);
        $this->artisan('agenda:atualizar-feriados')->assertExitCode(0);
        $this->publish('fabio', 'global');

        $filters = ['holiday_region' => $region->id, 'month' => '2026-12'];
        $this->get(route('calendar.index', $filters))->assertOk()
            ->assertSee('calendar-day--sunday', false)->assertSee('Ocultar feriados')
            ->assertSee('Feriado estadual de teste')->assertSee('Feriado da primeira cidade')->assertSee('Natal')
            ->assertDontSee('Feriado de outra regional')->assertDontSee('Véspera facultativa')
            ->assertSee('1 evento, feriado: Feriado estadual de teste');
        $this->get(route('calendar.index', ['holidays' => '0'] + $filters))->assertOk()
            ->assertSee('Mostrar feriados')->assertSee('Encontro fictício da agenda')
            ->assertDontSee('calendar-day--holiday', false)->assertDontSee('Feriado estadual de teste')
            ->assertViewHas('filters', fn (array $active) => $active['holidays'] === '0');
        $this->get(route('calendar.index', ['view' => 'quarterly'] + $filters))->assertOk()
            ->assertViewHas('holidaysByDay', fn (array $dates) => isset($dates['2026-12-25'], $dates['2027-01-01']));
        $this->get(route('calendar.index', ['day' => '2027-05-27', 'holiday_region' => $region->id]))->assertOk()
            ->assertSee('Feriados nesta data')->assertSee('Municipal · Ipatinga/MG')->assertSee('Corpus Christi');
        $this->get(route('calendar.index', ['holiday_region' => '0'] + $filters))->assertOk()
            ->assertSee('Natal')->assertDontSee('Feriado estadual de teste');

        $this->artisan('agenda:atualizar-feriados')->assertExitCode(1);
        $this->get(route('calendar.index', $filters))->assertOk()->assertSee('Natal')->assertSee('Feriado da primeira cidade');

        $this->staff('ana');
        $this->get(route('calendar.index', ['month' => '2026-12']))->assertOk()
            ->assertSee('Feriado da primeira cidade')->assertDontSee('Feriado de outra regional');
        $this->get(route('calendar.index', ['holiday_region' => $other->id]))->assertNotFound();
    }

    public function test_municipalities_are_validated_by_ibge_and_managed_within_the_region(): void
    {
        $assignment = $this->staff('renata');
        $region = $assignment->region;
        $other = Region::whereKeyNot($region->id)->sole();
        $foreign = $other->calendarMunicipalities()->create(['ibge_code' => 3550308, 'name' => 'São Paulo', 'uf' => 'SP']);
        Http::preventStrayRequests();
        Http::fake(['servicodados.ibge.gov.br/api/v1/localidades/municipios?*' => Http::response([
            ['municipio-id' => 3106200, 'municipio-nome' => 'Belo Horizonte', 'UF-sigla' => 'MG'],
            ['municipio-id' => 3131307, 'municipio-nome' => 'Ipatinga', 'UF-sigla' => 'MG'],
            ['municipio-id' => 3550308, 'municipio-nome' => 'São Paulo', 'UF-sigla' => 'SP'],
            ['municipio-id' => 5219803, 'municipio-nome' => 'São Domingos', 'UF-sigla' => 'GO'],
            ['municipio-id' => 2928950, 'municipio-nome' => 'São Domingos', 'UF-sigla' => 'BA'],
        ])]);

        $create = route('calendar.holidays.create');
        $this->get($create)->assertOk()->assertSee('Buscar município')->assertSee('Belo Horizonte · MG')
            ->assertSee('São Paulo · SP')->assertSee('São Domingos · GO')->assertSee('São Domingos · BA')
            ->assertDontSee('Carregar municípios');
        $store = route('calendar.holidays.store');
        $this->post($store, ['ibge_code' => 3999999])->assertSessionHasErrors('ibge_code');
        foreach ([3106200, 3131307, 3106200] as $code) {
            $this->post($store, ['ibge_code' => $code])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->post($store, ['ibge_code' => 3550308, 'uf' => 'MG'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(3, $region->calendarMunicipalities()->count());
        $this->assertDatabaseHas('calendar_municipalities', ['region_id' => $region->id, 'ibge_code' => 3131307, 'name' => 'Ipatinga', 'uf' => 'MG']);
        $this->assertDatabaseHas('calendar_municipalities', ['region_id' => $region->id, 'ibge_code' => 3550308, 'name' => 'São Paulo', 'uf' => 'SP']);
        $this->get($create)->assertOk()->assertDontSee('Belo Horizonte · MG')->assertDontSee('São Paulo · SP')
            ->assertSee('São Domingos · GO');
        $this->get(route('calendar.holidays.index', ['holiday_region' => $other->id]))->assertNotFound();
        $this->delete(route('calendar.holidays.destroy', ['municipality' => $foreign->id]))->assertNotFound();
        $city = $region->calendarMunicipalities()->where('ibge_code', 3131307)->sole();
        $this->delete(route('calendar.holidays.destroy', ['municipality' => $city->id]))->assertRedirect();
        $this->assertModelMissing($city);
        $this->assertModelExists($foreign);

        $this->staff('ana');
        $this->get(route('calendar.holidays.index'))->assertForbidden();
        $this->post($store, ['ibge_code' => 3131307])->assertForbidden();

        $this->staff('fabio');
        $this->get(route('calendar.holidays.index', ['holiday_region' => $other->id]))->assertOk()->assertSee('São Paulo');
        $this->assertSame(3, CalendarMunicipality::count());
        Http::assertSentCount(1);
    }

    public function test_each_origin_flows_down_the_hierarchy_using_the_same_event_ids(): void
    {
        $classroom = $this->garden();
        $global = $this->publish('fabio', 'global', ['title' => 'Encontro de origem global', 'mandatory' => '1']);
        $regional = $this->publish('renata', 'region:'.$classroom->region_id, ['title' => 'Encontro de origem regional']);
        $unit = $this->publish('dora', 'unit:'.$classroom->local_unit_id, ['title' => 'Encontro de origem no núcleo']);
        $class = $this->publish('ana', 'classroom:'.$classroom->id, ['title' => 'Encontro de origem na turma']);
        $neighbor = $this->publish('renata', 'classroom:'.$this->bridge()->id, ['title' => 'Encontro do núcleo vizinho']);

        $this->assertDatabaseCount('calendar_events', 5);
        $this->staff('renata');
        $this->get(route('calendar.index'))->assertOk()->assertSee($global->title)->assertSee($regional->title)
            ->assertSee($unit->title)->assertSee($class->title)->assertSee($neighbor->title);
        $this->get(route('calendar.index', ['calendar' => $unit->scope_key, 'day' => '2026-12-15', 'view' => 'yearly']))
            ->assertOk()->assertSee($class->title)->assertDontSee($neighbor->title);
        $this->get($this->eventUrl($neighbor, ['calendar' => $unit->scope_key]))->assertNotFound();
        $regular = $this->get(route('calendar.index', ['calendar' => $class->scope_key]))->assertOk()
            ->assertSee($global->title)->assertSee($regional->title)->assertSee($unit->title)->assertSee($class->title);
        $this->assertEqualsCanonicalizing([$global->id, $regional->id, $unit->id, $class->id], $regular->viewData('events')->flatten(1)->pluck('event_id')->all());

        $this->staff('fabio');
        $this->get(route('calendar.index', ['day' => '2026-12-15']))->assertOk()->assertSee($regional->title)
            ->assertSee($unit->title)->assertSee($class->title)->assertSee($neighbor->title);
        $this->get($this->eventUrl($class, ['calendar' => 'global']))->assertOk()->assertSee($class->title);
        $this->get(route('calendar.publications.show', $class->public_id))->assertNotFound();

        $this->family('lia');
        $this->get(route('calendar.index', ['day' => '2026-12-15']))->assertOk()->assertSee($class->title)->assertSee($global->title)
            ->assertDontSee($neighbor->title)->assertDontSee('Novo evento nesta data');
        $this->get($this->eventUrl($global))->assertOk()->assertSee('Obrigatório')->assertSee('Agenda global');
        $this->family('lucas');
        $this->get(route('calendar.index'))->assertOk()->assertSee($global->title)->assertSee($regional->title)->assertDontSee($unit->title)->assertDontSee($class->title);
        $this->get($this->eventUrl($class))->assertNotFound();

        $otherRegion = Region::where('code', 'DEMO-HORIZONTE')->sole();
        $director = $this->assignment('renata')->replicate();
        $director->forceFill(['region_id' => $otherRegion->id])->save();
        $this->enter($director->user, 'assignment', $director->id);
        $this->get(route('calendar.index'))->assertOk()->assertSee($global->title)->assertDontSee($regional->title)->assertDontSee($class->title);
        $this->get($this->eventUrl($regional))->assertNotFound();
        $this->assertDatabaseCount('calendar_events', 5);
    }

    public function test_agenda_permissions_bound_origins_and_preserve_filters_between_screens(): void
    {
        $teacher = $this->staff('ana');
        $filters = ['region' => $teacher->region_id, 'month' => '2027-01', 'calendar' => 'classroom:'.$teacher->classroom_id];
        $this->get(route('calendar.index', $filters))->assertOk()->assertSee('Novo evento')->assertDontSee('Dados do evento')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get(route('calendar.create', $filters))->assertOk()->assertSee('Dados do evento')->assertSee(route('calendar.index', $filters));
        foreach (['global', 'region:'.$teacher->region_id, 'unit:'.$teacher->local_unit_id, 'classroom:'.$this->bridge()->id] as $outside) {
            $this->post(route('calendar.store'), $this->fields($outside))->assertNotFound();
            $this->get(route('calendar.index', ['calendar' => $outside]))->assertNotFound();
        }
        $this->staff('fabio');
        $this->get(route('structure.classrooms', ['region' => $teacher->region_id]))->assertOk()
            ->assertSee('href="'.route('calendar.index').'"', false)
            ->assertDontSee('href="'.route('calendar.index', ['region' => $teacher->region_id]).'"', false);
        $this->post(route('calendar.store'), $this->fields('region:'.$teacher->region_id))->assertNotFound();
        $this->family('lia');
        $this->get(route('calendar.create'))->assertForbidden();
        $this->post(route('calendar.store'), $this->fields('classroom:'.$teacher->classroom_id))->assertForbidden();
        $this->assertDatabaseCount('calendar_events', 0);
    }

    public function test_secretary_selects_recipients_and_can_only_publish_from_the_assigned_unit(): void
    {
        $secretary = $this->staff('eva');
        $classroom = $this->garden();
        $neighbor = $this->bridge();
        $unit = 'unit:'.$secretary->local_unit_id;
        $filters = ['region' => $secretary->region_id, 'month' => '2027-02', 'calendar' => 'classroom:'.$classroom->id,
            'view' => 'monthly', 'day' => '2027-02-23', 'holidays' => '0'];
        $form = route('calendar.create', $filters);
        $this->get(route('calendar.index', $filters))->assertOk()->assertSee('Novo evento nesta data')->assertSee($form);
        $this->get($form)->assertOk()->assertSee('Grupos que receberão')->assertSee('Todo o núcleo')
            ->assertSee($classroom->name)->assertDontSee($neighbor->name)
            ->assertSee(route('calendar.index', $filters).'#agenda-dia')
            ->assertSee('2027-02-23T09:00')->assertViewHas('fields', fn (array $fields) => $fields['origin_scope'] === $unit
                && $fields['recipient_classroom_ids'] === [(string) $classroom->id]);
        $store = route('calendar.store');
        $this->post($store, $this->fields($unit))->assertSessionHasErrors('recipient_scope');
        $this->post($store, $this->fields($unit, ['recipient_scope' => 'classrooms']))->assertSessionHasErrors('recipient_classroom_ids');
        foreach (['global', 'region:'.$secretary->region_id, 'unit:'.$neighbor->local_unit_id] as $outside) {
            $this->post($store, $this->fields($outside, ['recipient_scope' => 'unit']))->assertNotFound();
        }
        $this->post($store, $this->fields($unit, ['recipient_scope' => 'classrooms',
            'recipient_classroom_ids' => [$classroom->id, $neighbor->id]]))->assertSessionHasErrors('recipient_classroom_ids');
        $this->assertDatabaseCount('calendar_events', 0);

        $event = $this->publish('eva', $unit, ['recipient_scope' => 'unit', 'audience' => 'staff']);
        $this->assertSame($secretary->local_unit_id, $event->local_unit_id);
        $this->assertDatabaseCount('calendar_event_classrooms', 0);
        $this->staff('ana');
        $this->get($this->eventUrl($event))->assertOk();
        $this->family('lia');
        $this->get($this->eventUrl($event))->assertNotFound();
    }

    public function test_selected_classes_share_one_event_and_keep_the_same_audience_through_approval_and_cancellation(): void
    {
        $first = $this->garden();
        $second = Classroom::where('local_unit_id', $first->local_unit_id)->whereKeyNot($first->id)->sole();
        $omitted = $second->replicate();
        $omitted->fill(['name' => 'Turma fora do evento fictício', 'code' => 'SEM-CONVITE'])->save();
        $director = $this->assignment('dora');
        $this->configure($director);
        $secretary = $this->staff('eva');
        $fields = $this->fields('unit:'.$secretary->local_unit_id, ['recipient_scope' => 'classrooms',
            'recipient_classroom_ids' => [$first->id, $second->id]]);
        $store = route('calendar.store');
        $this->post($store, $fields)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($store, ['recipient_classroom_ids' => [$second->id, $first->id]] + $fields)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($store, ['recipient_classroom_ids' => [$first->id, $omitted->id]] + $fields)->assertStatus(409);
        $event = CalendarEvent::sole();
        $date = $event->occurrences()->sole();
        $this->assertSame(CalendarStatus::Pending, $event->status);
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $event->recipientClassrooms->modelKeys());
        $this->get(route('calendar.publications.show', $event->public_id))->assertOk()->assertSee($second->name);
        $this->post($this->reviewUrl($event), ['decision' => 'approve'])->assertForbidden();
        $this->family('lia');
        $this->get($this->eventUrl($event))->assertNotFound();

        $this->staff('dora');
        $this->get($this->reviewUrl($event, post: false))->assertOk()->assertSee($second->name)->assertDontSee($omitted->name);
        $this->post($this->reviewUrl($event), ['decision' => 'approve'])->assertRedirect();
        $this->get($this->eventUrl($event, ['calendar' => 'classroom:'.$second->id]))->assertOk();
        $this->get($this->eventUrl($event, ['calendar' => 'classroom:'.$omitted->id]))->assertNotFound();

        $lucas = $this->family('lucas');
        $membership = ClassroomPersonLink::where('person_id', $lucas->dependent_person_id);
        $membership->update(['classroom_id' => $second->id]);
        $this->get($this->occurrenceUrl($date))->assertOk();
        $membership->update(['classroom_id' => $omitted->id]);
        $this->get($this->occurrenceUrl($date))->assertNotFound();
        $this->get(route('calendar.index', ['day' => '2026-12-15', 'holidays' => '0']))->assertOk()->assertDontSee($event->title);
        $this->assertFalse(app(RegistrationAccess::class)->classrooms($event, $lucas)->exists());

        $teacher = $this->staff('ana');
        $assistant = $this->assignment('gabi');
        $assistant->update(['classroom_id' => $omitted->id]);
        $eligible = app(StaffOccurrenceAccess::class)->assignmentsAtOccurrence($date)->pluck('id')->all();
        $this->assertContains($teacher->id, $eligible);
        $this->assertNotContains($assistant->id, $eligible);
        $this->staff('gabi');
        $this->get($this->eventUrl($event))->assertNotFound();

        $this->staff('eva');
        $this->post($this->occurrenceUrl($date, 'cancel.store'), $this->cancelFields($date))->assertRedirect()->assertSessionHasNoErrors();
        $notice = Announcement::sole();
        $version = $notice->currentVersion;
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $version->targets()->pluck('classroom_id')->all());
        $noticeUrl = route('announcements.show', ['announcement' => $notice->public_id, 'version' => $version->number]);
        $this->family('lucas');
        $this->get($noticeUrl)->assertNotFound();
        $this->family('lia');
        $this->get($noticeUrl)->assertOk();
        $this->get($this->occurrenceUrl($date))->assertOk()->assertSee('Cancelado');
    }

    public function test_period_modes_and_selected_day_cover_year_boundaries_and_keep_the_create_flow(): void
    {
        $event = $this->publish('renata', 'region:'.$this->garden()->region_id, ['title' => 'Encontro da virada',
            'starts_at' => '2026-12-31T23:00', 'ends_at' => '2027-01-02T00:00']);
        $this->staff('fabio');
        $filters = ['month' => '2026-12', 'calendar' => 'global'];
        $monthly = $this->get(route('calendar.index', $filters))->assertOk()->assertSee($event->title)
            ->assertSee('id="agenda-mes-2026-12"', false)->assertDontSee('id="agenda-mes-2027-01"', false);
        $this->assertCount(1, $monthly->viewData('period')->months());

        $quarterFilters = $filters + ['view' => 'quarterly'];
        $quarter = $this->get(route('calendar.index', $quarterFilters))->assertOk()
            ->assertSeeInOrder(['id="agenda-mes-2026-11"', 'id="agenda-mes-2026-12"', 'id="agenda-mes-2027-01"'], false)
            ->assertSee('id="agenda-data-2026-11-30"', false);
        $this->assertCount(3, $quarter->viewData('period')->months());
        $this->assertSame(1, $quarter->viewData('dayCounts')['2026-12-31']);
        $this->assertSame(1, $quarter->viewData('dayCounts')['2027-01-01']);
        $this->assertSame(0, $quarter->viewData('dayCounts')['2027-01-02']);

        $year = $this->get(route('calendar.index', $filters + ['view' => 'yearly']))->assertOk()
            ->assertSee('id="agenda-mes-2026-01"', false)->assertSee('id="agenda-mes-2026-12"', false)
            ->assertDontSee('id="agenda-mes-2027-01"', false);
        $this->assertCount(12, $year->viewData('period')->months());

        $occupied = $quarterFilters + ['day' => '2027-01-01'];
        $this->get(route('calendar.index', $occupied))->assertOk()->assertSee($event->title)->assertSee('Novo evento nesta data');
        $this->get($this->eventUrl($event, $occupied))->assertOk()->assertSee(route('calendar.index', $occupied).'#agenda-dia');

        $empty = $quarterFilters + ['day' => '2026-11-30'];
        $this->get(route('calendar.index', $empty))->assertOk()->assertSee('Nenhum evento nesta data.')->assertDontSee($event->title)
            ->assertSee(route('calendar.create', $empty));
        $this->get(route('calendar.create', $empty))->assertOk()->assertSee(route('calendar.index', $empty).'#agenda-dia')
            ->assertSeeInOrder(['name="starts_at"', 'value="2026-11-30T09:00"', 'name="ends_at"', 'value="2026-11-30T10:00"'], false);
        $fields = $this->fields('global', ['starts_at' => '2026-11-30T09:00', 'ends_at' => '2026-11-30T10:00']);
        $this->post(route('calendar.store', $empty), $fields)
            ->assertRedirect(route('calendar.publications.show', ['event' => $fields['request_key']] + $empty));
        $this->get(route('calendar.index', $empty))->assertOk()->assertSee($fields['title']);
    }

    public function test_direct_links_respect_audience_and_current_family_membership(): void
    {
        $classroom = $this->garden();
        $forFamilies = $this->publish('ana', 'classroom:'.$classroom->id, ['title' => 'Orientação às famílias', 'audience' => 'families']);
        $staffOnly = $this->publish('ana', 'classroom:'.$classroom->id, ['title' => 'Reunião da equipe', 'audience' => 'staff']);
        $this->get(route('calendar.publications.show', $forFamilies->public_id))->assertOk()->assertSee($forFamilies->title);
        $this->staff('gabi');
        $this->get($this->eventUrl($staffOnly))->assertOk()->assertSee($staffOnly->title);
        $this->get($this->eventUrl($forFamilies))->assertNotFound();
        $this->get(route('calendar.index'))->assertOk()->assertSee($staffOnly->title)->assertDontSee($forFamilies->title);
        $this->staff('fabio');
        $this->get(route('calendar.index', ['day' => '2026-12-15', 'view' => 'yearly']))->assertOk()
            ->assertSee($staffOnly->title)->assertDontSee($forFamilies->title);
        $this->get($this->eventUrl($forFamilies))->assertNotFound();
        $link = $this->family('lia');
        $this->get($this->eventUrl($staffOnly))->assertNotFound();
        $this->get($this->eventUrl($forFamilies))->assertOk();
        ClassroomPersonLink::where('person_id', $link->dependent_person_id)->where('classroom_id', $classroom->id)->update(['ends_at' => now()]);
        $this->get(route('calendar.index'))->assertOk()->assertSee('Nenhuma turma vigente neste contexto.')->assertDontSee($forFamilies->title);
        $this->get($this->eventUrl($forFamilies))->assertNotFound();
    }

    public function test_repeated_submissions_preserve_the_canonical_event_and_its_audit(): void
    {
        $teacher = $this->staff('ana');
        $fields = $this->fields('classroom:'.$teacher->classroom_id);
        $this->post(route('calendar.store'), $fields)->assertRedirect();
        $event = CalendarEvent::sole();
        $this->travel(2)->minutes();
        $this->post(route('calendar.store'), $fields)->assertRedirect();
        $this->post(route('calendar.store'), ['title' => 'Outro título fictício'] + $fields)->assertStatus(409);
        $this->assertDatabaseCount('calendar_events', 1);
        $this->assertTrue($event->published_at->equalTo($event->fresh()->published_at));
        $this->assertSame(1, DB::table('audit_events')->where([
            'action' => AuditAction::CalendarEventSubmitted->value, 'actor_id' => $teacher->user_id,
            'resource_id' => $event->id, 'classroom_id' => $teacher->classroom_id, 'result' => 'succeeded',
        ])->count());
    }

    public function test_origin_and_viewer_timezones_control_the_display_and_month_boundary(): void
    {
        $event = $this->publish('fabio', 'global', ['timezone' => 'America/Manaus',
            'starts_at' => '2026-12-31T23:30', 'ends_at' => '2027-01-01T00:30']);
        $this->assertSame('2027-01-01T03:30:00+00:00', $event->starts_at->utc()->toIso8601String());
        $this->staff('renata');
        $this->get(route('calendar.index', ['month' => '2026-12']))->assertOk()->assertDontSee($event->title);
        $this->get(route('calendar.index', ['month' => '2027-01']))->assertOk()->assertSee($event->title)->assertSee('01/01/2027 às 00:30');
        $this->get($this->eventUrl($event))->assertOk()->assertSee('Horário de origem em America/Manaus')
            ->assertSee('31/12/2026 23:30')->assertSee('01/01/2027 às 00:30');
        $overnight = $this->publish('renata', 'region:'.$this->garden()->region_id, ['title' => 'Evento entre dois meses',
            'starts_at' => '2026-12-31T23:30', 'ends_at' => '2027-01-01T00:30']);
        $this->get(route('calendar.index', ['month' => '2026-12']))->assertOk()->assertSee($overnight->title);
        $this->get(route('calendar.index', ['month' => '2027-01']))->assertOk()->assertSee($overnight->title);
    }

    public function test_invalid_ranges_and_nonexistent_or_ambiguous_local_times_are_rejected(): void
    {
        $this->staff('fabio');
        $this->post(route('calendar.store'), $this->fields('global', ['ends_at' => '2026-12-15T08:30']))->assertSessionHasErrors('ends_at');
        $this->post(route('calendar.store'), $this->fields('global', ['timezone' => 'Fuso/invalido']))->assertSessionHasErrors('timezone');
        $this->post(route('calendar.store'), $this->fields('global', ['timezone' => 'America/New_York',
            'starts_at' => '2026-03-08T02:30', 'ends_at' => '2026-03-08T04:00']))->assertSessionHasErrors('starts_at');
        $this->post(route('calendar.store'), $this->fields('global', ['timezone' => 'America/New_York',
            'starts_at' => '2026-11-01T01:30', 'ends_at' => '2026-11-01T04:00']))->assertSessionHasErrors('starts_at');
        $this->getJson(route('calendar.index', ['month' => '2026-13']))->assertUnprocessable()->assertJsonValidationErrors('month');
        $this->getJson(route('calendar.index', ['view' => 'week', 'day' => '2026-02-30']))
            ->assertUnprocessable()->assertJsonValidationErrors(['view', 'day']);
        $this->assertDatabaseCount('calendar_events', 0);
    }

    public function test_local_orientation_is_isolated_and_never_changes_the_original_event(): void
    {
        $global = $this->publish('fabio', 'global');
        $local = $this->publish('dora', 'unit:'.$this->garden()->local_unit_id, ['title' => 'Atividade de origem local']);
        $fields = ['request_key' => (string) Str::uuid(), 'body' => 'Ponto de encontro do Jardim na recepção.'];
        $url = route('calendar.complements.store', $global->public_id);
        $this->get(route('calendar.complements.index'))->assertOk()->assertSee($global->title)->assertDontSee($local->title);
        $this->post($url, $fields)->assertRedirect();
        $this->post($url, $fields)->assertRedirect();
        $this->post(route('calendar.complements.store', $local->public_id), $fields)->assertNotFound();
        $this->assertDatabaseCount('calendar_complements', 1);
        $this->assertDatabaseCount('calendar_events', 2);
        $this->assertSame($global->body, $global->fresh()->body);
        $this->assertSame($global->starts_at->timestamp, $global->fresh()->starts_at->timestamp);

        $this->family('lia');
        $this->get($this->eventUrl($global))->assertOk()->assertSee($fields['body'])->assertSee($global->body);
        $this->family('lucas');
        $this->get($this->eventUrl($global))->assertOk()->assertDontSee($fields['body']);
        $this->get($this->eventUrl($global, ['calendar' => 'unit:'.$this->garden()->local_unit_id]))->assertNotFound();
        $this->post($url, ['request_key' => (string) Str::uuid(), 'body' => 'Complemento indevido'])->assertForbidden();
    }

    public function test_pastoral_configuration_requires_designation_and_a_pending_event_needs_an_explicit_decision(): void
    {
        $reviewer = $this->assignment('dora');
        $this->staff('renata');
        $config = route('calendar.pastoral.update', $reviewer->local_unit_id);
        $this->post($config, ['requires_approval' => '1'])->assertSessionHasErrors('approver_assignment_id');
        $this->post($config, ['requires_approval' => '1', 'approver_assignment_id' => $this->assignment('ana')->id])
            ->assertSessionHasErrors('approver_assignment_id');
        $outsideRegion = Region::where('code', 'DEMO-HORIZONTE')->sole();
        $this->get(route('calendar.pastoral.edit', $outsideRegion->localUnits()->firstOrFail()->id))->assertNotFound();
        $this->configure($reviewer);
        $event = $this->publish('ana', 'classroom:'.$this->garden()->id);
        $this->assertSame(CalendarStatus::Pending, $event->status);
        $this->get(route('calendar.publications.show', $event->public_id))->assertOk()->assertSee('Aguardando aprovação pastoral');
        $this->get($this->eventUrl($event))->assertNotFound();
        $this->post($this->reviewUrl($event), ['decision' => 'approve'])->assertForbidden();

        $this->staff('fabio');
        $this->get(route('calendar.index', ['day' => '2026-12-15']))->assertOk()->assertDontSee($event->title);
        $this->get($this->eventUrl($event))->assertNotFound();
        $this->staff('renata');
        $this->get($this->reviewUrl($event, false))->assertForbidden();
        $this->staff('dora');
        $this->get(route('calendar.pastoral.index'))->assertOk()->assertSee($event->title);
        $this->get($this->reviewUrl($event, false))->assertOk()->assertSee('Aprovar publicação');
        $this->post($this->reviewUrl($event), ['decision' => 'approve'])->assertRedirect();
        $this->post($this->reviewUrl($event), ['decision' => 'approve'])->assertRedirect();
        $this->post($this->reviewUrl($event), ['decision' => 'reject'])->assertStatus(409);
        $this->assertSame(CalendarStatus::Published, $event->fresh()->status);
        $this->assertSame($reviewer->id, $event->fresh()->review_assignment_id);
        $this->assertSame(1, DB::table('audit_events')->where([
            'action' => AuditAction::CalendarEventApproved->value, 'actor_id' => $reviewer->user_id, 'result' => 'succeeded',
        ])->count());
        $this->family('lia');
        $this->get($this->eventUrl($event))->assertOk()->assertSee($event->title);
    }

    public function test_pending_and_rejected_complements_preserve_the_last_approved_local_version(): void
    {
        $event = $this->publish('fabio', 'global');
        $reviewer = $this->staff('dora');
        $url = route('calendar.complements.store', $event->public_id);
        $first = ['request_key' => (string) Str::uuid(), 'body' => 'Primeira orientação fictícia do Jardim.'];
        $this->post($url, $first)->assertRedirect();
        $this->configure($reviewer);
        $this->staff('dora');
        $second = ['request_key' => (string) Str::uuid(), 'body' => 'Segunda orientação para análise.'];
        $this->post($url, $second)->assertRedirect();
        $this->post($url, $second)->assertRedirect();
        $pending = $event->complements()->where('version', 2)->sole();
        $this->assertSame(CalendarStatus::Pending, $pending->status);
        $this->post($url, ['request_key' => (string) Str::uuid(), 'body' => 'Terceira orientação simultânea.'])->assertStatus(409);
        $this->family('lia');
        $this->get($this->eventUrl($event))->assertOk()->assertSee($first['body'])->assertDontSee($second['body']);
        $this->staff('dora');
        $this->post($this->reviewUrl($pending), ['decision' => 'reject'])->assertRedirect();
        $this->assertSame(CalendarStatus::Rejected, $pending->fresh()->status);
        $third = ['request_key' => (string) Str::uuid(), 'body' => 'Orientação vigente após nova análise.'];
        $this->post($url, $third)->assertRedirect();
        $approved = $event->complements()->where('version', 3)->sole();
        $this->post($this->reviewUrl($approved), ['decision' => 'approve'])->assertRedirect();
        $this->family('lia');
        $this->get($this->eventUrl($event))->assertOk()->assertSee($third['body'])->assertDontSee($first['body'])->assertDontSee($second['body']);
    }

    public function test_disabling_the_requirement_keeps_pending_items_and_reassignment_changes_who_can_decide(): void
    {
        $original = $this->assignment('dora');
        $this->configure($original);
        $pending = $this->publish('dora', 'unit:'.$original->local_unit_id);
        $replacement = $original->replicate();
        $replacement->forceFill(['user_id' => $this->assignment('eva')->user_id])->save();
        $this->configure($replacement, required: false);
        $this->assertFalse(CalendarSetting::findOrFail($original->local_unit_id)->requires_approval);
        $this->assertSame(CalendarStatus::Pending, $pending->fresh()->status);
        $this->staff('dora');
        $this->post($this->reviewUrl($pending), ['decision' => 'approve'])->assertForbidden();
        $new = $this->publish('dora', 'unit:'.$original->local_unit_id, ['title' => 'Evento com publicação direta']);
        $this->assertSame(CalendarStatus::Published, $new->status);
        $this->enter($replacement->user, 'assignment', $replacement->id);
        $this->post($this->reviewUrl($pending), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame($replacement->id, $pending->fresh()->review_assignment_id);
    }

    public function test_database_rejects_an_orientation_claiming_a_global_scope_for_a_turma_event(): void
    {
        $event = $this->publish('ana', 'classroom:'.$this->garden()->id);
        $actor = $this->staff('dora');
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23503');
        $event->complements()->create([
            'public_id' => (string) Str::uuid(), 'request_fingerprint' => hash('sha256', 'registro fictício'), 'event_scope_key' => 'global',
            'author_id' => $actor->user_id, 'assignment_id' => $actor->id, 'region_id' => $actor->region_id,
            'local_unit_id' => $actor->local_unit_id, 'version' => 1, 'body' => 'Orientação fictícia inválida.',
            'status' => CalendarStatus::Published, 'submitted_at' => now(), 'published_at' => now(),
        ]);
    }

    private function recurring(array $overrides = []): CalendarEvent
    {
        return $this->publish('ana', 'classroom:'.$this->garden()->id, $overrides + ['frequency' => 'weekly', 'occurrence_count' => 5]);
    }

    private function occurrenceUrl(CalendarOccurrence $date, string $action = 'show', array $filters = []): string
    {
        return route('calendar.occurrences.'.$action, ['event' => $date->event->public_id, 'occurrence' => $date->public_id] + $filters);
    }

    private function editFields(CalendarOccurrence $date, array $overrides = []): array
    {
        return $overrides + ['request_key' => (string) Str::uuid(), 'revision' => $date->revision_id ?? 0, 'scope' => 'one',
            'title' => 'Encontro com nova programação', 'location' => null, 'body' => null,
            'starts_at' => $date->starts_at->setTimezone($date->event->timezone)->format('Y-m-d\TH:i'),
            'ends_at' => $date->ends_at->setTimezone($date->event->timezone)->format('Y-m-d\TH:i')];
    }

    private function cancelFields(CalendarOccurrence $date): array
    {
        return ['request_key' => (string) Str::uuid(), 'revision' => $date->revision_id ?? 0, 'reason' => 'O salão terá manutenção nesta data.'];
    }

    public function test_weekly_series_keeps_the_local_hour_through_dst_and_is_created_once(): void
    {
        $teacher = $this->staff('ana');
        $fields = $this->fields('classroom:'.$teacher->classroom_id, ['timezone' => 'America/New_York', 'frequency' => 'weekly',
            'occurrence_count' => 3, 'starts_at' => '2027-03-07T09:00', 'ends_at' => '2027-03-07T10:30']);
        $this->post(route('calendar.store'), $fields)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('calendar.store'), $fields)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('calendar.store'), ['occurrence_count' => 4] + $fields)->assertStatus(409);
        $event = CalendarEvent::sole();
        $dates = $event->occurrences()->orderBy('position')->get();
        $this->assertDatabaseCount('calendar_series', 1);
        $this->assertSame([1, 2, 3], $dates->pluck('position')->all());
        $this->assertSame(['2027-03-07 14:00', '2027-03-14 13:00', '2027-03-21 13:00'],
            $dates->map(fn ($date) => $date->starts_at->utc()->format('Y-m-d H:i'))->all());
        $this->family('lia');
        $this->get(route('calendar.index', ['month' => '2027-03']))->assertOk()->assertSee('Toda semana')
            ->assertSee('07/03/2027 às 11:00')->assertSee('14/03/2027 às 10:00')->assertSee('21/03/2027 às 10:00');
        $this->get($this->occurrenceUrl($dates[1]))->assertOk()->assertSee('14/03/2027 09:00')->assertSee('14/03/2027 10:30');
    }

    public function test_monthly_series_uses_the_last_valid_day_then_returns_to_the_original_day(): void
    {
        $event = $this->publish('fabio', 'global', ['frequency' => 'monthly', 'occurrence_count' => 3,
            'starts_at' => '2027-01-31T23:00', 'ends_at' => '2027-02-01T01:00']);
        $dates = $event->occurrences()->orderBy('position')->get();
        $this->assertSame(['31/01 23:00', '28/02 23:00', '31/03 23:00'],
            $dates->map(fn ($date) => $date->starts_at->setTimezone($event->timezone)->format('d/m H:i'))->all());
        $this->assertSame(['01/02 01:00', '01/03 01:00', '01/04 01:00'],
            $dates->map(fn ($date) => $date->ends_at->setTimezone($event->timezone)->format('d/m H:i'))->all());
        $this->staff('dora');
        $this->get(route('calendar.complements.index', ['month' => '2027-03']))->assertOk()
            ->assertSee($event->title)->assertSee('28/02/2027 às 23:00');
    }

    public function test_invalid_recurrence_fails_without_leaving_partial_dates(): void
    {
        $this->staff('fabio');
        $url = route('calendar.store');
        $fields = $this->fields('global', ['frequency' => 'weekly']);
        $this->post($url, $fields)->assertSessionHasErrors('occurrence_count');
        $this->post($url, ['occurrence_count' => 157] + $fields)->assertSessionHasErrors('occurrence_count');
        $this->post($url, ['occurrence_count' => 2, 'ends_at' => '2026-12-25T10:00'] + $fields)->assertSessionHasErrors('starts_at');
        $this->post($url, ['occurrence_count' => 2, 'timezone' => 'America/New_York',
            'starts_at' => '2027-03-07T02:30', 'ends_at' => '2027-03-07T04:00'] + $fields)->assertSessionHasErrors('starts_at');
        $this->assertDatabaseCount('calendar_events', 0);
        $this->assertDatabaseCount('calendar_series', 0);
        $this->assertDatabaseCount('calendar_occurrences', 0);
    }

    public function test_editing_one_following_and_all_future_dates_preserves_history_and_cancelled_dates(): void
    {
        $event = $this->recurring();
        [$first, $second, $third, $fourth, $fifth] = $event->occurrences()->orderBy('position')->get()->all();
        $filters = ['region' => $event->region_id, 'month' => '2026-12', 'calendar' => $event->scope_key];
        $form = $this->get($this->occurrenceUrl($second, 'edit', $filters))->assertOk()->assertSee('Somente esta data')
            ->assertSee('Desta data em diante')->assertSee('Toda a série');
        $this->assertEquals($filters, $form->viewData('filters'));
        $form->assertSee(route('calendar.publications.show', ['event' => $event->public_id] + $form->viewData('filters')));
        $only = $this->editFields($second, ['starts_at' => '2026-12-23T11:00', 'ends_at' => '2026-12-23T12:00']);
        $this->post($this->occurrenceUrl($second, 'update'), $only)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($this->occurrenceUrl($second, 'update'), $only)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($second->fresh()->location());
        $this->assertNull($second->fresh()->body());
        $this->assertSame($first->starts_at->timestamp, $first->fresh()->starts_at->timestamp);
        $this->assertSame($third->starts_at->timestamp, $third->fresh()->starts_at->timestamp);
        $following = $this->editFields($third, ['scope' => 'following', 'starts_at' => '2026-12-30T08:00', 'ends_at' => '2026-12-30T09:00']);
        $this->post($this->occurrenceUrl($third, 'update'), $following)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2026-12-23 14:00', $second->fresh()->starts_at->utc()->format('Y-m-d H:i'));
        $this->assertSame('2027-01-06 11:00', $fourth->fresh()->starts_at->utc()->format('Y-m-d H:i'));
        $fourth = $fourth->fresh();
        $this->post($this->occurrenceUrl($fourth, 'cancel.store'), $this->cancelFields($fourth))->assertRedirect()->assertSessionHasNoErrors();

        $this->travelTo(Carbon::parse('2026-12-16T08:00:00-03:00'));
        $all = $this->editFields($fifth->fresh(), ['scope' => 'series', 'title' => 'Programação da série atualizada',
            'starts_at' => '2027-01-13T11:00', 'ends_at' => '2027-01-13T12:00']);
        $this->post($this->occurrenceUrl($fifth, 'update'), $all)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([$event->title, $all['title'], $all['title'], $following['title'], $all['title']],
            $event->occurrences()->orderBy('position')->get()->map->title()->all());
        $this->assertSame($fourth->starts_at->timestamp, $fourth->fresh()->starts_at->timestamp);
        $this->assertTrue($fourth->fresh()->isCancelled());
        $this->assertSame('2027-01-13 14:00', $fifth->fresh()->starts_at->utc()->format('Y-m-d H:i'));
        $this->assertDatabaseCount('calendar_occurrence_changes', 4);
        $this->assertDatabaseCount('calendar_events', 1);
    }

    public function test_cancellation_only_closes_the_selected_date_and_sends_a_scoped_notice_with_acknowledgement(): void
    {
        $event = $this->recurring(['audience' => 'families', 'occurrence_count' => 3]);
        [$first, $second, $third] = $event->occurrences()->orderBy('position')->get()->all();
        $this->get($this->occurrenceUrl($second, 'cancel'))->assertOk()->assertSee('Cancelar somente esta data');
        $fields = $this->cancelFields($second);
        $cancelUrl = $this->occurrenceUrl($second, 'cancel.store');
        $this->post($cancelUrl, $fields)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($cancelUrl, $fields)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($cancelUrl, ['reason' => 'Outra mensagem'] + $fields)->assertStatus(409);
        $this->assertDatabaseCount('calendar_occurrence_changes', 1);
        $this->assertTrue($first->fresh()->acceptsRegistration());
        $this->assertFalse($second->fresh()->acceptsRegistration());
        $this->assertFalse($second->fresh()->allowsAttendance());
        $this->assertTrue($third->fresh()->allowsAttendance());
        $notice = Announcement::sole();
        $version = $notice->currentVersion;
        $this->assertSame($second->fresh()->cancellation_id, $notice->calendar_cancellation_id);
        $this->assertSame($event->scope_key, $version->targets()->sole()->scope_key);
        $this->assertNotNull($version->dispatch->processed_at);
        $this->assertTrue($version->requires_acknowledgement);
        $noticeUrl = route('announcements.show', ['announcement' => $notice->public_id, 'version' => $version->number]);
        $this->get(route('announcements.revise', $notice->public_id))->assertNotFound();

        $link = $this->family('lia');
        $child = $link->dependent_person_id;
        $this->get(route('announcements.notifications'))->assertOk()->assertSee($version->title);
        $this->get($noticeUrl)->assertOk()->assertSee('Um responsável habilitado para confirmar a ciência');
        $link->update(['can_confirm' => true]);
        $this->get($noticeUrl)->assertOk()->assertSee($fields['reason'])->assertSee('Ver data na agenda')->assertSee('Estou ciente');
        $obligation = $version->obligations()->where('dependent_person_id', $child)->sole();
        $this->post(route('announcements.acknowledgements.confirm', [
            'announcement' => $notice->public_id, 'version' => $version->number, 'obligation' => $obligation->id,
        ]))->assertRedirect();
        $this->assertSame(1, $obligation->receipts()->count());
        $this->get(route('calendar.index'))->assertOk()->assertSee('Cancelado')->assertSee('29/12/2026 às 09:00');
        $this->get($this->occurrenceUrl($second))->assertOk()->assertSee('chamada está bloqueada')->assertSee($fields['reason']);
        $this->get($this->occurrenceUrl($third))->assertOk()->assertDontSee($fields['reason']);
        $this->family('lucas');
        $this->get($noticeUrl)->assertNotFound();
        $this->get($this->occurrenceUrl($second))->assertNotFound();
    }

    public function test_global_cancellation_notifies_each_regional_audience_for_the_same_date(): void
    {
        $regional = $this->assignment('renata');
        $other = $regional->replicate();
        $other->forceFill(['region_id' => Region::where('code', 'DEMO-HORIZONTE')->sole()->id])->save();
        $event = $this->publish('fabio', 'global', ['frequency' => 'biweekly', 'occurrence_count' => 2, 'audience' => 'staff']);
        $date = $event->occurrences()->where('position', 2)->sole();
        $this->assertSame('29/12/2026', $date->starts_at->setTimezone($event->timezone)->format('d/m/Y'));
        $this->post($this->occurrenceUrl($date, 'cancel.store'), $this->cancelFields($date))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([$regional->region_id, $other->region_id], Announcement::pluck('region_id')->all());
        foreach ([$regional, $other] as $assignment) {
            $this->enter($assignment->user, 'assignment', $assignment->id);
            $notice = Announcement::where('region_id', $assignment->region_id)->sole();
            $this->assertSame($date->fresh()->cancellation_id, $notice->calendar_cancellation_id);
            $this->assertSame(1, $notice->currentVersion->deliveries()->where('user_id', $assignment->user_id)->count());
            $this->get(route('announcements.notifications'))->assertOk()->assertSee($notice->currentVersion->title);
            $this->get($this->occurrenceUrl($date))->assertOk()->assertSee('Cancelado');
        }
        $this->family('lia');
        $this->get(route('announcements.notifications'))->assertOk()->assertDontSee('Cancelado:');
    }

    public function test_upcoming_date_edits_require_pastoral_approval_and_cannot_reopen_a_cancelled_date(): void
    {
        $event = $this->recurring();
        $dates = $event->occurrences()->orderBy('position')->get();
        $this->configure($this->assignment('dora'));
        $this->staff('ana');
        $fields = $this->editFields($dates[0], ['scope' => 'series']);
        $this->post($this->occurrenceUrl($dates[0], 'update'), $fields)->assertRedirect()->assertSessionHasNoErrors();
        $pending = $event->occurrenceChanges()->sole();
        $this->assertSame(CalendarStatus::Pending, $pending->status);
        $this->post($this->reviewUrl($pending), ['decision' => 'approve'])->assertForbidden();
        $this->family('lia');
        $this->get($this->occurrenceUrl($dates[0]))->assertOk()->assertSee($event->title)->assertDontSee($fields['title']);
        $this->staff('dora');
        $this->get(route('calendar.pastoral.index', ['kind' => 'alteracao']))->assertOk()->assertSee($fields['title']);
        $this->get($this->reviewUrl($pending, false))->assertOk()->assertSee('5 datas propostas');
        $this->post($this->reviewUrl($pending), ['decision' => 'approve'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(CalendarStatus::Published, $pending->fresh()->status);
        $this->assertSame($fields['title'], $dates[0]->fresh()->title());

        $this->staff('ana');
        $date = $dates[2]->fresh();
        $this->post($this->occurrenceUrl($date, 'update'), $this->editFields($date, ['title' => 'Proposta que ficou desatualizada']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $stale = $event->occurrenceChanges()->where('status', CalendarStatus::Pending)->sole();
        $this->post($this->occurrenceUrl($date, 'cancel.store'), $this->cancelFields($date))->assertRedirect()->assertSessionHasNoErrors();
        $this->staff('dora');
        $this->post($this->reviewUrl($stale), ['decision' => 'approve'])->assertStatus(409);
        $this->post($this->reviewUrl($stale), ['decision' => 'reject'])->assertRedirect();
        $this->assertTrue($date->fresh()->isCancelled());
        $this->assertSame(CalendarStatus::Rejected, $stale->fresh()->status);
    }

    public function test_occurrence_writes_reject_other_authors_mixed_ids_overlaps_and_stale_forms(): void
    {
        $event = $this->recurring(['occurrence_count' => 2]);
        [$date, $sibling] = $event->occurrences()->orderBy('position')->get()->all();
        $other = $this->recurring(['occurrence_count' => 2]);
        $mixed = route('calendar.occurrences.update', ['event' => $other->public_id, 'occurrence' => $date->public_id]);
        $this->post($mixed, $this->editFields($date))->assertNotFound();
        $this->staff('dora');
        $this->post($this->occurrenceUrl($date, 'cancel.store'), $this->cancelFields($date))->assertNotFound();
        $this->family('lia');
        $this->get($this->occurrenceUrl($date, 'edit'))->assertForbidden();
        $this->staff('ana');
        $url = $this->occurrenceUrl($date, 'update');
        $this->post($url, $this->editFields($sibling))->assertSessionHasErrors('starts_at');
        $this->post($url, $this->editFields($date))->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $this->editFields($date, ['title' => 'Formulário desatualizado']))->assertStatus(409);
        $this->assertDatabaseCount('calendar_occurrence_changes', 1);
    }

    public function test_migration_backfills_an_existing_t18_event_and_preserves_its_link(): void
    {
        $event = $this->publish('fabio', 'global');
        $migration = require database_path('migrations/2026_12_09_000013_create_calendar_occurrences.php');
        $registrations = require database_path('migrations/2026_12_09_000014_create_event_registrations.php');
        $attendance = require database_path('migrations/2026_12_09_000015_create_attendance_tables.php');
        $followups = require database_path('migrations/2026_12_09_000016_create_absence_followups.php');
        $meetings = require database_path('migrations/2026_12_10_000017_create_staff_meeting_records.php');
        $materials = require database_path('migrations/2026_12_10_000018_create_material_orders.php');
        $materials->down();
        $meetings->down();
        $followups->down();
        $attendance->down();
        $registrations->down();
        $migration->down();
        $migration->up();
        $registrations->up();
        $attendance->up();
        $followups->up();
        $meetings->up();
        $materials->up();
        $date = $event->occurrences()->sole();
        $this->assertSame(1, $date->position);
        $this->assertTrue($event->starts_at->equalTo($date->starts_at));
        $this->assertTrue($event->ends_at->equalTo($date->ends_at));
        $this->get($this->eventUrl($event))->assertOk()->assertSee($event->title);
    }
}
