<?php

namespace App\Http\Controllers;

use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Calendar\CalendarPages;
use App\Calendar\MeetingMinutes;
use App\Calendar\StaffOccurrenceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

final class MeetingMinutesController extends Controller
{
    public function __construct(
        private readonly CalendarPages $pages,
        private readonly StaffOccurrenceAccess $access,
        private readonly MeetingMinutes $minutes,
    ) {}

    public function index(Request $request, string $event, string $occurrence): View
    {
        $data = $this->page($request, $event, $occurrence, 'Ata da ocorrência');
        $decisions = $data['date']->decisions()->with('currentVersion')->oldest('id')->simplePaginate(18)
            ->appends(Arr::except($data['filters'], ['page']));

        return view('calendar.minutes.index', $data + compact('decisions'));
    }

    public function show(Request $request, string $event, string $occurrence, string $subject): View
    {
        $data = $this->page($request, $event, $occurrence, 'Decisão da ata');
        $decision = $data['date']->decisions()->where('public_id', $subject)->firstOrFail();
        $selection = $request->validate(['version' => ['sometimes', 'integer', 'min:1']]);
        $versions = $decision->versions()->latest('number')->pluck('number');
        $version = $decision->versions()->where('number', $selection['version'] ?? $versions->first())->firstOrFail();
        $obligations = $version->obligations()->with(['staff:id,name', 'participants.delivery', 'confirmation'])
            ->oldest('id')->simplePaginate(24)->appends(Arr::except($data['filters'], ['page']) + $selection);

        return view('calendar.minutes.show', $data + compact('decision', 'version', 'versions', 'obligations'));
    }

    public function form(Request $request, string $event, string $occurrence, ?string $subject = null): View
    {
        $data = $this->page($request, $event, $occurrence, $subject ? 'Revisar decisão' : 'Nova decisão');
        $base = $subject ? $data['date']->decisions()->where('public_id', $subject)->firstOrFail()->currentVersion()->firstOrFail() : null;
        $members = $this->access->eligibleParticipants($data['date'])->with('user:id,name')->orderBy('id')->get()->sortBy('user.name', SORT_NATURAL);
        $assigned = $base?->deliveries()->pluck('user_id')->all() ?? [];

        return view('calendar.minutes.form', $data + compact('base', 'subject', 'members', 'assigned'));
    }

    public function store(Request $request, string $event, string $occurrence, ?string $subject = null): RedirectResponse
    {
        $data = $this->pages->staffOccurrence($request, $subject ? 'Revisar decisão' : 'Nova decisão', $event, $occurrence);
        $rules = ['request_key' => ['required', 'uuid'], 'title' => ['required', 'string', 'max:140'],
            'body' => ['required', 'string', 'max:4000'], 'participants' => ['required', 'array', 'min:1', 'max:900'],
            'participants.*' => ['required', 'integer', 'min:1', 'distinct']];
        if ($subject !== null) {
            $rules['version'] = ['required', 'integer', 'min:1', 'max:2147483646'];
        }
        $fields = $request->validate($rules, [
            'title.required' => 'Informe o assunto da decisão.',
            'body.required' => 'Descreva a decisão.',
            'participants.required' => 'Selecione quem precisa confirmar ciência.',
        ]);
        $decision = $this->minutes->publish($request->user(), $data['currentContext'], $event, $occurrence, $subject, $fields);

        return redirect()->route('calendar.minutes.show', $data['routeKeys'] + ['subject' => $decision->public_id] + Arr::except($data['filters'], ['page']))
            ->with('status', $subject ? 'Nova versão publicada.' : 'Decisão publicada.');
    }

    private function page(Request $request, string $event, string $occurrence, string $title): array
    {
        $data = $this->pages->staffOccurrence($request, $title, $event, $occurrence);
        $date = $data['date'];
        abort_unless(MeetingMinutes::canPublish($date), 409, 'A ata fica disponível após o término da ocorrência.');
        AuditTrail::record(AuditAction::MeetingMinutesViewed, $request->user()->id, $date->id, $date->event->origin(), $data['currentContext']);

        return $data;
    }
}
