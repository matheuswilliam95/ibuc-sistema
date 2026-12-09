<?php

namespace App\Attendance;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AbsenceContact;
use App\Models\AttendanceLesson;
use App\Models\AttendanceList;
use App\Models\AttendanceMark;
use App\Models\CalendarOccurrence;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LessonAttendance
{
    public function __construct(private readonly AttendanceAccess $access) {}

    public static function canRecord(CalendarOccurrence $date, AttendanceList $list): bool
    {
        return $list->isClosed() && $date->allowsAttendance() && $date->ends_at <= now() && $date->event->mandatory;
    }

    /** @return array{CalendarOccurrence, Classroom, AttendanceList} */
    public function roster(User $actor, AccessContext $context, string $event, string $occurrence, int $classroom, bool $lock = false): array
    {
        abort_unless($this->access->canManage($actor, $context), 403);
        $date = $this->access->date($actor, $context, $event, $occurrence, lock: $lock);
        $classes = $this->access->classrooms($actor, $context, $date->event);
        $class = ($lock ? $classes->lockForUpdate() : $classes)->with('offering.module')->findOrFail($classroom);
        $list = $date->attendanceLists()->where('classroom_id', $classroom)->firstOrFail();
        abort_unless(self::canRecord($date, $list), 409, 'Vincule somente uma lição realizada com chamada fechada e participação obrigatória.');

        return [$date, $class, $list];
    }

    public function record(User $actor, AccessContext $context, string $event, string $occurrence, int $classroom, int $number): void
    {
        DB::transaction(function () use ($actor, $context, $event, $occurrence, $classroom, $number) {
            [$date, $class, $list] = $this->roster($actor, $context, $event, $occurrence, $classroom, lock: true);
            $current = $list->lesson()->first();
            if ($current) {
                abort_unless($current->number === $number, 409, 'Esta chamada já está vinculada a uma lição.');

                return;
            }

            if ($number < 1 || $number > $class->offering->module->lesson_count) {
                throw ValidationException::withMessages(['number' => 'Escolha um número de lição do módulo desta turma.']);
            }
            if (AttendanceLesson::where('classroom_id', $classroom)->where('number', $number)->exists()) {
                throw ValidationException::withMessages(['number' => 'Esta lição já tem uma chamada vinculada nesta turma.']);
            }
            $lesson = $list->lesson()->create([
                'occurrence_id' => $date->id, 'classroom_id' => $classroom, 'module_offering_id' => $class->module_offering_id,
                'number' => $number, 'recorded_by' => $actor->id, 'assignment_id' => $context->id, 'recorded_at' => now(),
            ]);

            // The roster and any corrections to its marks are serialized by the calendar event lock.
            foreach ($list->marks()->where('status', AttendanceStatus::Absent)->pluck('attendance_marks.id') as $markId) {
                $this->openContact($lesson, $markId);
            }
            AuditTrail::record(AuditAction::AttendanceLessonRecorded, $actor->id, $lesson->id, $class, $context);
        }, 3);
    }

    public function syncCorrection(AttendanceMark $mark): void
    {
        if ($mark->status !== AttendanceStatus::Absent) {
            AbsenceContact::where('attendance_mark_id', $mark->id)->whereNull('withdrawn_at')->update(['withdrawn_at' => now()]);

            return;
        }

        // A shared T21 mark may be corrected from another closed roster for the same occurrence.
        $lesson = AttendanceLesson::whereIn('attendance_list_id', $mark->lists()->select('attendance_lists.id'))->oldest('id')->first();
        if ($lesson) {
            $this->openContact($lesson, $mark->id);
        }
    }

    private function openContact(AttendanceLesson $lesson, int $markId): void
    {
        $contact = AbsenceContact::firstOrCreate(['attendance_mark_id' => $markId], [
            'attendance_list_id' => $lesson->attendance_list_id, 'opened_at' => now(),
        ]);
        if ($contact->withdrawn_at !== null) {
            $contact->update(['withdrawn_at' => null]);
        }
    }
}
