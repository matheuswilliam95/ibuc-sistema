<?php

namespace App\Http\Controllers;

use App\Announcements\Acknowledgements;
use App\Announcements\AcknowledgementTracking;
use App\Announcements\PhoneOutcome;
use App\Announcements\Priority;
use App\Models\AnnouncementVersion;
use App\Profiles\ProfilePages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class AcknowledgementController extends Controller
{
    public function __construct(
        private readonly Acknowledgements $acknowledgements,
        private readonly AcknowledgementTracking $tracking,
        private readonly ProfilePages $pages,
    ) {}

    public function confirm(Request $request, string $announcement, int $version, int $obligation): RedirectResponse
    {
        $data = $this->pages->data($request, 'Aviso', 'announcements');
        $filters = $request->validate(['from' => ['nullable', Rule::in(['notifications'])],
            'priority' => ['nullable', Rule::enum(Priority::class)]]);
        $this->acknowledgements->confirm($request->user(), $data['currentContext'], $announcement, $version, $obligation);

        return redirect()->route('announcements.show', compact('announcement', 'version') + array_filter($filters) + $data['filters'])
            ->with('status', 'Sua ciência foi registrada.');
    }

    public function index(Request $request): View
    {
        $data = $this->page($request, 'Acompanhamento de ciências');
        $query = $this->tracking->obligations($data['selected'], $data['filters']['notice'] ?? null, $data['filters']['version'] ?? null)
            ->with(['version', 'dependent', 'staff', 'confirmation']);
        match ($data['filters']['status']) {
            'pending' => $query->whereDoesntHave('receipts'),
            'confirmed' => $query->whereHas('receipts'),
            default => $query,
        };
        $obligations = $query->latest('version_id')->orderBy('id')->paginate(18)->appends(Arr::except($data['filters'], ['page']));

        return view('acknowledgements.index', $data + compact('obligations'));
    }

    public function show(Request $request, int $obligation): View
    {
        $data = $this->page($request, 'Detalhes da ciência');
        $record = $this->tracking->obligations($data['selected'], $data['filters']['notice'] ?? null, $data['filters']['version'] ?? null)
            ->with(['version', 'dependent', 'staff', 'confirmation'])->findOrFail($obligation);
        $current = AnnouncementVersion::current()->whereKey($record->version_id)->exists();
        $canRemind = $current && ! $record->confirmation && $this->tracking->contacts($record, $data['selected'], forReminder: true)->isNotEmpty();
        $inScope = fn (Builder $participant) => $participant->whereJsonContains('scope_keys', [$data['selected']['scope_key']]);
        $receipts = $record->receipts()->whereHas('participant', $inScope)->with('actor:id,name')->oldest('id')->get();
        $lastReminder = $record->reminders()->whereHas('recipients', $inScope)->latest('id')->first();

        return view('acknowledgements.show', $data + compact('record', 'current', 'canRemind', 'receipts', 'lastReminder'));
    }

    public function remind(Request $request, int $obligation): RedirectResponse
    {
        $data = $this->page($request, 'Lembrar ciência');
        $fields = $request->validate(['request_key' => ['required', 'uuid']]);
        $this->tracking->remind($request->user(), $data['currentContext'], $data['selected']['scope_key'], $obligation, $fields['request_key']);

        return redirect()->route('announcements.acknowledgements.show', compact('obligation') + $data['filters'])->with('status', 'Lembrete enviado nas notificações do aplicativo.');
    }

    public function phone(Request $request, int $obligation): View
    {
        $data = $this->page($request, 'Retorno por telefone');
        $record = $this->tracking->obligations($data['selected'], $data['filters']['notice'] ?? null, $data['filters']['version'] ?? null)
            ->with(['version', 'dependent', 'staff'])->findOrFail($obligation);
        $current = AnnouncementVersion::current()->whereKey($record->version_id)->exists();
        $contacts = $current ? $this->tracking->contacts($record, $data['selected']) : collect();
        $history = $record->phoneCalls()->whereHas('participant', fn ($participant) => $participant
            ->whereJsonContains('scope_keys', [$data['selected']['scope_key']]))
            ->with(['participant.delivery.user', 'operator'])->latest('id')->simplePaginate(10, pageName: 'records')
            ->appends($data['filters']);

        return view('acknowledgements.phone', $data + compact('record', 'current', 'contacts', 'history'));
    }

    public function recordCall(Request $request, int $obligation): RedirectResponse
    {
        $data = $this->page($request, 'Retorno por telefone');
        $fields = $request->validate(['contact' => ['required', 'integer', 'min:1'], 'outcome' => ['required', Rule::enum(PhoneOutcome::class)],
            'request_key' => ['required', 'uuid']], ['contact.required' => 'Selecione a pessoa contatada.', 'outcome.required' => 'Informe o resultado do contato.']);
        $this->tracking->recordCall($request->user(), $data['currentContext'], $data['selected']['scope_key'], $obligation,
            (int) $fields['contact'], PhoneOutcome::from($fields['outcome']), $fields['request_key']);

        return redirect()->route('announcements.acknowledgements.phone', compact('obligation') + $data['filters'])->with('status', 'Retorno por telefone registrado.');
    }

    private function page(Request $request, string $title): array
    {
        $data = $this->pages->data($request, $title, 'announcements');
        $filters = $request->validate(['scope' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', Rule::in(['pending', 'confirmed', 'all'])],
            'notice' => ['required_with:version', 'nullable', 'uuid'], 'version' => ['nullable', 'integer', 'min:1']]);
        $scope = $this->tracking->scope($request->user(), $data['currentContext'], $filters['scope'] ?? null);
        $data['filters'] += ['scope' => $scope['selected']['scope_key'], 'status' => $filters['status'] ?? 'pending']
            + array_filter($filters);

        return $data + $scope;
    }
}
