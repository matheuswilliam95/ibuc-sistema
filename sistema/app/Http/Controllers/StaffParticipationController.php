<?php

namespace App\Http\Controllers;

use App\Announcements\Inbox;
use App\Attendance\AttendanceStatus;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Calendar\CalendarPages;
use App\Calendar\MeetingMinutes;
use App\Calendar\StaffOccurrenceAccess;
use App\Calendar\StaffParticipationWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class StaffParticipationController extends Controller
{
    private const PAGE_SIZE = 24;

    public function __construct(
        private readonly CalendarPages $pages,
        private readonly StaffOccurrenceAccess $access,
        private readonly StaffParticipationWorkflow $workflow,
        private readonly Inbox $inbox,
    ) {}

    public function index(Request $request, string $event, string $occurrence): View
    {
        $data = $this->pages->staffOccurrence($request, 'Equipe na ocorrência', $event, $occurrence);
        $date = $data['date'];
        $members = $date->staffParticipations()->with(['user:id,name', 'assignment'])->oldest('id')
            ->simplePaginate(self::PAGE_SIZE)->appends(Arr::except($data['filters'], ['page']));
        $canPublishMinutes = MeetingMinutes::canPublish($date);
        AuditTrail::record(AuditAction::StaffRosterViewed, $request->user()->id, $date->id, $date->event->origin(), $data['currentContext']);

        return view('calendar.staff.index', $data + compact('members', 'canPublishMinutes'));
    }

    public function settings(Request $request, string $event, string $occurrence): View
    {
        $data = $this->pages->staffOccurrence($request, 'Inscrições da equipe', $event, $occurrence);
        abort_unless($data['date']->acceptsRegistration(), 409);

        return view('calendar.staff.settings', $data);
    }

    public function configure(Request $request, string $event, string $occurrence): RedirectResponse
    {
        $data = $this->pages->staffOccurrence($request, 'Inscrições da equipe', $event, $occurrence);
        $fields = $request->validate(['enabled' => ['required', 'boolean']]);
        $this->workflow->configure($request->user(), $data['currentContext'], $event, $occurrence, (bool) $fields['enabled']);

        return redirect()->route('calendar.staff.index', $data['routeKeys'] + $data['filters'])->with('status', 'Inscrições da equipe atualizadas.');
    }

    public function invitation(Request $request, string $event, string $occurrence): View
    {
        $data = $this->pages->staffOccurrence($request, 'Convocar colaborador', $event, $occurrence);
        $date = $data['date'];
        abort_unless($date->acceptsRegistration(), 409);
        $assignments = $this->access->currentEligibleAssignments($date)->whereNotIn('user_id', $date->staffParticipations()->select('user_id'))
            ->with(['user:id,name', 'localUnit:id,name', 'classroom:id,name'])->orderBy('id')->get()->sortBy('user.name', SORT_NATURAL);

        return view('calendar.staff.invitation', $data + compact('assignments'));
    }

    public function invite(Request $request, string $event, string $occurrence): RedirectResponse
    {
        $data = $this->pages->staffOccurrence($request, 'Convocar colaborador', $event, $occurrence);
        $fields = $request->validate(['assignment' => ['required', 'integer', 'min:1']], ['assignment.required' => 'Selecione um colaborador elegível.']);
        $this->workflow->invite($request->user(), $data['currentContext'], $event, $occurrence, (int) $fields['assignment']);

        return redirect()->route('calendar.staff.index', $data['routeKeys'] + $data['filters'])->with('status', 'Convocação registrada.');
    }

    public function mine(Request $request, string $event, string $occurrence): View
    {
        $data = $this->pages->staffOccurrence($request, 'Minha participação', $event, $occurrence, organizer: false);
        $actor = $request->user();
        $context = $data['currentContext'];
        $date = $data['date'];
        $member = $this->access->personalParticipation($actor, $context, $date);
        $canRegister = $this->access->canRegister($actor, $context, $date);
        abort_unless($member || $canRegister, 404);
        $decisions = $this->inbox->visible($actor, $context)
            ->whereHas('version', fn ($version) => $version->whereRelation('announcement', 'meeting_occurrence_id', $date->id))
            ->with(['version.announcement', 'participants.obligation.confirmation'])->latest('id')->simplePaginate(18)
            ->appends(Arr::except($data['filters'], ['page']));

        return view('calendar.staff.mine', $data + compact('member', 'canRegister', 'decisions'));
    }

    public function register(Request $request, string $event, string $occurrence): RedirectResponse
    {
        $data = $this->pages->staffOccurrence($request, 'Minha participação', $event, $occurrence, organizer: false);
        $this->workflow->register($request->user(), $data['currentContext'], $event, $occurrence);

        return redirect()->route('calendar.staff.mine', $data['routeKeys'] + $data['filters'])->with('status', 'Participação inscrita.');
    }

    public function attendance(Request $request, string $event, string $occurrence): View
    {
        $data = $this->pages->staffOccurrence($request, 'Lançar presença da equipe', $event, $occurrence);
        $date = $data['date'];
        abort_unless($date->canTakeAttendance(), 409);
        $members = $date->staffParticipations()->whereIn('assignment_id', $this->access->assignmentsAtOccurrence($date)->select('id'))
            ->with('user:id,name')->oldest('id')->simplePaginate(self::PAGE_SIZE)->appends(Arr::except($data['filters'], ['page']));
        AuditTrail::record(AuditAction::StaffRosterViewed, $request->user()->id, $date->id, $date->event->origin(), $data['currentContext']);

        return view('calendar.staff.attendance', $data + compact('members'));
    }

    public function saveAttendance(Request $request, string $event, string $occurrence): RedirectResponse
    {
        $data = $this->pages->staffOccurrence($request, 'Lançar presença da equipe', $event, $occurrence);
        $fields = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:'.self::PAGE_SIZE],
            'rows.*' => ['required', 'array:status,version'],
            'rows.*.status' => ['required', Rule::enum(AttendanceStatus::class)],
            'rows.*.version' => ['required', 'integer', 'min:0'],
        ]);
        foreach (array_keys($fields['rows']) as $id) {
            abort_unless(filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]), 404);
        }
        $this->workflow->recordAttendance($request->user(), $data['currentContext'], $event, $occurrence, $fields['rows']);

        return redirect()->route('calendar.staff.index', $data['routeKeys'] + $data['filters'])->with('status', 'Presenças da equipe salvas.');
    }
}
