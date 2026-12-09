<?php

namespace App\Http\Controllers;

use App\Calendar\CalendarAccess;
use App\Calendar\CalendarPages;
use App\Calendar\CalendarStatus;
use App\Calendar\CalendarTime;
use App\Calendar\CalendarWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

final class CalendarComplementController extends Controller
{
    public function __construct(
        private readonly CalendarAccess $access,
        private readonly CalendarWorkflow $workflow,
        private readonly CalendarPages $pages,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->pages->data($request, 'Orientações locais');
        $unit = $this->access->complementUnit($request->user(), $data['currentContext']);
        $month = CalendarTime::month($data['filters']['month'] ?? null, $unit->region->timezone);
        $data['filters']['month'] = $month->format('Y-m');
        $monthly = fn ($dates) => $dates->inMonth($month)->whereNull('cancellation_id');
        $events = $this->access->inheritedEvents($unit)
            ->whereHas('occurrences', $monthly)->withMin(['occurrences as first_date' => $monthly], 'starts_at')
            ->with(['series', 'complements' => fn ($versions) => $versions->where('local_unit_id', $unit->id)->orderByDesc('version')->limit(1)])
            ->oldest('first_date')->orderBy('id')->simplePaginate(18)->appends(Arr::except($data['filters'], ['page']));

        return view('calendar.complements.index', $data + compact('unit', 'month', 'events'));
    }

    public function create(Request $request, string $event): View
    {
        $data = $this->pages->data($request, 'Orientação local');
        $unit = $this->access->complementUnit($request->user(), $data['currentContext']);
        $item = $this->access->inheritedEvents($unit)->where('public_id', $event)->firstOrFail();
        $history = $item->complements()->where('local_unit_id', $unit->id)->orderByDesc('version')
            ->simplePaginate(10, pageName: 'versions')->appends($data['filters']);
        $pending = $item->complements()->where('local_unit_id', $unit->id)->where('status', CalendarStatus::Pending->value)->exists();

        return view('calendar.complements.create', $data + compact('unit', 'item', 'history', 'pending') + ['timezone' => $unit->region->timezone]);
    }

    public function store(Request $request, string $event): RedirectResponse
    {
        $data = $this->pages->data($request, 'Orientação local');
        $fields = $request->validate(['request_key' => ['required', 'uuid'], 'body' => ['required', 'string', 'max:2000']],
            ['body.required' => 'Escreva a orientação do seu núcleo.']);
        $record = $this->workflow->submitComplement($request->user(), $data['currentContext'], $event, $fields);
        $message = match ($record->status) {
            CalendarStatus::Published => 'Orientação publicada para o núcleo.',
            CalendarStatus::Pending => 'Orientação enviada para aprovação pastoral.',
            CalendarStatus::Rejected => 'A orientação já recebeu uma decisão pastoral.',
        };

        return redirect()->route('calendar.complements.create', compact('event') + $data['filters'])
            ->with('status', $message);
    }
}
