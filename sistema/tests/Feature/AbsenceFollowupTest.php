<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Attendance\AttendanceStatus;
use App\Audit\AuditAction;
use App\Models\AbsenceContact;
use App\Models\AccessAssignment;
use App\Models\AttendanceList;
use App\Models\CalendarEvent;
use App\Models\CalendarOccurrence;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\GuardianLink;
use App\Models\User;
use Database\Seeders\AttendanceDemoSeeder;
use Database\Seeders\FollowupDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\PostgresTestCase;

class AbsenceFollowupTest extends PostgresTestCase
{
    private Classroom $classroom;

    private CalendarOccurrence $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-09T09:00:00-03:00'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(FollowupDemoSeeder::class);
        $this->classroom = Classroom::whereRelation('offering', 'code', 'DEMO-T10-CHAMADA')->sole();
        $this->date = $this->occurrence(FollowupDemoSeeder::EVENT_KEY);
    }

    public function test_only_an_explicit_closed_lesson_opens_a_single_task_for_an_unexcused_absence(): void
    {
        $this->asStaff('ana');
        $this->get(route('calendar.index'))->assertOk()->assertSee('Acompanhamento de faltas');
        $this->get(route('calendar.followups.index'))->assertOk()->assertSee('Nenhuma tarefa em aberto');
        $list = $this->draft($this->date);
        $this->post($this->attendance('lesson.store'), ['number' => 1])->assertStatus(409);
        $this->close($list, $this->date);

        $optional = $this->occurrence(AttendanceDemoSeeder::EVENT_KEY);
        $this->close($this->draft($optional), $optional);
        $this->get($this->attendance('show', $optional))->assertOk()->assertDontSee('Vincular lição realizada');
        $this->post($this->attendance('lesson.store', $optional), ['number' => 1])->assertStatus(409);
        $this->assertDatabaseCount('absence_contacts', 0);

        $this->from($this->attendance('lesson.create'))->post($this->attendance('lesson.store'), ['number' => 13])
            ->assertSessionHasErrors('number');
        $this->get($this->attendance('lesson.create'))->assertOk()->assertSee('Número da lição realizada');
        $this->recordLesson();
        $this->recordLesson();
        $this->post($this->attendance('lesson.store'), ['number' => 2])->assertStatus(409);
        $this->assertDatabaseCount('attendance_lessons', 1);
        $contact = AbsenceContact::sole();
        $this->assertSame('Bia Exemplo', $contact->mark->person->name);
        $this->assertSame($list->id, $contact->attendance_list_id);
        $this->assertSame(AttendanceStatus::Excused, $list->marks()->where('attendance_marks.person_id', '<>', $contact->mark->person_id)->sole()->status);
        $this->get(route('calendar.followups.index'))->assertOk()->assertSee('Bia Exemplo')->assertDontSee('Davi Exemplo')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_the_same_lesson_cannot_be_attached_to_two_rosters_and_cancelled_dates_stay_out(): void
    {
        $this->asStaff('renata');
        $key = (string) Str::uuid();
        $this->post(route('calendar.store'), [
            'request_key' => $key, 'origin_scope' => 'region:'.$this->classroom->region_id,
            'title' => 'Série fictícia para frequência', 'audience' => 'community', 'mandatory' => '1',
            'timezone' => 'America/Sao_Paulo', 'starts_at' => '2026-12-09T13:00', 'ends_at' => '2026-12-09T14:00',
            'frequency' => 'weekly', 'occurrence_count' => 2,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $dates = CalendarEvent::where('public_id', $key)->sole()->occurrences()->oldest('position')->get();
        $this->post(route('calendar.occurrences.cancel.store', ['event' => $key, 'occurrence' => $dates[1]->public_id]), [
            'request_key' => (string) Str::uuid(), 'revision' => 0, 'reason' => 'Cancelamento fictício.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->travelTo(Carbon::parse('2026-12-16T15:00:00-03:00'));
        $this->asStaff('ana');
        $this->close($this->draft($this->date), $this->date);
        $this->recordLesson();
        $this->close($this->draft($dates[0]), $dates[0]);
        $this->from($this->attendance('lesson.create', $dates[0]))
            ->post($this->attendance('lesson.store', $dates[0]), ['number' => 1])->assertSessionHasErrors('number');
        $this->post($this->attendance('store', $dates[1]))->assertStatus(409);
        $this->post($this->attendance('lesson.store', $dates[1]), ['number' => 2])->assertNotFound();
        $this->assertDatabaseCount('attendance_lessons', 1);
        $this->assertDatabaseCount('absence_contacts', 1);
    }

    public function test_attempts_are_private_idempotent_and_keep_their_history_when_an_absence_changes(): void
    {
        $contact = $this->openContact();
        $form = route('calendar.followups.create', ['contact' => $contact->id]);
        $store = route('calendar.followups.store', ['contact' => $contact->id]);
        $show = route('calendar.followups.show', ['contact' => $contact->id]);
        $this->get($form)->assertOk()->assertSee('Resultado do acolhimento');
        $input = ['request_key' => (string) Str::uuid(), 'revision' => $contact->revision(), 'outcome' => 'follow_up',
            'note' => 'O responsável fictício pediu retorno amanhã.'];
        $this->from($form)->post($store.'?tarefa=invalida', $input)->assertSessionHasErrors('tarefa')->assertSessionMissing('_old_input.note');
        $this->from($form)->post($store, $input)->assertSessionHasErrors('next_contact_on')->assertSessionMissing('_old_input.note');
        $input['next_contact_on'] = '2026-12-10';
        $this->post($store, $input)->assertRedirect();
        $this->post($store, $input)->assertRedirect();
        $this->post($store, array_replace($input, ['request_key' => (string) Str::uuid()]))->assertStatus(409);
        $this->assertDatabaseCount('absence_contact_attempts', 1);
        $attempt = $contact->attempts()->sole();
        $this->assertNotSame($input['note'], $attempt->getRawOriginal('note'));
        $this->assertSame($input['note'], $attempt->note);
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::AbsenceContactAttempted->value, 'resource_id' => (string) $attempt->id]);
        $this->get(route('calendar.followups.index'))->assertOk()->assertSee('Próximo contato em 10/12/2026')->assertDontSee($input['note']);
        $this->get($show)->assertOk()->assertSee('Retorno agendado')->assertSee($input['note']);

        $this->correct($contact, AttendanceStatus::Excused);
        $this->post($store, array_replace($input, ['request_key' => (string) Str::uuid()]))->assertStatus(409);
        $this->get(route('calendar.followups.index'))->assertOk()->assertDontSee('Bia Exemplo');
        $this->get($show)->assertOk()->assertSee('Retirada após correção')->assertSee($input['note'])->assertDontSee('Registrar tentativa');
        $this->correct($contact, AttendanceStatus::Absent);
        $this->assertDatabaseCount('absence_contacts', 1);
        $this->post($store, ['request_key' => (string) Str::uuid(), 'revision' => $contact->fresh()->revision(), 'outcome' => 'completed'])
            ->assertRedirect();
        $this->get($form)->assertStatus(409);
        $this->get(route('calendar.followups.index', ['tarefa' => 'todas']))->assertOk()->assertSee('Concluída');
        $this->get(route('calendar.followups.index'))->assertOk()->assertDontSee('Bia Exemplo');
    }

    public function test_a_retroactive_correction_creates_a_task_only_for_the_linked_roster(): void
    {
        $this->asStaff('ana');
        $list = $this->draft($this->date, AttendanceStatus::Present);
        $this->close($list, $this->date);
        $this->recordLesson();
        $this->assertDatabaseCount('absence_contacts', 0);
        $mark = $list->marks()->where('status', AttendanceStatus::Present)->sole();
        $this->post($this->attendance('correct', extra: ['mark' => $mark->id]), [
            'request_key' => (string) Str::uuid(), 'version' => $mark->version, 'status' => 'absent',
            'reason' => 'Correção administrativa fictícia.',
        ])->assertRedirect();
        $this->assertDatabaseHas('absence_contacts', ['attendance_mark_id' => $mark->id, 'attendance_list_id' => $list->id, 'withdrawn_at' => null]);
    }

    public function test_contact_access_requires_the_current_classroom_and_role_and_simulation_uses_only_fictional_data(): void
    {
        $contact = $this->openContact();
        $show = route('calendar.followups.show', ['contact' => $contact->id]);
        $preview = route('calendar.followups.simulation');
        $this->get($preview)->assertForbidden();

        $this->asStaff('gabi');
        $this->get($show)->assertForbidden();
        $this->post($this->attendance('lesson.store'), ['number' => 1])->assertForbidden();
        $this->asStaff('ana', 'OFERTA-DEMO');
        $this->get($show)->assertNotFound();
        $this->asStaff('dora', role: 'local_director');
        $this->get($show)->assertForbidden();
        $this->asStaff('fabio');
        $this->get($show)->assertForbidden();
        $parent = User::where('demo_code', 'bruno')->sole();
        $link = GuardianLink::where('guardian_person_id', $parent->person_id)->oldest('id')->firstOrFail();
        $this->actingAs($parent)->withSession([AccessControl::SESSION_KEY => (new AccessContext($parent->id, 'family', $link->id))->toArray()]);
        $this->get($show)->assertForbidden();

        $this->asStaff('dora', role: 'coordinator');
        $this->get($show)->assertOk()->assertSee('Bia Exemplo');
        $this->get($preview)->assertOk()->assertSee('Proposta D05')->assertSee('Nenhum alerta apurado')->assertDontSee('Bia Exemplo')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('calendar.followups.simulation', ['alert_excused' => 1, 'review_excused' => 1]))
            ->assertOk()->assertSee('Limiar de 3 faltas atingido')->assertSee('Revisar para intensivão');
        $this->assertDatabaseCount('absence_contacts', 1);
        $this->assertDatabaseCount('absence_contact_attempts', 0);

        Enrollment::where('dependent_person_id', $contact->mark->person_id)->where('classroom_id', $this->classroom->id)
            ->update(['ends_at' => now()]);
        $this->get($show)->assertNotFound();
        config(['structure.demo_enabled' => false]);
        $this->get($preview)->assertNotFound();
        $this->assertSame(0, DB::table('absence_contact_attempts')->count());
    }

    private function asStaff(string $code, string $offering = 'DEMO-T10-CHAMADA', ?string $role = null): void
    {
        $binding = AccessAssignment::whereRelation('user', 'demo_code', $code)
            ->when(in_array($code, ['ana', 'gabi'], true), fn ($query) => $query->whereRelation('classroom.offering', 'code', $offering))
            ->when($role, fn ($query) => $query->where('role', $role))
            ->sole();
        $this->actingAs($binding->user)->withSession([
            AccessControl::SESSION_KEY => (new AccessContext($binding->user_id, 'assignment', $binding->id))->toArray(),
        ]);
    }

    private function occurrence(string $event): CalendarOccurrence
    {
        return CalendarEvent::where('public_id', $event)->sole()->occurrences()->sole();
    }

    private function attendance(string $action, ?CalendarOccurrence $date = null, array $extra = []): string
    {
        $date ??= $this->date;

        return route('calendar.attendance.'.$action, [
            'event' => $date->event->public_id, 'occurrence' => $date->public_id, 'classroom' => $this->classroom->id,
        ] + $extra);
    }

    private function draft(CalendarOccurrence $date, AttendanceStatus $bia = AttendanceStatus::Absent): AttendanceList
    {
        $this->post($this->attendance('store', $date))->assertRedirect()->assertSessionHasNoErrors();
        $list = $date->attendanceLists()->where('classroom_id', $this->classroom->id)->sole();
        $rows = $list->marks()->with('person')->get()->mapWithKeys(fn ($mark) => [
            $mark->id => ['version' => $mark->version, 'status' => $mark->person->reference === 'DEMO-T21-bia' ? $bia->value : 'excused'],
        ])->all();
        $this->post($this->attendance('save', $date), compact('rows'))->assertRedirect()->assertSessionHasNoErrors();

        return $list;
    }

    private function close(AttendanceList $list, CalendarOccurrence $date): void
    {
        $this->post($this->attendance('close', $date), ['revision_token' => $list->revisionToken($list->marks()->get())])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    private function recordLesson(): void
    {
        $this->post($this->attendance('lesson.store'), ['number' => 1])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function openContact(): AbsenceContact
    {
        $this->asStaff('ana');
        $this->close($this->draft($this->date), $this->date);
        $this->recordLesson();

        return AbsenceContact::sole();
    }

    private function correct(AbsenceContact $contact, AttendanceStatus $status): void
    {
        $mark = $contact->fresh()->mark;
        $this->post($this->attendance('correct', extra: ['mark' => $mark->id]), [
            'request_key' => (string) Str::uuid(), 'version' => $mark->version, 'status' => $status->value,
            'reason' => 'Correção administrativa fictícia.',
        ])->assertRedirect()->assertSessionHasNoErrors();
    }
}
