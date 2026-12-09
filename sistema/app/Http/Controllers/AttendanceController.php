<?php

namespace App\Http\Controllers;

use App\Attendance\AttendanceAccess;
use App\Attendance\AttendanceStatus;
use App\Attendance\AttendanceWorkflow;
use App\Attendance\LessonAttendance;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Calendar\CalendarPages;
use App\Models\AttendanceList;
use App\Models\Person;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class AttendanceController extends Controller
{
    private const PAGE_SIZE = 24;

    public function __construct(
        private readonly CalendarPages $pages,
        private readonly AttendanceAccess $access,
        private readonly AttendanceWorkflow $workflow,
        private readonly LessonAttendance $lessons,
    ) {}

    public function index(Request $request, string $event, string $occurrence): View
    {
        $data = $this->datePage($request, $event, $occurrence, 'Chamadas da ocorrência');
        $classes = $this->access->classrooms($request->user(), $data['currentContext'], $data['date']->event)
            ->with('localUnit')->orderBy('name')->orderBy('id')->get();
        $lists = $data['date']->attendanceLists()->whereIn('classroom_id', $classes->modelKeys())->get()->keyBy('classroom_id');

        return view('calendar.attendance.index', $data + compact('classes', 'lists'));
    }

    public function create(Request $request, string $event, string $occurrence, int $classroom): View|RedirectResponse
    {
        $data = $this->classroomPage($request, $event, $occurrence, $classroom, 'Gerar chamada', loadList: false);
        abort_unless($data['canDraft'], 403);
        abort_unless($data['date']->canTakeAttendance(), 409);
        if ($data['date']->attendanceLists()->where('classroom_id', $classroom)->exists()) {
            return redirect()->route('calendar.attendance.show', $data['routeKeys'] + $data['filters']);
        }
        $eligible = $this->access->eligibleEnrollments($data['date'], $data['class'])->distinct()->count('dependent_person_id');

        return view('calendar.attendance.create', $data + compact('eligible'));
    }

    public function store(Request $request, string $event, string $occurrence, int $classroom): RedirectResponse
    {
        $data = $this->pages->data($request, 'Gerar chamada');
        $this->workflow->generate($request->user(), $data['currentContext'], $event, $occurrence, $classroom);

        return redirect()->route('calendar.attendance.show', compact('event', 'occurrence', 'classroom') + $data['filters']);
    }

    public function show(Request $request, string $event, string $occurrence, int $classroom): View
    {
        $data = $this->classroomPage($request, $event, $occurrence, $classroom, 'Chamada da turma');
        $list = $data['list'];
        $completeList = $list->marks()->get(['attendance_marks.id', 'attendance_marks.status', 'attendance_marks.version']);
        $totals = $completeList->countBy(fn ($mark) => $mark->status->value);
        $canClose = $data['canManage'] && $data['date']->canTakeAttendance() && ! $data['date']->ends_at->isFuture()
            && ! $list->isClosed() && $completeList->isNotEmpty() && ! $totals->has(AttendanceStatus::Unmarked->value);
        $token = $canClose ? $list->revisionToken($completeList) : null;
        $marks = $this->marksPage($list, $data['filters']);
        $lesson = $list->lesson;
        $canRecordLesson = $data['canManage'] && LessonAttendance::canRecord($data['date'], $list);
        AuditTrail::record(AuditAction::AttendanceListViewed, $request->user()->id, $list->id, $data['class'], $data['currentContext']);

        return view('calendar.attendance.show', $data + compact('totals', 'canClose', 'token', 'marks', 'lesson', 'canRecordLesson'));
    }

    public function lesson(Request $request, string $event, string $occurrence, int $classroom): View|RedirectResponse
    {
        $data = $this->pages->data($request, 'Vincular lição realizada');
        $routeKeys = compact('event', 'occurrence', 'classroom');
        [$date, $class, $list] = $this->lessons->roster($request->user(), $data['currentContext'], $event, $occurrence, $classroom);
        if ($list->lesson()->exists()) {
            return redirect()->route('calendar.attendance.show', $routeKeys + $data['filters']);
        }

        return view('calendar.attendance.lesson', $data + compact('date', 'class', 'routeKeys'));
    }

    public function recordLesson(Request $request, string $event, string $occurrence, int $classroom): RedirectResponse
    {
        $data = $this->pages->data($request, 'Vincular lição realizada');
        $fields = $request->validate(['number' => ['required', 'integer', 'min:1', 'max:1000']],
            ['number.required' => 'Informe o número da lição realizada.']);
        $this->lessons->record($request->user(), $data['currentContext'], $event, $occurrence, $classroom, (int) $fields['number']);

        return redirect()->route('calendar.attendance.show', compact('event', 'occurrence', 'classroom') + $data['filters'])
            ->with('status', 'Lição vinculada à chamada.');
    }

    public function edit(Request $request, string $event, string $occurrence, int $classroom): View
    {
        $data = $this->classroomPage($request, $event, $occurrence, $classroom, 'Lançar presença');
        abort_unless($data['canDraft'], 403);
        abort_unless($data['date']->canTakeAttendance() && ! $data['list']->isClosed(), 409);
        $marks = $this->marksPage($data['list'], $data['filters'], withClosure: true);

        return view('calendar.attendance.edit', $data + compact('marks'));
    }

    public function save(Request $request, string $event, string $occurrence, int $classroom): RedirectResponse
    {
        $data = $this->pages->data($request, 'Lançar presença');
        $fields = $request->validate([
            'marks_page' => ['sometimes', 'integer', 'min:1'],
            'rows' => ['required', 'array', 'min:1', 'max:'.self::PAGE_SIZE],
            'rows.*' => ['required', 'array:status,version'],
            'rows.*.status' => ['required', Rule::enum(AttendanceStatus::class)],
            'rows.*.version' => ['required', 'integer', 'min:0'],
        ]);
        foreach (array_keys($fields['rows']) as $id) {
            abort_unless(filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]), 404);
        }
        $this->workflow->save($request->user(), $data['currentContext'], $event, $occurrence, $classroom, $fields['rows']);
        $filters = Arr::only($fields, ['marks_page']) + $data['filters'];

        return redirect()->route('calendar.attendance.show', compact('event', 'occurrence', 'classroom') + $filters)
            ->with('status', 'Marcações salvas.');
    }

    public function close(Request $request, string $event, string $occurrence, int $classroom): RedirectResponse
    {
        $data = $this->pages->data($request, 'Fechar chamada');
        $fields = $request->validate(['revision_token' => ['required', 'string', 'size:64']]);
        $this->workflow->close($request->user(), $data['currentContext'], $event, $occurrence, $classroom, $fields['revision_token']);

        return redirect()->route('calendar.attendance.show', compact('event', 'occurrence', 'classroom') + $data['filters'])
            ->with('status', 'Chamada fechada.');
    }

    public function correction(Request $request, string $event, string $occurrence, int $classroom, int $mark): View
    {
        $data = $this->classroomPage($request, $event, $occurrence, $classroom, 'Corrigir presença');
        abort_unless($data['canManage'], 403);
        abort_unless($data['date']->canTakeAttendance() && $data['list']->isClosed(), 409);
        $entry = $data['list']->marks()->with('person:id,name')->whereKey($mark)->firstOrFail();

        return view('calendar.attendance.correction', $data + compact('entry'));
    }

    public function correct(Request $request, string $event, string $occurrence, int $classroom, int $mark): RedirectResponse
    {
        $data = $this->pages->data($request, 'Corrigir presença');
        $fields = $request->validate([
            'request_key' => ['required', 'uuid'], 'version' => ['required', 'integer', 'min:1'],
            'status' => ['required', Rule::enum(AttendanceStatus::class)->except(AttendanceStatus::Unmarked)],
            'reason' => ['required', 'string', 'between:3,300'],
        ], ['reason.required' => 'Informe o motivo da correção.', 'reason.between' => 'Use entre 3 e 300 caracteres para o motivo.']);
        $this->workflow->correct($request->user(), $data['currentContext'], $event, $occurrence, $classroom, $mark, $fields);

        return redirect()->route('calendar.attendance.history', compact('event', 'occurrence', 'classroom') + $data['filters'])
            ->with('status', 'Correção registrada.');
    }

    public function history(Request $request, string $event, string $occurrence, int $classroom): View
    {
        $data = $this->classroomPage($request, $event, $occurrence, $classroom, 'Histórico da chamada');
        $corrections = $data['list']->corrections()->with(['mark.person:id,name', 'author:id,name'])
            ->latest('id')->simplePaginate(15)->appends(Arr::except($data['filters'], ['page']));
        AuditTrail::record(AuditAction::AttendanceListViewed, $request->user()->id, $data['list']->id, $data['class'], $data['currentContext']);

        return view('calendar.attendance.history', $data + compact('corrections'));
    }

    private function datePage(Request $request, string $event, string $occurrence, string $title): array
    {
        $data = $this->pages->data($request, $title);
        $actor = $request->user();
        $context = $data['currentContext'];
        $date = $this->access->date($actor, $context, $event, $occurrence);
        $canManage = $this->access->canManage($actor, $context);
        $canDraft = $canManage || $this->access->canDraft($actor, $context);

        return $data + compact('date', 'canDraft', 'canManage') + ['routeKeys' => compact('event', 'occurrence')];
    }

    private function classroomPage(Request $request, string $event, string $occurrence, int $classroom, string $title, bool $loadList = true): array
    {
        $data = $this->datePage($request, $event, $occurrence, $title);
        $data['routeKeys']['classroom'] = $classroom;
        $data['filters'] += $request->validate(['marks_page' => ['sometimes', 'integer', 'min:1']]);
        $date = $data['date'];
        $class = $this->access->classrooms($request->user(), $data['currentContext'], $date->event)->with('localUnit')->findOrFail($classroom);
        $list = $loadList ? $date->attendanceLists()->where('classroom_id', $classroom)->firstOrFail() : null;

        return $data + compact('class', 'list');
    }

    private function marksPage(AttendanceList $list, array $filters, bool $withClosure = false): Paginator
    {
        $marks = $list->marks()->with('person:id,name')
            ->orderBy(Person::select('name')->whereColumn('people.id', 'attendance_marks.person_id'))
            ->orderBy('attendance_marks.id');
        if ($withClosure) {
            $marks->withClosure();
        }

        return $marks->simplePaginate(self::PAGE_SIZE, pageName: 'marks_page')->appends(Arr::except($filters, ['marks_page']));
    }
}
