<?php

namespace App\Http\Controllers;

use App\Calendar\CalendarAccess;
use App\Calendar\CalendarOccurrenceWorkflow;
use App\Calendar\CalendarPages;
use App\Calendar\CalendarStatus;
use App\Calendar\CalendarWorkflow;
use App\Models\CalendarComplement;
use App\Models\CalendarEvent;
use App\Models\CalendarOccurrenceChange;
use App\Models\CalendarSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class CalendarPastoralController extends Controller
{
    public function __construct(
        private readonly CalendarAccess $access,
        private readonly CalendarWorkflow $workflow,
        private readonly CalendarPages $pages,
        private readonly CalendarOccurrenceWorkflow $occurrences,
    ) {}

    public function settings(Request $request): View
    {
        $data = $this->pages->data($request, 'Configuração da aprovação pastoral');
        $units = $this->access->configurableUnits($request->user(), $data['currentContext'])
            ->orderBy('name')->orderBy('id')->simplePaginate(18)->appends(Arr::except($data['filters'], ['page']));
        $settings = CalendarSetting::whereKey($units->pluck('id')->all())->get()->keyBy('local_unit_id');

        return view('calendar.pastoral.settings', $data + compact('units', 'settings'));
    }

    public function edit(Request $request, int $unit): View
    {
        $data = $this->pages->data($request, 'Configurar núcleo');
        $item = $this->access->configurableUnits($request->user(), $data['currentContext'])->findOrFail($unit);
        $setting = CalendarSetting::find($unit);
        $approvers = $this->access->approvers($item)->get();

        return view('calendar.pastoral.edit', $data + compact('item', 'setting', 'approvers'));
    }

    public function update(Request $request, int $unit): RedirectResponse
    {
        $data = $this->pages->data($request, 'Configurar núcleo');
        $fields = $request->validate(['requires_approval' => ['required', 'boolean'], 'approver_assignment_id' => ['nullable', 'integer', 'min:1']]);
        $this->workflow->configure($request->user(), $data['currentContext'], $unit, (bool) $fields['requires_approval'],
            isset($fields['approver_assignment_id']) ? (int) $fields['approver_assignment_id'] : null);

        return redirect()->route('calendar.pastoral.settings', $data['filters'])->with('status', 'Configuração pastoral salva.');
    }

    public function index(Request $request): View
    {
        $data = $this->pages->data($request, 'Aprovações pastorais');
        $unit = $this->access->reviewUnit($request->user(), $data['currentContext']);
        abort_unless($unit, 403);
        $filters = $request->validate([
            'kind' => ['nullable', Rule::in(['evento', 'orientacao', 'alteracao'])], 'status' => ['nullable', Rule::enum(CalendarStatus::class)],
        ]);
        $kind = $filters['kind'] ?? 'evento';
        $state = $filters['status'] ?? CalendarStatus::Pending->value;
        $data['filters'] += ['kind' => $kind, 'status' => $state];
        $items = $this->publications($kind, $unit->id)->where('status', $state)
            ->when($state !== CalendarStatus::Pending->value, fn (Builder $items) => $items->whereNotNull('reviewed_at'))
            ->oldest('submitted_at')->orderBy('id')->simplePaginate(18)->appends(Arr::except($data['filters'], ['page']));

        return view('calendar.pastoral.index', $data + compact('unit', 'kind', 'state', 'items'));
    }

    public function show(Request $request, string $kind, string $publication): View
    {
        $data = $this->pages->data($request, 'Análise pastoral');
        $unit = $this->access->reviewUnit($request->user(), $data['currentContext']);
        abort_unless($unit, 403);
        $record = $this->publications($kind, $unit->id)->where('public_id', $publication)
            ->where(fn (Builder $query) => $query->where('status', CalendarStatus::Pending->value)->orWhereNotNull('reviewed_at'))->firstOrFail();
        $state = $request->validate(['status' => ['nullable', Rule::enum(CalendarStatus::class)]])['status'] ?? CalendarStatus::Pending->value;
        $event = $record instanceof CalendarEvent ? $record : $record->event;
        $timezone = $unit->region->timezone;

        return view('calendar.pastoral.review', $data + compact('kind', 'unit', 'record', 'event', 'state', 'timezone'));
    }

    public function decide(Request $request, string $kind, string $publication): RedirectResponse
    {
        $data = $this->pages->data($request, 'Análise pastoral');
        $fields = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])],
            'status' => ['nullable', Rule::enum(CalendarStatus::class)]]);
        if ($kind === 'alteracao') {
            $this->occurrences->review($request->user(), $data['currentContext'], $publication, $fields['decision'] === 'approve');
        } else {
            $this->workflow->review($request->user(), $data['currentContext'], $kind, $publication, $fields['decision'] === 'approve');
        }
        $status = $fields['status'] ?? CalendarStatus::Pending->value;

        return redirect()->route('calendar.pastoral.show', compact('kind', 'publication', 'status') + $data['filters'])
            ->with('status', 'Decisão pastoral registrada.');
    }

    private function publications(string $kind, int $unitId): Builder
    {
        return match ($kind) {
            'evento' => CalendarEvent::with('author:id,name')->where('local_unit_id', $unitId),
            'orientacao' => CalendarComplement::with(['author:id,name', 'event'])->where('local_unit_id', $unitId),
            'alteracao' => CalendarOccurrenceChange::with(['author:id,name', 'event', 'anchor'])
                ->where('operation', 'edit')->whereRelation('event', 'local_unit_id', $unitId),
        };
    }
}
