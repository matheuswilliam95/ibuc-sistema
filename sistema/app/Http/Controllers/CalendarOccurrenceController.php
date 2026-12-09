<?php

namespace App\Http\Controllers;

use App\Announcements\Outbox;
use App\Calendar\CalendarAccess;
use App\Calendar\CalendarOccurrenceWorkflow;
use App\Calendar\CalendarPages;
use App\Calendar\CalendarStatus;
use App\Calendar\OccurrenceScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class CalendarOccurrenceController extends Controller
{
    public function __construct(
        private readonly CalendarAccess $access,
        private readonly CalendarPages $pages,
        private readonly CalendarOccurrenceWorkflow $workflow,
        private readonly Outbox $outbox,
    ) {}

    public function edit(Request $request, string $event, string $occurrence): View
    {
        return view('calendar.occurrences.edit', $this->form($request, $event, $occurrence, 'Editar data'));
    }

    public function cancel(Request $request, string $event, string $occurrence): View
    {
        return view('calendar.occurrences.cancel', $this->form($request, $event, $occurrence, 'Cancelar data'));
    }

    public function update(Request $request, string $event, string $occurrence): RedirectResponse
    {
        return $this->save($request, $event, $occurrence, 'edit', [
            'scope' => ['required', Rule::enum(OccurrenceScope::class)],
            'title' => ['required', 'string', 'max:140'], 'body' => ['nullable', 'string', 'max:4000'],
            'location' => ['nullable', 'string', 'max:180'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i', 'regex:/\A[1-9][0-9]{3}-/'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'regex:/\A[1-9][0-9]{3}-/'],
        ]);
    }

    public function cancelDate(Request $request, string $event, string $occurrence): RedirectResponse
    {
        return $this->save($request, $event, $occurrence, 'cancel', ['reason' => ['required', 'string', 'max:500']]);
    }

    private function form(Request $request, string $event, string $occurrence, string $title): array
    {
        $data = $this->pages->data($request, $title);
        $data['filters'] += $request->validate(['dates' => ['sometimes', 'integer', 'min:1']]);
        $item = $this->access->authoredEvents($request->user(), $data['currentContext'])->published()->where('public_id', $event)->firstOrFail();
        $date = $item->occurrences()->where('public_id', $occurrence)->with('revision')->firstOrFail();
        $date->setRelation('event', $item);
        abort_unless($date->canChange(), 409, 'Esta data já começou ou foi cancelada.');

        return $data + compact('item', 'date');
    }

    private function save(Request $request, string $event, string $occurrence, string $operation, array $rules): RedirectResponse
    {
        $data = $this->pages->data($request, 'Gerenciar data');
        $data['filters'] += $request->validate(['dates' => ['sometimes', 'integer', 'min:1']]);
        $fields = $request->validate($rules + ['request_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:0']], [
            'reason.required' => 'Informe o motivo que será enviado aos participantes.',
            'reason.max' => 'Use até 500 caracteres para explicar o cancelamento.',
            'starts_at.date_format' => 'Informe uma data e hora de início válidas.',
            'ends_at.date_format' => 'Informe uma data e hora de fim válidas.',
        ]);
        $change = $this->workflow->change($request->user(), $data['currentContext'], $event, $occurrence, $operation, $fields);
        $message = match ($change->status) {
            CalendarStatus::Pending => 'Alteração enviada para aprovação pastoral.',
            CalendarStatus::Published => 'Datas da agenda atualizadas.',
            CalendarStatus::Rejected => 'A alteração já recebeu uma decisão pastoral.',
        };
        if ($operation === 'cancel') {
            $notices = $change->announcements()->with('currentVersion')->get();
            foreach ($notices as $notice) {
                $this->outbox->deliver($notice->currentVersion->id);
            }
            $message = $notices->isEmpty() ? 'Data cancelada.' : 'Data cancelada. O aviso aos destinatários foi encaminhado.';
        }

        return redirect()->route('calendar.publications.show', compact('event') + $data['filters'])->with('status', $message);
    }
}
