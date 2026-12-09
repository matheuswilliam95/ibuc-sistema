<?php

namespace App\Http\Controllers;

use App\Announcements\Audience;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Calendar\CalendarAccess;
use App\Calendar\CalendarPages;
use App\Calendar\EventRegistrationWorkflow;
use App\Calendar\RegistrationAccess;
use App\Models\CalendarEvent;
use App\Models\CalendarOccurrence;
use App\Models\GuardianLink;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

final class EventRegistrationController extends Controller
{
    public function __construct(
        private readonly CalendarPages $pages,
        private readonly CalendarAccess $calendar,
        private readonly RegistrationAccess $access,
        private readonly EventRegistrationWorkflow $workflow,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->pages->data($request, 'Minhas inscrições em eventos');
        $guardian = $this->access->guardian($request->user(), $data['currentContext'], enroll: false);
        $registrations = $this->access->history($guardian)->with(['occurrence.event', 'occurrence.revision', 'classroom'])
            ->latest('id')->simplePaginate(15)->appends(Arr::except($data['filters'], ['page']));

        return view('calendar.registrations.index', $data + compact('registrations', 'guardian'));
    }

    public function create(Request $request, string $event, string $occurrence): View
    {
        $data = $this->pages->data($request, 'Inscrição no evento');
        $guardian = $this->access->guardian($request->user(), $data['currentContext']);
        $date = $this->publishedDate($event, $occurrence);

        return $this->form($data, $date, $guardian);
    }

    public function store(Request $request, string $event, string $occurrence): RedirectResponse
    {
        $data = $this->pages->data($request, 'Inscrição no evento');
        $context = $data['currentContext'];
        $this->access->guardian($request->user(), $context);
        $shownContext = $request->input('registration_context');
        abort_unless(is_string($shownContext) && hash_equals(hash('sha256', $context->key()), $shownContext), 409,
            'O dependente do contexto mudou. Abra o formulário novamente.');
        $registration = $this->workflow->register($request->user(), $context, $event, $occurrence, $this->registrationFields($request));

        return redirect()->route('calendar.registrations.index', Arr::except($data['filters'], ['page']))
            ->with('status', $registration->status->label().'.');
    }

    public function delegatedCreate(Request $request, string $event, string $occurrence, string $delegation): View
    {
        $actor = $this->delegatedAccount($request);
        $date = $this->publishedDate($event, $occurrence);
        [, $guardian] = $this->access->delegated($actor, $date, $delegation);
        $data = ['structurePageTitle' => 'Minha inscrição no evento', 'pageKey' => 'calendar', 'regions' => collect(), 'region' => null,
            'filters' => []];

        return $this->form($data, $date, $guardian, $delegation);
    }

    public function delegatedStore(Request $request, string $event, string $occurrence, string $delegation): RedirectResponse
    {
        $actor = $this->delegatedAccount($request);
        $entry = $this->workflow->register($actor, null, $event, $occurrence, $this->registrationFields($request), $delegation);

        return redirect()->route('calendar.registrations.delegated.create', compact('event', 'occurrence', 'delegation'))
            ->with('status', $entry->status->label().'.');
    }

    public function settings(Request $request, string $event, string $occurrence): View
    {
        $data = $this->staffPage($request, 'Configurar inscrições');
        $item = $this->calendar->authoredEvents($request->user(), $data['currentContext'])->published()->where('public_id', $event)->firstOrFail();
        $date = $item->occurrences()->where('public_id', $occurrence)->firstOrFail();
        $date->setRelation('event', $item);
        abort_unless($date->canChange() && $item->audience !== Audience::Staff, 409);
        $window = $date->registrationWindow;
        $timezone = $item->timezone;

        return view('calendar.registrations.settings', $data + compact('item', 'date', 'window', 'timezone'));
    }

    public function update(Request $request, string $event, string $occurrence): RedirectResponse
    {
        $data = $this->staffPage($request, 'Configurar inscrições');
        $fields = $request->validate([
            'capacity' => ['required', 'integer', 'between:1,10000'],
            'opens_at' => ['required', 'date_format:Y-m-d\TH:i', 'regex:/\A[1-9][0-9]{3}-/'],
            'closes_at' => ['required', 'date_format:Y-m-d\TH:i', 'regex:/\A[1-9][0-9]{3}-/'],
        ], [
            'capacity.required' => 'Informe o número de vagas.', 'capacity.between' => 'Informe entre 1 e 10.000 vagas.',
            'opens_at.date_format' => 'Informe uma data e hora de abertura válidas.',
            'closes_at.date_format' => 'Informe uma data e hora de encerramento válidas.',
        ]);
        $this->workflow->configure($request->user(), $data['currentContext'], $event, $occurrence, $fields);

        return redirect()->route('calendar.registrations.roster', compact('event', 'occurrence') + ['from' => 'publication'] + $data['filters'])
            ->with('status', 'Inscrições configuradas para esta data.');
    }

    public function roster(Request $request, string $event, string $occurrence): View
    {
        $data = $this->staffPage($request, 'Inscrições da ocorrência');
        $context = $data['currentContext'];
        $actor = $request->user();
        $date = $this->publishedDate($event, $occurrence);
        $item = $date->event;
        abort_unless($this->access->canViewRoster($actor, $context, $item), 404);
        $window = $date->registrationWindow;
        abort_unless($window, 404);
        $nominal = $this->access->nominalRoster($actor, $context, $date, $data['binding']);
        $counts = ($nominal === null ? $date->registrations()->getQuery() : clone $nominal)
            ->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->pluck('total', 'status');
        $registrations = $nominal?->with(['dependent:id,name', 'classroom:id,name'])->oldest('id')->simplePaginate(15, pageName: 'registrants')
            ->appends($data['filters']);
        $fromPublication = $request->query('from') === 'publication' && $item->author_id === $actor->id && $item->assignment_id === $context->id;
        AuditTrail::record(AuditAction::EventRegistrationRosterViewed, $actor->id, $date->id, $data['binding'], $context);

        return view('calendar.registrations.roster', $data + compact('item', 'date', 'window', 'counts', 'registrations', 'fromPublication'));
    }

    private function form(array $data, CalendarOccurrence $date, GuardianLink $guardian, ?string $delegation = null): View
    {
        $item = $date->event;
        $classrooms = $this->access->classrooms($item, $guardian)->with(['localUnit:id,name', 'offering:id,name'])->orderBy('name')->orderBy('id')->get();
        abort_if($classrooms->isEmpty(), 404);
        $registration = $date->registrations()->where('dependent_person_id', $guardian->dependent_person_id)->first();
        $window = $date->registrationWindow;
        abort_unless($window, 404);
        $timezone = $item->timezone;

        return view('calendar.registrations.create', $data + compact('item', 'date', 'guardian', 'classrooms', 'registration', 'window', 'timezone', 'delegation'));
    }

    private function publishedDate(string $event, string $occurrence): CalendarOccurrence
    {
        $item = CalendarEvent::published()->where('public_id', $event)->firstOrFail();
        $date = $item->occurrences()->where('public_id', $occurrence)->firstOrFail();
        $date->setRelation('event', $item);

        return $date;
    }

    private function registrationFields(Request $request): array
    {
        return $request->validate(['occurrence_version' => ['required', 'integer', 'min:0'], 'classroom_id' => ['nullable', 'integer', 'min:1']]);
    }

    private function staffPage(Request $request, string $title): array
    {
        $data = $this->pages->data($request, $title);
        abort_unless($data['currentContext']->kind === 'assignment', 403);
        $data['filters'] += $request->validate(['dates' => ['sometimes', 'integer', 'min:1'], 'from' => ['sometimes', 'in:publication']]);

        return $data;
    }

    private function delegatedAccount(Request $request): User
    {
        $actor = $request->user();
        abort_unless(config('calendar.delegated_registration_enabled') && $actor, 403);

        return $actor;
    }
}
