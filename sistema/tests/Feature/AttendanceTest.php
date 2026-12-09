<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Attendance\AttendanceStatus;
use App\Audit\AuditAction;
use App\Models\AccessAssignment;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceList;
use App\Models\AttendanceMark;
use App\Models\CalendarEvent;
use App\Models\CalendarOccurrence;
use App\Models\Classroom;
use App\Models\ClassroomPersonLink;
use App\Models\CurriculumModule;
use App\Models\Enrollment;
use App\Models\EnrollmentRequest;
use App\Models\GuardianLink;
use App\Models\Person;
use Database\Seeders\AttendanceDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\PostgresTestCase;

class AttendanceTest extends PostgresTestCase
{
    private Classroom $classroom;

    private CalendarOccurrence $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-09T09:00:00-03:00'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(AttendanceDemoSeeder::class);
        $this->classroom = Classroom::whereRelation('offering', 'code', 'DEMO-T10-CHAMADA')->sole();
        $this->date = CalendarEvent::where('public_id', AttendanceDemoSeeder::EVENT_KEY)->sole()->occurrences()->sole();
    }

    private function staff(string $code, ?int $classroom = null): AccessAssignment
    {
        $assignment = AccessAssignment::whereRelation('user', 'demo_code', $code)
            ->when(in_array($code, ['ana', 'gabi'], true), fn ($query) => $query->where('classroom_id', $classroom ?? $this->classroom->id))
            ->sole();
        $this->activate($assignment);

        return $assignment;
    }

    private function activate(AccessAssignment $assignment): void
    {
        $context = new AccessContext($assignment->user_id, 'assignment', $assignment->id);
        $this->actingAs($assignment->user)->withSession([AccessControl::SESSION_KEY => $context->toArray()]);
    }

    private function listing(string $action, ?CalendarOccurrence $date = null, ?Classroom $classroom = null, array $extra = []): string
    {
        $date ??= $this->date;
        $parameters = ['event' => $date->event->public_id, 'occurrence' => $date->public_id];
        if ($action !== 'index') {
            $parameters['classroom'] = ($classroom ?? $this->classroom)->id;
        }

        return route('calendar.attendance.'.$action, $parameters + $extra);
    }

    private function generate(?CalendarOccurrence $date = null, ?Classroom $classroom = null): AttendanceList
    {
        $classroom ??= $this->classroom;
        $this->post($this->listing('store', $date, $classroom))
            ->assertRedirect($this->listing('show', $date, $classroom, ['region' => $classroom->region_id]));

        return ($date ?? $this->date)->attendanceLists()->where('classroom_id', $classroom->id)->sole();
    }

    private function enrollment(string $student): Enrollment
    {
        return Enrollment::where('classroom_id', $this->classroom->id)->whereRelation('dependent', 'reference', 'DEMO-T21-'.$student)->sole();
    }

    private function draftRows(AttendanceList $list, AttendanceStatus $status = AttendanceStatus::Present): array
    {
        return ['rows' => $list->marks()->get()->mapWithKeys(fn ($mark) => [
            $mark->id => ['status' => $status->value, 'version' => $mark->version],
        ])->all()];
    }

    private function revision(AttendanceList $list): array
    {
        return ['revision_token' => $list->revisionToken($list->marks()->get())];
    }

    public function test_roster_is_a_snapshot_of_real_enrollments_at_the_start_including_historic_members(): void
    {
        $bia = $this->enrollment('bia');
        $bia->update(['starts_at' => $this->date->starts_at, 'approved_at' => $this->date->starts_at, 'ends_at' => $this->date->ends_at]);
        $davi = $this->enrollment('davi');
        $davi->update(['ends_at' => $this->date->starts_at]);
        $legacy = Person::create(['reference' => 'DEMO-T21-LEGADO', 'name' => 'Aluno vinculado apenas na prévia']);
        ClassroomPersonLink::create(['person_id' => $legacy->id, 'classroom_id' => $this->classroom->id, 'starts_at' => now()->subDay()]);

        $teacher = $this->staff('ana');
        $this->get(route('calendar.occurrences.show', ['event' => $this->date->event->public_id, 'occurrence' => $this->date->public_id]))
            ->assertOk()->assertSee('Chamadas por turma');
        $filters = ['region' => $teacher->region_id, 'month' => '2026-12', 'calendar' => 'classroom:'.$this->classroom->id];
        $this->get($this->listing('create', extra: $filters))->assertOk()->assertSee('1 aluno com matrícula vigente')
            ->assertSee(e($this->listing('index', extra: $filters)), false);
        $list = $this->generate();
        $this->generate();
        $entry = $list->marks()->sole();
        $this->assertSame($bia->dependent_person_id, $entry->person_id);
        $this->assertSame($bia->id, $entry->pivot->enrollment_id);
        $this->assertSame(AttendanceStatus::Unmarked, $entry->status);
        $this->assertDatabaseCount('attendance_lists', 1);
        $this->assertDatabaseCount('attendance_marks', 1);
        $this->get($this->listing('show'))->assertOk()->assertSee('Bia Exemplo')->assertDontSee('Davi Exemplo')
            ->assertDontSee($legacy->name)->assertDontSee('Fechar chamada')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_the_roster_opens_at_start_closes_after_end_and_rejects_a_cancelled_occurrence(): void
    {
        $this->staff('renata');
        $key = (string) Str::uuid();
        $this->post(route('calendar.store'), [
            'request_key' => $key, 'origin_scope' => 'region:'.$this->classroom->region_id, 'title' => 'Série fictícia de chamada',
            'audience' => 'community', 'mandatory' => '0', 'timezone' => 'America/Sao_Paulo',
            'starts_at' => '2026-12-10T09:00', 'ends_at' => '2026-12-10T10:00', 'frequency' => 'weekly', 'occurrence_count' => 2,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $event = CalendarEvent::where('public_id', $key)->sole();
        [$cancelled, $upcoming] = $event->occurrences()->orderBy('position')->get()->all();
        $this->post(route('calendar.occurrences.cancel.store', ['event' => $key, 'occurrence' => $cancelled->public_id]), [
            'request_key' => (string) Str::uuid(), 'revision' => 0, 'reason' => 'Cancelamento fictício da primeira data.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->staff('ana');
        $this->get($this->listing('index', $cancelled))->assertOk()->assertSee('Ocorrência cancelada')->assertDontSee('Gerar chamada');
        $this->get($this->listing('index', $upcoming))->assertOk()->assertSee('Chamada agendada')->assertDontSee('Gerar chamada');
        $this->post($this->listing('store', $upcoming))->assertStatus(409);
        $this->travelTo(Carbon::parse('2026-12-17T09:00:00-03:00'));
        $this->post($this->listing('store', $cancelled))->assertStatus(409);
        $list = $this->generate($upcoming);
        $this->post($this->listing('save', $upcoming), $this->draftRows($list))->assertRedirect();
        $this->post($this->listing('close', $upcoming), $this->revision($list))->assertStatus(409);
        $this->travelTo(Carbon::parse('2026-12-17T10:00:00-03:00'));
        $this->post($this->listing('close', $upcoming), $this->revision($list))->assertRedirect();
        $this->assertTrue($list->fresh()->isClosed());
        $this->assertDatabaseCount('attendance_lists', 1);
    }

    public function test_auxiliary_can_save_draft_but_only_a_teacher_closes_an_entire_reviewed_list(): void
    {
        $assistant = $this->staff('gabi');
        $list = $this->generate();
        $this->get($this->listing('edit'))->assertOk()->assertSee('Salvar rascunho')->assertSee('Falta justificada');
        $this->post($this->listing('save'), $this->draftRows($list, AttendanceStatus::Excused))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($assistant->user_id, $list->marks()->firstOrFail()->marked_by);
        $this->post($this->listing('close'), $this->revision($list))->assertForbidden();
        $this->assertSame(0, AttendanceMark::finalized()->count());
        $teacher = $this->staff('ana');
        $mark = $list->marks()->firstOrFail();
        $stale = $this->revision($list);
        $this->post($this->listing('save'), ['rows' => [$mark->id => ['status' => 'unmarked', 'version' => $mark->version]]])->assertRedirect();
        $this->post($this->listing('close'), $this->revision($list))->assertStatus(409);
        $this->post($this->listing('save'), $this->draftRows($list))->assertRedirect();
        $this->post($this->listing('close'), $stale)->assertStatus(409);
        $token = $this->revision($list);
        $this->post($this->listing('close'), $token)->assertRedirect();
        $this->post($this->listing('close'), $token)->assertRedirect();
        $this->assertSame($teacher->user_id, $list->fresh()->closed_by);
        $this->assertSame(2, AttendanceMark::finalized()->where('status', AttendanceStatus::Present)->count());
        $this->assertSame(1, DB::table('audit_events')->where(['action' => AuditAction::AttendanceListClosed->value,
            'result' => 'succeeded', 'resource_id' => $list->id])->count());
    }

    public function test_scope_is_checked_for_reads_drafts_and_new_members_in_every_context(): void
    {
        $teacher = $this->staff('ana');
        $list = $this->generate();
        $forged = $this->draftRows($list);
        $forged['rows'][99999999] = ['status' => 'present', 'version' => 0];
        $this->post($this->listing('save'), $forged)->assertNotFound();
        $this->assertSame(2, $list->marks()->where('status', AttendanceStatus::Unmarked)->count());

        $neighboring = Classroom::where('local_unit_id', $this->classroom->local_unit_id)
            ->whereRelation('offering', 'code', 'OFERTA-DEMO')->oldest('id')->firstOrFail();
        $this->get($this->listing('index'))->assertOk()->assertSee($this->classroom->name)
            ->assertDontSee($this->listing('create', classroom: $neighboring));
        $this->post($this->listing('store', classroom: $neighboring))->assertNotFound();
        $this->staff('ana', $neighboring->id);
        $this->get($this->listing('show'))->assertNotFound();

        $coordinator = $teacher->replicate();
        $coordinator->role = 'coordinator';
        $coordinator->save();
        $this->activate($coordinator);
        $this->get($this->listing('show'))->assertOk()->assertSee('Bia Exemplo')->assertDontSee('Lançar presença');
        $this->post($this->listing('save'), $this->draftRows($list))->assertForbidden();

        $link = GuardianLink::where('guardian_person_id', $teacher->user->person_id)->sole();
        $this->withSession([AccessControl::SESSION_KEY => (new AccessContext($teacher->user_id, 'family', $link->id))->toArray()]);
        $this->get($this->listing('show'))->assertForbidden();
        $this->staff('fabio');
        $this->get($this->listing('index'))->assertForbidden();
    }

    public function test_a_closed_mark_has_an_idempotent_correction_with_author_previous_state_and_private_reason(): void
    {
        $this->staff('gabi');
        $list = $this->generate();
        $this->post($this->listing('save'), $this->draftRows($list, AttendanceStatus::Absent))->assertRedirect();
        $teacher = $this->staff('ana');
        $this->post($this->listing('close'), $this->revision($list))->assertRedirect();
        $mark = $list->marks()->firstOrFail();
        $key = ['mark' => $mark->id];
        $url = $this->listing('correct', extra: $key);
        $fields = ['request_key' => (string) Str::uuid(), 'version' => $mark->version, 'status' => 'excused', 'reason' => 'Justificativa apresentada à coordenação.'];
        $this->get($this->listing('correction', extra: $key))->assertOk()->assertSee('Motivo da correção');
        $this->post($url, ['reason' => ''] + $fields)->assertSessionHasErrors('reason');
        $history = $this->listing('history', extra: ['region' => $this->classroom->region_id]);
        $this->post($url, $fields)->assertRedirect($history)->assertSessionHasNoErrors();
        $this->post($url, $fields)->assertRedirect($history);
        $this->post($url, ['request_key' => (string) Str::uuid(), 'status' => 'present'] + $fields)->assertStatus(409);
        $this->post($this->listing('save'), $this->draftRows($list))->assertStatus(409);
        $correction = AttendanceCorrection::sole();
        $this->assertSame(AttendanceStatus::Absent, $correction->previous_status);
        $this->assertSame(AttendanceStatus::Excused, $mark->fresh()->status);
        $this->assertSame($teacher->user_id, $correction->corrected_by);
        $this->assertSame($mark->marked_by, $mark->fresh()->marked_by);
        $this->assertNotSame($fields['reason'], $correction->getRawOriginal('reason'));
        $this->assertSame($fields['reason'], $correction->reason);
        $this->get($this->listing('history'))->assertOk()->assertSee('Falta para Falta justificada')->assertSee('Ana Exemplo')->assertSee($fields['reason']);
    }

    public function test_a_student_in_two_classes_has_one_finalized_presence_and_cannot_be_overwritten_through_a_draft(): void
    {
        $teacher = $this->staff('ana');
        $first = $this->generate();
        $otherClassroom = $this->secondClassroom();
        $alternate = $teacher->replicate();
        $alternate->classroom_id = $otherClassroom->id;
        $alternate->save();
        $this->activate($alternate);
        $second = $this->generate(classroom: $otherClassroom);
        $shared = $second->marks()->sole();
        $this->assertTrue($first->marks()->whereKey($shared->id)->exists());
        $this->assertTrue($second->marks()->whereKey($shared->id)->exists());
        $this->post($this->listing('save', classroom: $otherClassroom), $this->draftRows($second))->assertRedirect();
        $this->post($this->listing('close', classroom: $otherClassroom), $this->revision($second))->assertRedirect();
        $this->activate($teacher);
        $this->get($this->listing('edit'))->assertOk()->assertSee('Marcações finalizadas')->assertDontSee('id="rows.'.$shared->id.'.status"', false);
        $this->post($this->listing('save'), $this->draftRows($first, AttendanceStatus::Absent))->assertStatus(409);
        $unshared = $first->marks()->where('attendance_marks.id', '<>', $shared->id)->sole();
        $this->post($this->listing('save'), ['rows' => [$unshared->id => ['status' => 'absent', 'version' => $unshared->version]]])->assertRedirect();
        $this->post($this->listing('close'), $this->revision($first))->assertRedirect();
        $this->assertSame(2, AttendanceMark::finalized()->count());
        $this->assertSame(1, AttendanceMark::finalized()->where('status', AttendanceStatus::Present)->count());
        $this->assertDatabaseCount('attendance_list_members', 3);
        $this->assertDatabaseCount('attendance_marks', 2);
    }

    public function test_database_rejects_a_second_mark_for_the_same_person_and_occurrence(): void
    {
        $this->staff('ana');
        $mark = $this->generate()->marks()->firstOrFail();
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23505');
        AttendanceMark::create(['occurrence_id' => $this->date->id, 'person_id' => $mark->person_id]);
    }

    private function secondClassroom(): Classroom
    {
        $offering = $this->classroom->offering;
        $module = CurriculumModule::create(['region_id' => $offering->region_id, 'curriculum_edition_id' => $offering->curriculum_edition_id,
            'code' => 'DEMO-T21-SEGUNDO', 'name' => 'Outro módulo fictício', 'position' => 2, 'lesson_count' => 12]);
        $otherOffering = $offering->replicate()->forceFill(['code' => 'DEMO-T10-CHAMADA-2', 'curriculum_module_id' => $module->id]);
        $otherOffering->save();
        $otherClassroom = $this->classroom->replicate()->forceFill(['name' => 'Outra turma de chamada', 'module_offering_id' => $otherOffering->id]);
        $otherClassroom->save();

        $source = $this->enrollment('bia');
        $request = EnrollmentRequest::findOrFail($source->enrollment_request_id)->replicate()->forceFill([
            'classroom_id' => $otherClassroom->id, 'module_offering_id' => $otherOffering->id,
        ]);
        $request->save();
        $enrollment = $source->replicate()->forceFill(['classroom_id' => $otherClassroom->id, 'module_offering_id' => $otherOffering->id,
            'curriculum_module_id' => $module->id, 'enrollment_request_id' => $request->id]);
        $enrollment->save();

        return $otherClassroom;
    }
}
