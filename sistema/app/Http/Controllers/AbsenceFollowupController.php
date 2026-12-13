<?php

namespace App\Http\Controllers;

use App\Access\RoleCatalog;
use App\Attendance\AbsenceFollowups;
use App\Attendance\AbsenceRulePreview;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Calendar\CalendarPages;
use App\Models\AbsenceContact;
use App\Models\AbsenceContactAttempt;
use App\Models\AccessAssignment;
use App\Support\EvaluationEnvironment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class AbsenceFollowupController extends Controller
{
    public function __construct(
        private readonly CalendarPages $pages,
        private readonly AbsenceFollowups $followups,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->page($request, 'Acompanhamento de faltas');
        $filter = $data['filters']['tarefa'] ?? 'abertas';
        $contacts = $this->followups->contacts($request->user(), $data['currentContext'])
            ->when($filter === 'abertas', fn (Builder $query) => $query->whereNull('withdrawn_at')
                ->whereDoesntHave('latestAttempt', fn (Builder $attempt) => $attempt->where('outcome', AbsenceContactAttempt::COMPLETED)))
            ->latest('id')->simplePaginate(18, pageName: 'contacts_page')->appends(Arr::except($data['filters'], ['contacts_page']));
        AuditTrail::record(AuditAction::AbsenceContactsViewed, $request->user()->id, scope: $data['binding'], context: $data['currentContext']);

        return view('calendar.followups.index', $data + compact('contacts', 'filter'));
    }

    public function show(Request $request, int $contact): View
    {
        $data = $this->taskPage($request, $contact, 'Tarefa de contato');
        $attempts = $data['contact']->attempts()->with('author:id,name')->latest('id')->simplePaginate(15)
            ->appends(Arr::except($data['filters'], ['page']));

        return view('calendar.followups.show', $data + compact('attempts'));
    }

    public function create(Request $request, int $contact): View
    {
        $data = $this->taskPage($request, $contact, 'Registrar tentativa de contato');
        abort_unless($data['contact']->isOpen(), 409, 'Esta tarefa está encerrada.');

        return view('calendar.followups.create', $data);
    }

    public function store(Request $request, int $contact): RedirectResponse
    {
        $note = $request->input('note');
        // Keep private observations out of old input and the session on validation failure.
        $request->offsetUnset('note');
        $request->query->remove('note');
        $data = $this->page($request, 'Registrar tentativa de contato');
        $fields = Validator::make($request->all() + ['note' => $note], [
            'request_key' => ['required', 'uuid'],
            'revision' => ['required', 'string', 'regex:/\A[0-9]{1,10}:[0-9]{1,20}\z/'],
            'outcome' => ['required', Rule::in(array_keys(AbsenceContactAttempt::OUTCOMES))],
            'next_contact_on' => ['nullable', 'required_if:outcome,follow_up', 'prohibited_if:outcome,completed', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:300'],
        ], [
            'outcome.required' => 'Selecione o resultado do contato.',
            'next_contact_on.required_if' => 'Informe a data do retorno agendado.',
            'next_contact_on.prohibited_if' => 'Remova a data de retorno ao concluir o contato.',
            'note.max' => 'Use até 300 caracteres para a observação.',
        ])->validate();
        $this->followups->addAttempt($request->user(), $data['currentContext'], $contact, $fields);

        return redirect()->route('calendar.followups.show', ['contact' => $contact] + Arr::except($data['filters'], ['page']))
            ->with('status', 'Tentativa de contato registrada.');
    }

    public function simulation(Request $request, AbsenceRulePreview $preview): View
    {
        abort_unless(EvaluationEnvironment::examplesEnabled(), 404);
        $data = $this->page($request, 'Simulação de alertas e intensivão');
        abort_unless($data['binding']->role === 'coordinator', 403);
        $fields = $request->validate([
            'scenario' => ['sometimes', Rule::in(array_keys(AbsenceRulePreview::SCENARIOS))],
            'period' => ['sometimes', Rule::in(['module', 'block'])],
            'alert_excused' => ['sometimes', 'boolean'],
            'review_excused' => ['sometimes', 'boolean'],
        ]) + ['scenario' => 'mixed', 'period' => 'module', 'alert_excused' => '0', 'review_excused' => '0'];
        $results = $preview->evaluate($preview->scenario($fields['scenario']), 12, $fields['period'] === 'block',
            (bool) $fields['alert_excused'], (bool) $fields['review_excused']);

        return view('calendar.followups.simulation', $data + compact('fields', 'results'));
    }

    private function taskPage(Request $request, int $id, string $title): array
    {
        $data = $this->page($request, $title);
        /** @var AbsenceContact $contact */
        $contact = $this->followups->contacts($request->user(), $data['currentContext'])->findOrFail($id);
        AuditTrail::record(AuditAction::AbsenceContactsViewed, $request->user()->id, $id, $contact->lesson->attendanceList->classroom, $data['currentContext']);

        return $data + compact('contact');
    }

    private function page(Request $request, string $title): array
    {
        $data = $this->pages->data($request, $title);
        abort_unless($data['binding'] instanceof AccessAssignment
            && $data['binding']->scope === 'classroom'
            && in_array(AbsenceFollowups::MANAGE, RoleCatalog::permissions($data['binding']->role), true), 403);
        $data['filters'] += $request->validate(['tarefa' => ['sometimes', Rule::in(['abertas', 'todas'])],
            'contacts_page' => ['sometimes', 'integer', 'min:1']]);

        return $data;
    }
}
