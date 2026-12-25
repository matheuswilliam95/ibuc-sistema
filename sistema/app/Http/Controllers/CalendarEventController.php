<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Announcements\Audience;
use App\Attendance\AbsenceFollowups;
use App\Attendance\AttendanceAccess;
use App\Calendar\CalendarAccess;
use App\Calendar\CalendarPages;
use App\Calendar\CalendarPeriod;
use App\Calendar\CalendarScope;
use App\Calendar\CalendarStatus;
use App\Calendar\CalendarTime;
use App\Calendar\CalendarWorkflow;
use App\Calendar\HolidayCatalog;
use App\Calendar\RegistrationAccess;
use App\Calendar\SeriesFrequency;
use App\Calendar\StaffOccurrenceAccess;
use App\Models\AccessAssignment;
use App\Models\CalendarOccurrence;
use App\Models\Region;
use Carbon\CarbonImmutable;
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

    public function index(Request $request, HolidayCatalog $holidays): View
    {
        $data = $this->pages->data($request, 'Agenda');
        $actor = $request->user();
        $context = $data['currentContext'];
        $selection = $this->selection($request, $data);
        $timezone = $selection['timezone'];
        $day = isset($data['filters']['day']) ? CarbonImmutable::createFromFormat('!Y-m-d', $data['filters']['day'], $timezone) : null;
        $mode = $data['filters']['view'] ?? 'monthly';
        $month = CalendarTime::month($data['filters']['month'] ?? $day?->format('Y-m'), $timezone);
        $period = new CalendarPeriod($month, $mode);
        if ($day && ($day < $period->startsAt || $day >= $period->endsAt)) {
            $period = new CalendarPeriod($day->startOfMonth(), $mode);
        }
        $data['filters']['month'] = $period->month->format('Y-m');
        $data['filters'] += array_filter(['calendar' => $selection['selected'], 'view' => $mode]);

        $isGlobal = $selection['selected'] === 'global';
        $holidayRegions = $isGlobal ? $this->permissions->query($actor, $context, Region::class)->orderBy('name')->orderBy('id')->get() : collect();
        $holidayRegionId = (int) ($data['filters']['holiday_region'] ?? ($holidayRegions->count() === 1 ? $holidayRegions->first()->id : 0));
        abort_if($holidayRegionId > 0 && ! $holidayRegions->contains('id', $holidayRegionId), 404);
        $holidayRegionIds = $isGlobal ? array_filter([$holidayRegionId]) : array_unique(array_filter(array_column($selection['activeScopes'], 'regionId')));
        $showHolidays = (string) ($data['filters']['holidays'] ?? '1') === '1';
        $holidayData = $showHolidays ? $holidays->forPeriod($period, $holidayRegionIds) : ['holidaysByDay' => [], 'holidayCatalogReady' => false];
        $canManageHolidayMunicipalities = $this->permissions->permits($actor, $context, 'organization.manage');

        $occurrences = $this->access->occurrences($context, $selection['activeScopes'], $selection['selectedScope']);
        $dayCounts = $period->dailyCounts((clone $occurrences)->overlapping($period->startsAt, $period->endsAt)
            ->select(['starts_at', 'ends_at'])->cursor());
        $events = collect();
        if ($day || $mode === 'monthly') {
            $start = $day ?? $period->startsAt;
            $end = $day?->addDay()->startOfDay() ?? $period->endsAt;
            $events = $occurrences->overlapping($start, $end)->with(['event.series', 'revision'])->oldest('starts_at')->orderBy('id')->get()
                ->groupBy(fn (CalendarOccurrence $date) => max($date->starts_at->setTimezone($timezone), $start)->toDateString());
        }
        $today = CarbonImmutable::now($timezone);
        $canPublish = $this->permissions->permits($actor, $context, CalendarAccess::PUBLISH);
        $canComplement = $this->permissions->permits($actor, $context, CalendarAccess::COMPLEMENT);
        $canConfigure = $this->permissions->permits($actor, $context, CalendarAccess::CONFIGURE);
        $canReview = $this->access->reviewUnit($actor, $context) !== null;
        $canFollowUp = $context->kind === 'assignment' && $this->permissions->permits($actor, $context, AbsenceFollowups::MANAGE);

        return view('calendar.index', $data + $selection + $holidayData + compact('period', 'day', 'dayCounts', 'events', 'today',
            'canPublish', 'canComplement', 'canConfigure', 'canReview', 'canFollowUp',
            'holidayRegions', 'holidayRegionId', 'showHolidays', 'canManageHolidayMunicipalities'));
    }

    public function show(Request $request, string $event, ?string $occurrence = null): View
    {
        $data = $this->pages->data($request, 'Evento da agenda');
        $selection = $this->selection($request, $data, detail: true);
        $item = $this->access->events($data['currentContext'], $selection['activeScopes'], $selection['selectedScope'])
            ->where('public_id', $event)->firstOrFail();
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
        $actor = $request->user();
        $context = $data['currentContext'];
        $secretary = $data['binding'] instanceof AccessAssignment && $data['binding']->role === 'secretary';
        $scopes = $this->access->scopes($actor, $context, CalendarAccess::PUBLISH);
        $requested = $data['filters']['calendar'] ?? '';
        $selected = $scopes[$requested] ?? reset($scopes);
        abort_unless($selected, 404);
        $originTimezone = $selected->timezone;
        $zones = array_unique([$originTimezone, ...DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, 'BR'), 'UTC',
            ...DateTimeZone::listIdentifiers()]);
        $fields = ['origin_scope' => $selected->key(), 'timezone' => $originTimezone];
        $recipientOptions = $secretary ? array_filter($this->access->scopes($actor, $context),
            fn (CalendarScope $scope) => $scope->classroomId !== null) : [];
        if (isset($recipientOptions[$requested])) {
            $fields['recipient_scope'] = 'classrooms';
            $fields['recipient_classroom_ids'] = [(string) $recipientOptions[$requested]->classroomId];
        }
        if (isset($data['filters']['day'])) {
            $fields['starts_at'] = $data['filters']['day'].'T09:00';
            $fields['ends_at'] = $data['filters']['day'].'T10:00';
        }

        return view('calendar.create', $data + compact('scopes', 'zones', 'fields', 'secretary', 'recipientOptions'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->pages->data($request, 'Novo evento');
        $secretary = $data['binding'] instanceof AccessAssignment && $data['binding']->role === 'secretary';
        $fields = $request->validate([
            'request_key' => ['required', 'uuid'], 'origin_scope' => ['required', 'string', 'max:32'],
            'title' => ['required', 'string', 'max:140'], 'body' => ['nullable', 'string', 'max:4000'],
            'location' => ['nullable', 'string', 'max:180'], 'audience' => ['required', Rule::enum(Audience::class)],
            'recipient_scope' => [Rule::requiredIf($secretary), 'string', Rule::in(['unit', 'classrooms'])],
            'recipient_classroom_ids' => ['exclude_unless:recipient_scope,classrooms', 'required', 'array', 'list', 'min:1'],
            'recipient_classroom_ids.*' => ['integer', 'min:1', 'distinct'],
            'mandatory' => ['required', 'boolean'], 'timezone' => ['required', 'timezone:all'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i', 'regex:/\A[1-9][0-9]{3}-/'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'regex:/\A[1-9][0-9]{3}-/'],
            'frequency' => ['sometimes', 'required', Rule::enum(SeriesFrequency::class)],
            'occurrence_count' => ['exclude_unless:frequency,weekly,biweekly,monthly', 'required', 'integer', 'between:2,156'],
        ], ['title.required' => 'Informe o título do evento.', 'starts_at.date_format' => 'Informe uma data e hora de início válidas.',
            'ends_at.date_format' => 'Informe uma data e hora de fim válidas.', 'timezone.timezone' => 'Escolha um fuso horário válido.',
            'recipient_scope.required' => 'Escolha quais grupos receberão o evento.',
            'recipient_classroom_ids.required' => 'Marque pelo menos uma turma do núcleo.',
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

        return compact('scopes', 'selected', 'selectedScope', 'canSelectAll', 'activeScopes', 'complementScopes', 'timezone');
    }
}
