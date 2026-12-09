<?php

namespace App\Attendance;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceMark;
use App\Models\CalendarOccurrence;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

final class AttendanceWorkflow
{
    public function __construct(private readonly AttendanceAccess $access, private readonly LessonAttendance $lessons) {}

    public function generate(User $actor, AccessContext $context, string $event, string $occurrence, int $classroom): void
    {
        $this->mutate($actor, $context, $event, $occurrence, $classroom, false, function (CalendarOccurrence $date, Classroom $class) use ($actor, $context) {
            if ($date->attendanceLists()->where('classroom_id', $class->id)->exists()) {
                return;
            }
            $enrollments = $this->access->eligibleEnrollments($date, $class)->orderBy('id')->get()->unique('dependent_person_id');
            abort_if($enrollments->isEmpty(), 409, 'A turma não tinha alunos com matrícula vigente no início desta ocorrência.');
            $list = $date->attendanceLists()->create(['classroom_id' => $class->id, 'generated_by' => $actor->id, 'generated_at' => now()]);
            $people = $enrollments->pluck('dependent_person_id');
            $marks = $date->attendanceMarks()->whereIn('person_id', $people)->pluck('id', 'person_id');
            $missing = $people->reject(fn (int $person) => $marks->has($person));
            foreach ($missing->chunk(500) as $chunk) {
                AttendanceMark::insert($chunk->map(fn (int $person) => ['occurrence_id' => $date->id, 'person_id' => $person])->all());
            }
            $marks = $date->attendanceMarks()->whereIn('person_id', $people)->pluck('id', 'person_id');
            $members = $enrollments->map(fn (Enrollment $enrollment) => [
                'attendance_list_id' => $list->id, 'attendance_mark_id' => $marks[$enrollment->dependent_person_id],
                'occurrence_id' => $date->id, 'classroom_id' => $class->id, 'person_id' => $enrollment->dependent_person_id,
                'enrollment_id' => $enrollment->id,
            ]);
            foreach ($members->chunk(250) as $chunk) {
                DB::table('attendance_list_members')->insert($chunk->all());
            }
            AuditTrail::record(AuditAction::AttendanceListGenerated, $actor->id, $list->id, $class, $context);
        });
    }

    public function save(User $actor, AccessContext $context, string $event, string $occurrence, int $classroom, array $rows): void
    {
        $this->mutate($actor, $context, $event, $occurrence, $classroom, false, function (CalendarOccurrence $date, Classroom $class) use ($actor, $context, $rows) {
            $list = $date->attendanceLists()->where('classroom_id', $class->id)->firstOrFail();
            abort_if($list->isClosed(), 409, 'A chamada fechada exige o formulário de correção.');
            $marks = $list->marks()->whereKey(array_keys($rows))->withClosure()->get()->keyBy('id');
            abort_unless($marks->count() === count($rows), 404);
            $changed = false;
            foreach ($rows as $id => $fields) {
                $mark = $marks[$id];
                $status = AttendanceStatus::from($fields['status']);
                if ($mark->status === $status) {
                    continue;
                }
                abort_if($mark->is_finalized || $mark->version !== (int) $fields['version'], 409,
                    'A marcação mudou ou já foi finalizada. Atualize a chamada antes de salvar.');
                $this->updateMark($mark, $status, $actor);
                $changed = true;
            }
            if ($changed) {
                AuditTrail::record(AuditAction::AttendanceDraftSaved, $actor->id, $list->id, $class, $context);
            }
        });
    }

    public function close(User $actor, AccessContext $context, string $event, string $occurrence, int $classroom, string $token): void
    {
        $this->mutate($actor, $context, $event, $occurrence, $classroom, true, function (CalendarOccurrence $date, Classroom $class) use ($actor, $context, $token) {
            $list = $date->attendanceLists()->where('classroom_id', $class->id)->firstOrFail();
            if ($list->isClosed()) {
                return;
            }
            abort_if($date->ends_at->isFuture(), 409, 'Feche a chamada depois do término da ocorrência.');
            $marks = $list->marks()->get();
            abort_if($marks->isEmpty() || $marks->contains('status', AttendanceStatus::Unmarked), 409, 'Preencha todas as marcações antes de fechar.');
            abort_unless(hash_equals($list->revisionToken($marks), $token), 409, 'As marcações mudaram. Confira a chamada atualizada.');
            $list->update(['closed_by' => $actor->id, 'closed_at' => now()]);
            AuditTrail::record(AuditAction::AttendanceListClosed, $actor->id, $list->id, $class, $context);
        });
    }

    public function correct(User $actor, AccessContext $context, string $event, string $occurrence, int $classroom, int $markId, array $fields): void
    {
        $this->mutate($actor, $context, $event, $occurrence, $classroom, true, function (CalendarOccurrence $date, Classroom $class) use ($actor, $context, $markId, $fields) {
            $list = $date->attendanceLists()->where('classroom_id', $class->id)->firstOrFail();
            abort_unless($list->isClosed(), 409, 'Use a edição da chamada enquanto ela estiver em rascunho.');
            $mark = $list->marks()->whereKey($markId)->firstOrFail();
            $status = AttendanceStatus::from($fields['status']);
            $previous = (int) $fields['version'];
            $reason = $fields['reason'];
            $existing = AttendanceCorrection::where('request_key', $fields['request_key'])->first();
            if ($existing) {
                abort_unless($existing->attendance_list_id === $list->id && $existing->attendance_mark_id === $mark->id
                    && $existing->corrected_by === $actor->id && $existing->assignment_id === $context->id
                    && $existing->previous_version === $previous && $existing->status === $status && $existing->reason === $reason,
                    409, 'Este envio já foi registrado. Abra um novo formulário.');

                return;
            }
            abort_unless($mark->version === $previous, 409, 'A marcação mudou. Confira o estado atual antes de corrigir.');
            abort_if($status === $mark->status || $status === AttendanceStatus::Unmarked, 409, 'Escolha outro estado de presença para a correção.');
            $entry = $list->corrections()->firstOrCreate(['request_key' => $fields['request_key']], [
                'attendance_mark_id' => $mark->id, 'previous_version' => $previous, 'previous_status' => $mark->status,
                'status' => $status, 'reason' => $reason, 'corrected_by' => $actor->id, 'assignment_id' => $context->id, 'corrected_at' => now(),
            ]);
            abort_unless($entry->wasRecentlyCreated, 409, 'Este envio já foi registrado. Abra um novo formulário.');
            $mark->update(['status' => $status, 'version' => $mark->version + 1]);
            $this->lessons->syncCorrection($mark);
            AuditTrail::record(AuditAction::AttendanceMarkCorrected, $actor->id, $entry->id, $class, $context);
        });
    }

    private function mutate(User $actor, AccessContext $context, string $event, string $occurrence, int $classroom, bool $requiresManager, Closure $operation): void
    {
        DB::transaction(function () use ($actor, $context, $event, $occurrence, $classroom, $requiresManager, $operation) {
            abort_unless($requiresManager ? $this->access->canManage($actor, $context) : $this->access->canDraft($actor, $context), 403);
            // Serialize rosters sharing marks and coordinate with calendar edits and cancellation.
            $date = $this->access->date($actor, $context, $event, $occurrence, lock: true);
            $class = $this->access->classrooms($actor, $context, $date->event)->findOrFail($classroom);
            abort_unless($date->canTakeAttendance(), 409, 'A chamada fica disponível a partir do início de uma ocorrência ativa.');
            $operation($date, $class);
        }, 3);
    }

    private function updateMark(AttendanceMark $mark, AttendanceStatus $status, User $actor): void
    {
        $marked = $status !== AttendanceStatus::Unmarked;
        $mark->update(['status' => $status, 'version' => $mark->version + 1,
            'marked_by' => $marked ? $actor->id : null, 'marked_at' => $marked ? now() : null]);
    }
}
