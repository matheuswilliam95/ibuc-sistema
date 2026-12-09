<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Calendar\CalendarStatus;
use App\Models\AccessAssignment;
use App\Models\CalendarEvent;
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
            'kind' => $publication instanceof CalendarEvent ? 'evento' : 'orientacao', 'publication' => $publication->public_id,
        ]);
    }

    public function test_each_origin_flows_down_the_hierarchy_using_the_same_event_ids(): void
    {
        $classroom = $this->garden();
        $global = $this->publish('fabio', 'global', ['title' => 'Encontro de origem global', 'mandatory' => '1']);
        $regional = $this->publish('renata', 'region:'.$classroom->region_id, ['title' => 'Encontro de origem regional']);
        $unit = $this->publish('dora', 'unit:'.$classroom->local_unit_id, ['title' => 'Encontro de origem no núcleo']);
        $class = $this->publish('ana', 'classroom:'.$classroom->id, ['title' => 'Encontro de origem na turma']);

        $this->assertDatabaseCount('calendar_events', 4);
        $this->staff('renata');
        $this->get(route('calendar.index'))->assertOk()->assertSee($global->title)->assertSee($regional->title)
            ->assertDontSee($unit->title)->assertDontSee($class->title);
        $regular = $this->get(route('calendar.index', ['calendar' => $class->scope_key]))->assertOk()
            ->assertSee($global->title)->assertSee($regional->title)->assertSee($unit->title)->assertSee($class->title);
        $this->assertEqualsCanonicalizing([$global->id, $regional->id, $unit->id, $class->id], $regular->viewData('events')->flatten(1)->pluck('id')->all());

        $this->family('lia');
        $this->get(route('calendar.index'))->assertOk()->assertSee($class->title)->assertSee($global->title);
        $this->get($this->eventUrl($global))->assertOk()->assertSee('Obrigatório')->assertSee('Agenda global');
        $this->family('lucas');
        $this->get(route('calendar.index'))->assertOk()->assertSee($global->title)->assertSee($regional->title)->assertDontSee($unit->title)->assertDontSee($class->title);
        $this->get($this->eventUrl($class))->assertNotFound();

        $otherRegion = Region::where('code', 'DEMO-HORIZONTE')->sole();
        $director = $this->assignment('renata')->replicate();
        $director->forceFill(['region_id' => $otherRegion->id])->save();
        $this->enter($director->user, 'assignment', $director->id);
        $this->get(route('calendar.index'))->assertOk()->assertSee($global->title)->assertDontSee($regional->title);
        $this->get($this->eventUrl($regional))->assertNotFound();
        $this->assertDatabaseCount('calendar_events', 4);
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
}
