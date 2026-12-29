<?php

namespace Tests\Feature;

use App\Access\AccessControl;
use App\Attendance\AttendanceStatus;
use App\Materials\OrderStatus;
use App\Models\AccessAssignment;
use App\Models\Announcement;
use App\Models\CalendarEvent;
use App\Models\Classroom;
use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\MaterialOrder;
use App\Models\MaterialVariant;
use App\Models\User;
use Database\Seeders\AccountEntryDemoSeeder;
use Database\Seeders\AttendanceDemoSeeder;
use Database\Seeders\MaterialDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\PostgresTestCase;

class CommunityHomeTest extends PostgresTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10T09:00:00-03:00'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(MaterialDemoSeeder::class);
    }

    private function assignment(string $code, string $offering = 'OFERTA-DEMO'): AccessAssignment
    {
        return AccessAssignment::whereRelation('user', 'demo_code', $code)
            ->when(in_array($code, ['ana', 'gabi'], true), fn ($query) => $query->whereRelation('classroom.offering', 'code', $offering))->sole();
    }

    private function staff(AccessAssignment $assignment): void
    {
        $this->actingAs($assignment->user)->post(route('access.activate'), ['kind' => 'assignment', 'reference_id' => $assignment->id])
            ->assertRedirect(route('home.work'));
    }

    private function link(string $child, string $guardian = 'bruno'): GuardianLink
    {
        return GuardianLink::whereRelation('guardian', 'reference', 'DEMO-T07-'.$guardian)
            ->whereRelation('dependent', 'reference', 'DEMO-T07-'.$child)->sole();
    }

    private function family(string $child, string $guardian = 'bruno'): GuardianLink
    {
        $link = $this->link($child, $guardian);
        $this->actingAs(User::where('demo_code', $guardian)->sole())->post(route('access.activate'), ['kind' => 'family', 'reference_id' => $link->id])
            ->assertRedirect(route('home.family'));

        return $link;
    }

    private function event(string $title, string $scope, string $startsAt, string $endsAt, array $other = []): CalendarEvent
    {
        $key = (string) Str::uuid();
        $this->post(route('calendar.store'), $other + ['request_key' => $key, 'title' => $title, 'origin_scope' => $scope,
            'starts_at' => $startsAt, 'ends_at' => $endsAt, 'audience' => 'community', 'mandatory' => false, 'timezone' => 'America/Sao_Paulo'])
            ->assertRedirect()->assertSessionHasNoErrors();

        return CalendarEvent::where('public_id', $key)->sole();
    }

    private function requestMaterial(string $child, string $unit): MaterialOrder
    {
        $this->family($child);
        $variant = MaterialVariant::whereRelation('localUnit', 'code', $unit)->where('code', 'AP-01')->sole();
        $key = (string) Str::uuid();
        $this->post(route('orders.store', ['material' => $variant->id]), ['request_key' => $key, 'quantity' => 2])
            ->assertRedirect()->assertSessionHasNoErrors();

        return MaterialOrder::where('public_id', $key)->sole();
    }

    public function test_the_installed_entry_uses_normal_login_and_current_context_after_installation(): void
    {
        $this->get(route('pwa.start'))->assertRedirect(route('accounts.login'))->assertHeader('Cache-Control', 'no-store, private');
        $this->family('lia');
        $this->get(route('pwa.start'))->assertRedirect(route('home.family'));
        $this->post(route('access.logout'))->assertRedirect(route('access.demo'));
        $this->get(route('pwa.start'))->assertRedirect(route('accounts.login'));

        $this->staff($this->assignment('ana'));
        $this->get(route('pwa.start'))->assertRedirect(route('home.work'));
        $this->withSession([AccessControl::SESSION_KEY => null])->get(route('pwa.start'))->assertRedirect(route('access.contexts'));
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.15'])->get(route('pwa.start'))->assertNotFound();
    }

    public function test_family_selector_changes_the_authorized_agenda_orders_and_profile(): void
    {
        $liaOrder = $this->requestMaterial('lia', 'JARDIM');
        $lucasOrder = $this->requestMaterial('lucas', 'PONTE');
        $director = $this->assignment('renata');
        $this->staff($director);
        $liaClass = $this->assignment('ana')->classroom_id;
        $lucasClass = Classroom::where('region_id', $director->region_id)->where('name', 'Caminhos')->sole();
        $liaEvent = $this->event('Oficina da turma Jardim', 'classroom:'.$liaClass, '2026-12-10T10:00', '2026-12-10T11:00');
        $lucasEvent = $this->event('Encontro da turma Ponte', 'classroom:'.$lucasClass->id, '2026-12-10T09:30', '2026-12-10T10:30');
        $this->event('Reunião reservada da equipe', 'region:'.$director->region_id, '2026-12-10T09:15', '2026-12-10T09:45', ['audience' => 'staff']);

        $lia = $this->family('lia');
        $home = $this->get(route('home.family'))->assertOk();
        $home->assertSee('Trocar dependente')->assertSee('Lia Exemplo')->assertSee('Lucas Exemplo')->assertSee($liaOrder->product)
            ->assertSee($liaEvent->title)->assertDontSee($lucasEvent->title)->assertDontSee($lucasOrder->product)
            ->assertDontSee('Reunião reservada da equipe')->assertDontSee('Meu trabalho')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($lia->id, $home->viewData('binding')->id);
        $this->assertSame($liaEvent->id, $home->viewData('nextEvent')->event_id);
        $eventUrl = route('calendar.occurrences.show', ['event' => $liaEvent->public_id,
            'occurrence' => $liaEvent->occurrences()->sole()->public_id, 'month' => '2026-12']);
        $this->get($eventUrl)->assertOk()->assertSee($liaEvent->title);
        $this->get(route('profiles.students.show', $lia->dependent_person_id))->assertOk()->assertSee('Perfil do aluno');

        $lucas = $this->link('lucas');
        $this->post(route('access.activate'), ['kind' => 'family', 'reference_id' => $lucas->id])->assertRedirect(route('home.family'))
            ->assertSessionHas(AccessControl::SESSION_KEY.'.id', $lucas->id);
        $this->get(route('home.family'))->assertOk()->assertSee($lucasEvent->title)->assertSee($lucasOrder->product)
            ->assertDontSee($liaEvent->title)->assertDontSee($liaOrder->product);
        $this->get($eventUrl)->assertNotFound();
        $this->get(route('profiles.students.show', $lia->dependent_person_id))->assertNotFound();
    }

    public function test_cancelled_tuesday_leaves_the_next_date_and_individual_pending_acknowledgements(): void
    {
        $director = $this->assignment('renata');
        $this->staff($director);
        $series = $this->event('Duas terças do piloto', 'region:'.$director->region_id, '2026-12-15T10:00', '2026-12-15T11:00', [
            'frequency' => 'weekly', 'occurrence_count' => 2,
        ]);
        [$first, $second] = $series->occurrences()->orderBy('position')->get()->all();
        $this->post(route('calendar.occurrences.cancel.store', ['event' => $series->public_id, 'occurrence' => $first->public_id]), [
            'request_key' => (string) Str::uuid(), 'revision' => 0, 'reason' => 'Primeira terça cancelada na avaliação fictícia.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $notice = Announcement::where('calendar_cancellation_id', $first->refresh()->cancellation_id)->sole();
        $this->assertFalse($second->refresh()->isCancelled());

        $lia = $this->family('lia');
        $this->get(route('home.family'))->assertOk()->assertSee($notice->currentVersion->title)
            ->assertViewHas('nextEvent', fn ($event) => $event?->id === $second->id);
        $obligation = $notice->currentVersion->obligations()->where('dependent_person_id', $lia->dependent_person_id)->sole();
        $confirm = route('announcements.acknowledgements.confirm', ['announcement' => $notice->public_id, 'version' => 1, 'obligation' => $obligation->id]);
        $this->post($confirm)->assertRedirect();
        $this->post($confirm)->assertRedirect();
        $this->get(route('home.family'))->assertOk()->assertDontSee($notice->currentVersion->title);
        $this->assertSame(1, $obligation->receipts()->count());
        $this->family('lucas');
        $this->get(route('home.family'))->assertOk()->assertSee($notice->currentVersion->title);
        $this->get(route('calendar.occurrences.show', ['event' => $series->public_id, 'occurrence' => $second->public_id]))
            ->assertOk()->assertSee($series->title)->assertDontSee('Ocorrência cancelada');
    }

    public function test_professional_and_family_homes_enforce_the_current_context_even_for_the_same_account(): void
    {
        $this->get(route('home.family'))->assertRedirect();
        $this->get(route('home.work'))->assertRedirect();
        $teacher = $this->assignment('ana');
        $this->staff($teacher);
        $this->get(route('home.work'))->assertOk()->assertViewIs('home.work')
            ->assertSee('Meu trabalho')->assertDontSee('Minha família')->assertDontSee('Pedidos a entregar');
        $this->get(route('home.family'))->assertForbidden();
        $this->get(route('profiles.collaborators.show', $teacher->id))->assertOk()->assertSee('Perfil do colaborador');
        $this->family('lucas', 'ana');
        $this->get(route('home.family'))->assertOk()->assertSee('Minha família')->assertDontSee('Meu trabalho');
        $this->get(route('home.work'))->assertForbidden();
        $this->post(route('access.activate'), ['kind' => 'family', 'reference_id' => $this->link('lia')->id])->assertForbidden();
        $this->get(route('home.family'))->assertOk()->assertSee('Lucas Exemplo')->assertDontSee('Lia Exemplo');
    }

    public function test_family_links_without_view_power_are_excluded_from_the_selector_and_home(): void
    {
        $this->family('lia');
        $lucas = $this->link('lucas');
        $lucas->update(['can_view' => false, 'can_confirm' => false, 'can_enroll' => true]);
        $this->get(route('home.family'))->assertOk()->assertViewHas('dependents', fn ($links) => ! $links->contains('id', $lucas->id))
            ->assertDontSee('Lucas Exemplo');
        $this->post(route('access.activate'), ['kind' => 'family', 'reference_id' => $lucas->id])->assertRedirect(route('access.family'));
        $this->get(route('home.family'))->assertForbidden();
        $this->get(route('access.family'))->assertOk()->assertSee('Solicitar matrícula e fazer inscrições');
    }

    public function test_teacher_opens_the_pending_call_and_closing_it_removes_the_task(): void
    {
        $teacher = $this->assignment('ana', 'DEMO-T10-CHAMADA');
        $event = CalendarEvent::where('public_id', AttendanceDemoSeeder::EVENT_KEY)->sole();
        $occurrence = $event->occurrences()->sole();
        $parameters = ['event' => $event->public_id, 'occurrence' => $occurrence->public_id, 'classroom' => $teacher->classroom_id,
            'region' => $teacher->region_id, 'month' => '2026-12', 'calendar' => 'classroom:'.$teacher->classroom_id];
        $this->staff($teacher);
        $link = route('calendar.attendance.create', $parameters);
        $this->get(route('home.work'))->assertOk()->assertSee('Chamadas pendentes')->assertSee($event->title)
            ->assertSee(e($link), false)->assertDontSee('Pedidos a entregar');
        $this->get($link)->assertOk()->assertSee('Gerar chamada')->assertSee('2 alunos com matrícula vigente');
        $this->post(route('calendar.attendance.store', $parameters))->assertRedirect(route('calendar.attendance.show', $parameters));
        $this->get(route('home.work'))->assertOk()->assertSee('Em andamento')->assertSee(e(route('calendar.attendance.show', $parameters)), false);
        $list = $occurrence->attendanceLists()->sole();
        $marks = $list->marks()->get();
        $rows = $marks->mapWithKeys(fn ($mark) => [$mark->id => ['status' => AttendanceStatus::Present->value, 'version' => $mark->version]])->all();
        $this->post(route('calendar.attendance.save', $parameters), ['rows' => $rows])->assertRedirect();
        $this->post(route('calendar.attendance.close', $parameters), ['revision_token' => $list->revisionToken($list->marks()->get())])->assertRedirect();
        $this->assertTrue($list->fresh()->isClosed());
        $this->get(route('home.work'))->assertOk()->assertDontSee($event->title);
        $this->staff($this->assignment('ana'));
        $this->get(route('home.work'))->assertOk()->assertDontSee($event->title);
        $this->get($link)->assertNotFound();
    }

    public function test_secretary_dashboard_shows_authorized_destinations_in_the_active_unit(): void
    {
        $operator = User::where('email', AccountEntryDemoSeeder::OPERATOR_EMAIL)->sole();
        $password = Str::random(28);
        $operator->forceFill(['password' => $password])->save();
        $this->post(route('accounts.authenticate'), ['email' => $operator->email, 'password' => $password])
            ->assertRedirect(route('access.contexts'));
        $assignment = AccessAssignment::where('user_id', $operator->id)->where('role', 'secretary')->sole();
        $assignment->forceFill(['representation_designated_at' => null])->save();
        $this->staff($assignment);

        $region = ['region' => $assignment->region_id];
        $scope = $region + ['unit' => $assignment->local_unit_id];
        $neighbor = LocalUnit::where('region_id', $assignment->region_id)
            ->where('id', '<>', $assignment->local_unit_id)->firstOrFail();
        $home = $this->get(route('home.work', $region + ['unit' => $neighbor->id]))
            ->assertOk()->assertViewIs('home.secretary')
            ->assertSee('Atendimento às famílias')->assertSee('Rotina do núcleo')->assertSee('Consultas do núcleo')
            ->assertDontSee('Representação familiar')->assertDontSee('Tesouraria')->assertDontSee('Aprovações pastorais');
        $cards = collect($home->viewData('secretarySections'))->collapse()->pluck('url', 'title');
        $this->assertSame([
            'Nova matrícula' => route('enrollment.staff.direct.create', $region),
            'Fila de espera' => route('waitlist.queue', $scope),
            'Solicitações de matrícula' => route('enrollment.staff.index', $region),
            'Matrículas e histórico' => route('enrollment.staff.memberships', $region),
            'Alunos' => route('profiles.students.index', $region),
            'Convites às famílias' => route('accounts.invitations', $region),
            'Agenda' => route('calendar.index'),
            'Atender pedidos' => route('orders.fulfillment.index', $region),
            'Pedidos de materiais' => route('orders.index', $region),
            'Mural de avisos' => route('announcements.index', $region),
            'Acervo privado' => route('library.index', $region),
            'Turmas' => route('structure.classrooms', $scope),
            'Ofertas de módulos' => route('structure.offerings', $scope),
            'Currículo' => route('structure.curriculum', $scope),
            'Equipe e acessos' => route('team.index', $scope),
            'Informações do núcleo' => route('structure.units.show', $scope),
        ], $cards->all());

        $this->get($cards['Fila de espera'])->assertOk();
        $this->get($cards['Solicitações de matrícula'])->assertOk();
        $this->get($cards['Matrículas e histórico'])->assertOk();
        $this->get(route('waitlist.queue', $region + ['unit' => $neighbor->id]))->assertNotFound();
        $this->get(route('representation.review.index', $region))->assertForbidden();

        $assignment->forceFill(['representation_designated_at' => now()])->save();
        $this->get(route('home.work'))->assertOk()->assertSee('Representação familiar');
        $this->get(route('representation.review.index', $region))->assertOk();
    }

    public function test_secretary_finds_only_the_units_ready_orders_and_partial_delivery_updates_the_task(): void
    {
        $jardim = $this->requestMaterial('lia', 'JARDIM');
        $ponte = $this->requestMaterial('lucas', 'PONTE');
        $secretary = $this->assignment('eva');
        $other = $secretary->replicate()->fill(['local_unit_id' => $ponte->local_unit_id]);
        $other->save();
        $this->staff($other);
        $this->release($ponte);

        $this->staff($secretary);
        $this->get(route('home.work'))->assertOk()->assertViewIs('home.secretary')->assertSee('Pedidos a entregar')
            ->assertDontSee('Solicitações de matrícula')->assertDontSee('Convites às famílias')
            ->assertDontSee($jardim->product)->assertDontSee($ponte->product);
        $this->release($jardim);
        $deliveryLink = route('orders.fulfillment.delivery.create', ['order' => $jardim->public_id, 'region' => $secretary->region_id]);
        $this->get(route('home.work'))->assertOk()->assertSee($jardim->product)->assertSee('2 unidades pendentes')->assertSee(e($deliveryLink), false)
            ->assertDontSee($ponte->product)->assertDontSee('Chamadas pendentes');
        $this->get($deliveryLink)->assertOk()->assertSee('Registrar entrega');

        $ticket = $this->post(route('orders.fulfillment.delivery.preview', $jardim->public_id), ['request_key' => (string) Str::uuid(),
            'quantity' => 1, 'receiver' => 'Recebedor fictício', 'version' => $jardim->version])->assertOk()->viewData('ticket');
        $this->post(route('orders.fulfillment.delivery.store', $jardim->public_id), ['confirmation' => $ticket])->assertRedirect();
        $this->assertSame(OrderStatus::Partial, $jardim->fresh()->status);
        $this->get(route('home.work'))->assertOk()->assertSee('1 unidade pendente')->assertSee('Entrega parcial')->assertDontSee($ponte->product);
        $this->staff($other);
        $this->get(route('home.work'))->assertOk()->assertSee($ponte->product)->assertDontSee($jardim->product);
        $this->get($deliveryLink)->assertNotFound();
    }

    private function release(MaterialOrder $order): void
    {
        foreach (['confirmar', 'separar', 'liberar'] as $operation) {
            $this->post(route('orders.fulfillment.transition', ['order' => $order->public_id, 'operation' => $operation]), [
                'request_key' => (string) Str::uuid(), 'version' => $order->version,
            ])->assertRedirect()->assertSessionHasNoErrors();
            $order->refresh();
        }
    }
}
