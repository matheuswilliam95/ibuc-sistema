<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Announcements\Audience;
use App\Attendance\AbsenceFollowups;
use App\Attendance\AttendanceAccess;
use App\Calendar\CalendarAccess;
use App\Calendar\CalendarPages;
use App\Calendar\CalendarScope;
use App\Calendar\CalendarStatus;
use App\Calendar\CalendarTime;
use App\Calendar\CalendarWorkflow;
use App\Calendar\RegistrationAccess;
use App\Calendar\SeriesFrequency;
use App\Calendar\StaffOccurrenceAccess;
use App\Models\CalendarOccurrence;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class CalendarEventController extends Controller
{
    public function __construct(
        private readonly AccessControl $permissions,
        private readonly CalendarAccess $access,
        private readonly CalendarWorkflow $workflow,
        private readonly CalendarPages $pages,
        private readonly RegistrationAccess $registrations,
        private readonly AttendanceAccess $attendance,
        private readonly StaffOccurrenceAccess $staff,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->pages->data($request, 'Agenda');
        $actor = $request->user();
        $context = $data['currentContext'];
        $selection = $this->selection($request, $data);
        $month = CalendarTime::month($data['filters']['month'] ?? null, $selection['timezone']);
        $data['filters'] += array_filter(['calendar' => $selection['selected'], 'month' => $month->format('Y-m')]);
        $events = CalendarOccurrence::whereIn('event_id', $this->access->events($context, $selection['activeScopes'])->select('id'))
            ->inMonth($month)->with(['event.series', 'revision'])->oldest('starts_at')->orderBy('id')->get()
            ->groupBy(fn (CalendarOccurrence $date) => max($date->starts_at->setTimezone($selection['timezone']), $month)->format('Y-m-d'));
        $canPublish = $this->permissions->permits($actor, $context, CalendarAccess::PUBLISH);
        $canComplement = $this->permissions->permits($actor, $context, CalendarAccess::COMPLEMENT);
        $canConfigure = $this->permissions->permits($actor, $context, CalendarAccess::CONFIGURE);
        $canReview = $this->access->reviewUnit($actor, $context) !== null;
        $canFollowUp = $context->kind === 'assignment' && $this->permissions->permits($actor, $context, AbsenceFollowups::MANAGE);

        return view('calendar.index', $data + $selection + compact('month', 'events', 'canPublish', 'canComplement', 'canConfigure', 'canReview', 'canFollowUp'));
    }

    public function show(Request $request, string $event, ?string $occurrence = null): View
    {
        $data = $this->pages->data($request, 'Evento da agenda');
        $selection = $this->selection($request, $data, detail: true);
        $item = $this->access->events($data['currentContext'], $selection['activeScopes'])->where('public_id', $event)->firstOrFail();
        $dates = $item->occurrences()->with(['revision', 'cancellation'])->oldest('starts_at')->orderBy('id');
        $date = $occurrence === null
            ? ((clone $dates)->whereNull('cancellation_id')->where('starts_at', '>', now())->first() ?? $dates->firstOrFail())
            : $dates->where('public_id', $occurrence)->firstOrFail();
        $date->setRelation('event', $item);
        $unitIds = array_values(array_unique(array_filter(array_map(fn (CalendarScope $scope) => $scope->unitId, $selection['complementScopes']))));
        $complements = $date->isCancelled() ? collect() : $item->complements()->currentPublished()
            ->whereIn('local_unit_id', $unitIds)->with('localUnit')->orderBy('local_unit_id')->get();
        $canManage = $data['currentContext']->kind === 'assignment' && $item->author_id === $request->user()->id
            && $item->assignment_id === $data['currentContext']->id
            && $this->permissions->permits($request->user(), $data['currentContext'], CalendarAccess::PUBLISH);
        $window = $date->registrationWindow;
        $canRegister = $window?->isOpenFor($date)
            && $this->permissions->permits($request->user(), $data['currentContext'], 'event_registrations.create');
        $canViewRoster = $window && $this->registrations->canViewRoster($request->user(), $data['currentContext'], $item);
        $canViewAttendance = $item->audience === Audience::Community && $this->attendance->canView($request->user(), $data['currentContext']);
        $canManageStaff = $canManage && $item->region_id !== null && $item->audience !== Audience::Families;
        $canViewOwnParticipation = $this->staff->personalParticipation($request->user(), $data['currentContext'], $date)
            || $this->staff->canRegister($request->user(), $data['currentContext'], $date);

        return view('calendar.show', $data + $selection + compact('item', 'date', 'complements', 'canManage', 'window',
            'canRegister', 'canViewRoster', 'canViewAttendance', 'canManageStaff', 'canViewOwnParticipation'));
    }

    public function create(Request $request): View
    {
        $data = $this->pages->data($request, 'Novo evento');
        $scopes = $this->access->scopes($request->user(), $data['currentContext'], CalendarAccess::PUBLISH);
        $selected = $scopes[$data['filters']['calendar'] ?? ''] ?? reset($scopes);
        $originTimezone = $selected->timezone;
        $zones = array_unique([$originTimezone, ...DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, 'BR'), 'UTC',
            ...DateTimeZone::listIdentifiers()]);
        $fields = ['origin_scope' => $selected->key(), 'timezone' => $originTimezone];

        return view('calendar.create', $data + compact('scopes', 'zones', 'fields'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->pages->data($request, 'Novo evento');
        $fields = $request->validate([
            'request_key' => ['required', 'uuid'], 'origin_scope' => ['required', 'string', 'max:32'],
            'title' => ['required', 'string', 'max:140'], 'body' => ['nullable', 'string', 'max:4000'],
            'location' => ['nullable', 'string', 'max:180'], 'audience' => ['required', Rule::enum(Audience::class)],
            'mandatory' => ['required', 'boolean'], 'timezone' => ['required', 'timezone:all'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i', 'regex:/\A[1-9][0-9]{3}-/'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'regex:/\A[1-9][0-9]{3}-/'],
            'frequency' => ['sometimes', 'required', Rule::enum(SeriesFrequency::class)],
            'occurrence_count' => ['exclude_unless:frequency,weekly,biweekly,monthly', 'required', 'integer', 'between:2,156'],
        ], ['title.required' => 'Informe o título do evento.', 'starts_at.date_format' => 'Informe uma data e hora de início válidas.',
            'ends_at.date_format' => 'Informe uma data e hora de fim válidas.', 'timezone.timezone' => 'Escolha um fuso horário válido.',
            'occurrence_count.required' => 'Informe o total de datas da série.', 'occurrence_count.between' => 'Escolha entre 2 e 156 datas.']);
        $item = $this->workflow->submitEvent($request->user(), $data['currentContext'], $fields);
        $message = match ($item->status) {
            CalendarStatus::Published => 'Evento publicado na agenda.',
            CalendarStatus::Pending => 'Evento enviado para aprovação pastoral.',
            CalendarStatus::Rejected => 'O evento já recebeu uma decisão pastoral.',
        };

        return redirect()->route('calendar.publications.show', ['event' => $item->public_id] + $data['filters'])
            ->with('status', $message);
    }

    public function publications(Request $request): View
    {
        $data = $this->pages->data($request, 'Meus eventos');
        $events = $this->access->authoredEvents($request->user(), $data['currentContext'])
            ->latest('id')->simplePaginate(18)->appends(Arr::except($data['filters'], ['page']));

        return view('calendar.publications', $data + compact('events'));
    }

    public function publication(Request $request, string $event): View
    {
        $data = $this->pages->data($request, 'Publicação do evento');
        $item = $this->access->authoredEvents($request->user(), $data['currentContext'])->where('public_id', $event)->firstOrFail();
        $data['filters'] += $request->validate(['dates' => ['sometimes', 'integer', 'min:1']]);
        $dates = $item->occurrences()->with(['event', 'revision', 'cancellation', 'registrationWindow'])->oldest('starts_at')->orderBy('id')
            ->simplePaginate(12, pageName: 'dates')->appends(Arr::except($data['filters'], ['dates']));
        $lastEdit = $item->occurrenceChanges()->where('operation', 'edit')->latest('id')->first();

        return view('calendar.publication', $data + compact('item', 'dates', 'lastEdit') + ['timezone' => $item->timezone]);
    }

    private function selection(Request $request, array $data, bool $detail = false): array
    {
        $context = $data['currentContext'];
        $scopes = $this->access->scopes($request->user(), $context);
        $first = array_key_first($scopes);
        $canSelectAll = $context->kind === 'family' && count($scopes) > 1;
        $requested = $data['filters']['calendar'] ?? null;
        $selected = $requested ?? ($canSelectAll ? 'all' : $first);
        abort_unless($selected === null || isset($scopes[$selected]) || ($selected === 'all' && $context->kind === 'family'), 404);
        $selectedScope = $scopes[$selected] ?? null;
        $complementScopes = $selectedScope ? [$selectedScope] : $scopes;
        $activeScopes = $detail && $requested === null ? $scopes : $complementScopes;
        $timezone = $selectedScope?->timezone ?? ($scopes[$first]->timezone ?? CalendarScope::DEFAULT_TIMEZONE);

        return compact('scopes', 'selected', 'canSelectAll', 'activeScopes', 'complementScopes', 'timezone');
    }
}
