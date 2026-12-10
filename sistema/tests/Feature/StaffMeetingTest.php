<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Announcements\Outbox;
use App\Attendance\AttendanceStatus;
use App\Models\AccessAssignment;
use App\Models\Announcement;
use App\Models\AnnouncementVersion;
use App\Models\CalendarEvent;
use App\Models\CalendarOccurrence;
use App\Models\GuardianLink;
use App\Models\StaffParticipation;
use App\Models\User;
use Database\Seeders\StaffMeetingDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\PostgresTestCase;

class StaffMeetingTest extends PostgresTestCase
{
    private CalendarOccurrence $held;

    private CalendarOccurrence $upcoming;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10T09:00:00-03:00'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(StaffMeetingDemoSeeder::class);
        $this->held = $this->date(StaffMeetingDemoSeeder::HELD);
        $this->upcoming = $this->date(StaffMeetingDemoSeeder::UPCOMING);
    }

    public function test_staff_participation_is_opt_in_by_date_unique_and_bound_to_the_assignment(): void
    {
        $gabi = $this->asStaff('gabi');
        $this->post($this->link('staff.register', $this->upcoming))->assertStatus(409);

        $ana = $this->assignment('ana');
        $this->asStaff('renata');
        $this->get($this->link('staff.invitation', $this->upcoming))->assertOk()->assertSee('Ana Exemplo')->assertDontSee('Caio Exemplo');
        $this->post($this->link('staff.invite', $this->upcoming), ['assignment' => $this->assignment('caio')->id])->assertNotFound();
        $this->post($this->link('staff.invite', $this->upcoming), ['assignment' => $ana->id])->assertRedirect();
        $this->post($this->link('staff.invite', $this->upcoming), ['assignment' => $ana->id])->assertRedirect();
        $this->post($this->link('staff.configure', $this->upcoming), ['enabled' => '1'])->assertRedirect();
        $this->assertTrue($this->upcoming->fresh()->staff_registration_enabled);
        $this->assertFalse($this->held->fresh()->staff_registration_enabled);

        $this->asStaff('gabi');
        $this->get($this->link('occurrences.show', $this->upcoming))->assertOk()->assertSee('Minha participação')->assertDontSee('Equipe na ocorrência');
        $this->get($this->link('staff.mine', $this->upcoming))->assertOk()->assertSee('Inscrever minha participação');
        $this->post($this->link('staff.register', $this->upcoming))->assertRedirect();
        $this->post($this->link('staff.register', $this->upcoming))->assertRedirect();
        $this->get($this->link('staff.mine', $this->upcoming))->assertOk()->assertSee('Inscrição registrada')->assertDontSee('Ana Exemplo');
        $this->assertSame(2, $this->upcoming->staffParticipations()->count());
        $this->assertDatabaseHas('staff_participations', ['occurrence_id' => $this->upcoming->id, 'assignment_id' => $gabi->id,
            'user_id' => $gabi->user_id, 'source' => 'registration', 'status' => 'unmarked']);
        $this->asStaff('ana', 'DEMO-T10-CHAMADA');
        $this->get($this->link('staff.mine', $this->upcoming))->assertNotFound();
        $this->post($this->link('staff.register', $this->upcoming))->assertStatus(409);
        $this->asStaff('ana');
        $this->get($this->link('staff.mine', $this->upcoming))->assertOk()->assertSee('Convocação registrada');
    }

    public function test_cancellation_or_an_unstarted_date_blocks_staff_attendance_and_minutes(): void
    {
        $this->asStaff('renata');
        $this->post($this->link('staff.invite', $this->upcoming), ['assignment' => $this->assignment('ana')->id])->assertRedirect();
        $member = $this->upcoming->staffParticipations()->sole();
        $rows = [$member->id => ['status' => 'present', 'version' => 0]];
        $this->post($this->link('staff.attendance.save', $this->upcoming), compact('rows'))->assertStatus(409);
        $this->get($this->link('minutes.create', $this->upcoming))->assertStatus(409);
        $this->post($this->link('occurrences.cancel.store', $this->upcoming), [
            'request_key' => (string) Str::uuid(), 'revision' => 0, 'reason' => 'Cancelamento do cenário fictício.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($this->link('staff.index', $this->upcoming))->assertOk()->assertSee('Ocorrência cancelada')->assertDontSee('Lançar presença');
        $this->post($this->link('staff.attendance.save', $this->upcoming), compact('rows'))->assertStatus(409);
        $this->post($this->link('minutes.store', $this->upcoming), $this->decisionInput([$member]))->assertStatus(409);
        $this->assertSame(AttendanceStatus::Unmarked, $member->refresh()->status);
        $this->asStaff('ana');
        $this->get($this->link('staff.mine', $this->upcoming))->assertOk()->assertSee('Ocorrência cancelada');
        $this->post($this->link('staff.register', $this->upcoming))->assertStatus(409);
    }

    public function test_roster_is_private_and_attendance_uses_the_assignment_on_the_day(): void
    {
        $this->asStaff('gabi');
        $this->get($this->link('staff.index'))->assertForbidden();
        $this->get($this->link('minutes.index'))->assertForbidden();
        $this->asStaff('dora', role: 'local_director');
        $this->get($this->link('staff.index'))->assertForbidden();
        $this->asStaff('fabio');
        $this->get($this->link('staff.index'))->assertNotFound();
        $parent = User::where('demo_code', 'bruno')->sole();
        $link = GuardianLink::where('guardian_person_id', $parent->person_id)->oldest('id')->firstOrFail();
        $this->actingAs($parent)->withSession([AccessControl::SESSION_KEY => (new AccessContext($parent->id, 'family', $link->id))->toArray()]);
        $this->get($this->link('staff.index'))->assertForbidden();

        $member = $this->member('ana');
        $member->assignment->update(['ends_at' => $this->held->ends_at->addMinutes(10)]);
        $host = $this->asStaff('renata');
        $this->get($this->link('staff.attendance'))->assertOk()->assertSee('Ana Exemplo')->assertHeader('Cache-Control', 'no-store, private');
        $rows = [$member->id => ['status' => 'present', 'version' => 0]];
        $this->post($this->link('staff.attendance.save'), compact('rows'))->assertRedirect();
        $this->post($this->link('staff.attendance.save'), compact('rows'))->assertRedirect();
        $this->post($this->link('staff.attendance.save'), ['rows' => [$member->id => ['status' => 'absent', 'version' => 0]]])->assertStatus(409);
        $this->assertDatabaseHas('staff_participations', ['id' => $member->id, 'status' => 'present', 'version' => 1, 'recorded_by' => $host->user_id]);
        $this->get($this->link('minutes.create'))->assertOk()->assertDontSee('Ana Exemplo')->assertSee('Gabi Exemplo');
        $this->post($this->link('minutes.store'), $this->decisionInput([$member]))->assertSessionHasErrors('participants');
    }

    public function test_each_decision_uses_its_own_t16_obligations_and_receipts_independent_of_presence(): void
    {
        $host = $this->asStaff('renata');
        $ana = $this->member('ana');
        $gabi = $this->member('gabi');
        $this->post($this->link('staff.attendance.save'), ['rows' => [
            $ana->id => ['status' => 'present', 'version' => 0], $gabi->id => ['status' => 'absent', 'version' => 0],
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $fields = $this->decisionInput([$ana, $gabi]);
        $first = $this->publish($fields);
        $this->post($this->link('minutes.store'), $fields)->assertRedirect();
        $second = $this->publish($this->decisionInput([$ana], 'Orientação exclusiva para a professora'));
        $this->assertDatabaseCount('acknowledgement_receipts', 0);
        $this->assertSame(2, $this->held->decisions()->count());

        $this->asStaff('gabi');
        $this->get($this->link('staff.mine'))->assertOk()->assertSee('Falta')->assertSee('Ciência pendente')->assertDontSee($second->title);
        $this->get($this->notice($second))->assertNotFound();
        $this->get($this->notice($first))->assertOk()->assertSee('Decisão da ata')->assertSee('Estou ciente');
        $this->assertDatabaseCount('acknowledgement_receipts', 0);
        $receipt = $this->receiptLink($first, $gabi);
        $this->post($receipt)->assertRedirect();
        $this->post($receipt)->assertRedirect();
        $this->assertDatabaseCount('acknowledgement_receipts', 1);
        $this->get($this->link('staff.mine'))->assertOk()->assertSee('Falta')->assertSee('Ciência confirmada');

        $this->asStaff('ana');
        $this->get($this->link('staff.mine'))->assertOk()->assertSee('Presente')->assertSee('Ciência pendente');
        $this->get($this->link('minutes.show', extra: ['subject' => $first->announcement->public_id]))->assertForbidden();
        $this->activate($host);
        $subject = ['subject' => $first->announcement->public_id];
        $revision = $this->decisionInput([$ana, $gabi]) + ['version' => 1];
        $revision['body'] = 'Encaminhamento atualizado no cenário fictício.';
        $this->post($this->link('minutes.revise', extra: $subject), $revision)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($this->link('minutes.revise', extra: $subject), $revision)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($this->link('minutes.revise', extra: $subject), array_replace($revision, ['request_key' => (string) Str::uuid()]))
            ->assertStatus(409);
        $current = $first->announcement->currentVersion()->sole();
        $this->assertSame(2, $current->number);
        $this->assertSame(2, $current->obligations()->whereDoesntHave('receipts')->count());
        $this->assertSame(1, $second->announcement->versions()->count());
        $this->get($this->link('minutes.show', extra: $subject + ['version' => 1]))->assertOk()->assertSee('Ciência confirmada');
        $this->get($this->link('minutes.show', extra: $subject))->assertOk()->assertSee('Ciência pendente')->assertDontSee('Confirmada em');
        $this->get(route('announcements.revise', ['announcement' => $first->announcement->public_id]))->assertNotFound();

        $this->asStaff('gabi');
        $this->post($receipt)->assertStatus(409);
        $this->assertTrue(app(Outbox::class)->deliver($current->id));
        $this->get($this->link('staff.mine'))->assertOk()->assertSee('Versão 2')->assertSee('Ciência pendente');
    }

    public function test_other_occurrence_participants_cannot_be_included_and_receipts_stay_in_the_meeting(): void
    {
        $host = $this->asStaff('renata');
        $this->post($this->link('staff.invite', $this->upcoming), ['assignment' => $this->assignment('ana')->id])->assertRedirect();
        $other = $this->upcoming->staffParticipations()->sole();
        $this->post($this->link('minutes.store'), $this->decisionInput([$other]))->assertSessionHasErrors('participants');
        $this->assertSame(0, $this->held->decisions()->count());
        $this->post($this->link('staff.attendance.save'), ['rows' => [$other->id => ['status' => 'present', 'version' => 0]]])->assertNotFound();
        $version = $this->publish($this->decisionInput([$this->member('ana')]));
        $obligation = $version->obligations()->sole();
        $this->get(route('announcements.acknowledgements.show', ['obligation' => $obligation->id]))->assertNotFound();
        $this->asStaff('ana', 'DEMO-T10-CHAMADA');
        $this->get($this->notice($version))->assertNotFound();
        $this->asStaff('ana');
        $this->get($this->notice($version))->assertOk();
        $this->activate($host);
        config(['structure.demo_enabled' => false]);
        $this->get($this->link('minutes.index'))->assertNotFound();
    }

    private function date(string $key): CalendarOccurrence
    {
        return CalendarEvent::where('public_id', $key)->sole()->occurrences()->sole();
    }

    private function link(string $route, ?CalendarOccurrence $date = null, array $extra = []): string
    {
        $date ??= $this->held;

        return route('calendar.'.$route, ['event' => $date->event->public_id, 'occurrence' => $date->public_id] + $extra);
    }

    private function assignment(string $code, string $offering = 'OFERTA-DEMO', ?string $role = null): AccessAssignment
    {
        return AccessAssignment::whereRelation('user', 'demo_code', $code)
            ->when(in_array($code, ['ana', 'gabi'], true), fn ($query) => $query->whereRelation('classroom.offering', 'code', $offering))
            ->when($role, fn ($query) => $query->where('role', $role))->sole();
    }

    private function asStaff(string $code, string $offering = 'OFERTA-DEMO', ?string $role = null): AccessAssignment
    {
        $binding = $this->assignment($code, $offering, $role);
        $this->activate($binding);

        return $binding;
    }

    private function activate(AccessAssignment $binding): void
    {
        $this->actingAs($binding->user)->withSession([
            AccessControl::SESSION_KEY => (new AccessContext($binding->user_id, 'assignment', $binding->id))->toArray(),
        ]);
    }

    private function member(string $code): StaffParticipation
    {
        return $this->held->staffParticipations()->whereRelation('user', 'demo_code', $code)->sole();
    }

    private function decisionInput(array $participants, string $title = 'Distribuição de materiais da equipe'): array
    {
        return ['request_key' => (string) Str::uuid(), 'title' => $title, 'body' => 'Registre este encaminhamento fictício.',
            'participants' => array_map(fn (StaffParticipation $member) => $member->id, $participants)];
    }

    private function publish(array $fields): AnnouncementVersion
    {
        $this->post($this->link('minutes.store'), $fields)->assertRedirect()->assertSessionHasNoErrors();
        $version = Announcement::where('public_id', $fields['request_key'])->sole()->versions()->sole();
        $this->assertTrue(app(Outbox::class)->deliver($version->id));

        return $version;
    }

    private function notice(AnnouncementVersion $version): string
    {
        return route('announcements.show', ['announcement' => $version->announcement->public_id, 'version' => $version->number]);
    }

    private function receiptLink(AnnouncementVersion $version, StaffParticipation $member): string
    {
        return route('announcements.acknowledgements.confirm', ['announcement' => $version->announcement->public_id,
            'version' => $version->number, 'obligation' => $version->obligations()->where('staff_user_id', $member->user_id)->sole()->id]);
    }
}
