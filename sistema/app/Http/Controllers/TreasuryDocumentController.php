<?php

namespace App\Http\Controllers;

use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Library\LibraryDownloads;
use App\Models\TreasuryDocument;
use App\Models\TreasuryExpense;
use App\Models\TreasuryFile;
use App\Treasury\TreasuryAccess;
use App\Treasury\TreasuryDocuments;
use App\Treasury\TreasuryFiles;
use App\Treasury\TreasuryPages;
use App\Treasury\TreasuryReports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class TreasuryDocumentController extends Controller
{
    public function __construct(
        private readonly TreasuryPages $pages,
        private readonly TreasuryDocuments $documents,
        private readonly TreasuryReports $reports,
    ) {}

    public function queue(Request $request): View
    {
        $data = $this->pages->data($request, 'Conferir documentos', 'review', TreasuryAccess::REVIEW);
        $pending = TreasuryDocument::where('local_unit_id', $data['unit']->id)->where('status', 'pending')
            ->whereHas('expense', fn ($expenses) => $expenses->whereIn('status', ['open', 'paid', 'reversed']))
            ->with('expense')->oldest('id')->paginate(16, pageName: 'recebidos')->withQueryString();
        $differences = $this->reports->expenses($data['unit'], ['docs' => 'difference'])->latest('id')
            ->paginate(12, pageName: 'divergencias')->withQueryString();

        return view('treasury.queue', $data + compact('pending', 'differences'));
    }

    public function create(Request $request, int $expense): View
    {
        $data = $this->pages->data($request, 'Anexar notinha', 'expenses', TreasuryAccess::EXPENSES);
        $record = TreasuryExpense::where('local_unit_id', $data['unit']->id)->where('status', '<>', 'cancelled')->findOrFail($expense);

        return view('treasury.document-form', $data + [
            'expense' => $record, 'criteria' => $this->reports->filters($request), 'submissionKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, int $expense): RedirectResponse
    {
        $page = $this->pages->data($request, 'Anexar notinha', 'expenses', TreasuryAccess::EXPENSES);
        $criteria = $this->reports->filters($request);
        $data = $request->validate(['submission_key' => ['required', 'uuid']] + $this->fields() + $this->uploadRules());
        $this->documents->submit($request->user(), $page['currentContext'], $expense, $data, $this->uploads($data));

        return $this->backToExpense($expense, $criteria, 'Notinha enviada para conferência.');
    }

    public function show(Request $request, int $document): View
    {
        $data = $this->pages->data($request, 'Conferir notinha', 'review', TreasuryAccess::REVIEW);
        $note = TreasuryDocument::query()->where('local_unit_id', $data['unit']->id)->with(['expense', 'files'])->findOrFail($document);
        $repeated = TreasuryFile::where('local_unit_id', $data['unit']->id)
            ->whereNotNull('document_id')->where('document_id', '<>', $note->id)
            ->whereIn('sha256', $note->files->pluck('sha256'))->exists();

        return view('treasury.document-review', $data + [
            'document' => $note, 'expense' => $note->expense, 'repeated' => $repeated,
            'criteria' => $this->reports->filters($request),
        ]);
    }

    public function review(Request $request, int $document): RedirectResponse
    {
        $page = $this->pages->data($request, 'Conferir notinha', 'review', TreasuryAccess::REVIEW);
        $criteria = $this->reports->filters($request);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['accepted', 'rejected', 'pending'])],
            'reason' => ['required_unless:decision,accepted', 'nullable', 'string', 'max:500'],
        ] + $this->fields($request->input('decision') === 'accepted'));
        $expense = $this->documents->review($request->user(), $page['currentContext'], $document, $data);

        return $this->backToExpense($expense->id, $criteria, 'Conferência registrada.');
    }

    public function append(Request $request, int $document): RedirectResponse
    {
        $page = $this->pages->data($request, 'Arquivos da notinha', 'expenses', TreasuryAccess::EXPENSES);
        $criteria = $this->reports->filters($request);
        $expense = $this->documents->addFiles($request->user(), $page['currentContext'], $document, $this->uploads($request->validate($this->uploadRules())));

        return $this->backToExpense($expense->id, $criteria, 'Arquivos da notinha atualizados.');
    }

    public function exceptionForm(Request $request, int $expense): View
    {
        $data = $this->pages->data($request, 'Pendência documental', 'review', TreasuryAccess::REVIEW);
        $record = $this->reports->expenses($data['unit'], ['kind' => 'purchase', 'status' => 'confirmed'])->findOrFail($expense);

        return view('treasury.exception', $data + ['expense' => $record, 'criteria' => $this->reports->filters($request)]);
    }

    public function exception(Request $request, int $expense): RedirectResponse
    {
        $data = $this->pages->data($request, 'Pendência documental', 'review', TreasuryAccess::REVIEW);
        $criteria = $this->reports->filters($request);
        $input = $request->validate([
            'decision' => ['required', Rule::in(['close', 'reopen'])],
            'reason' => ['required_if:decision,close', 'nullable', 'string', 'max:500'],
        ]);
        $this->documents->exception($request->user(), $data['currentContext'], $expense, $input['decision'] === 'close' ? $input['reason'] : null);

        return $this->backToExpense($expense, $criteria, 'Pendência documental atualizada.');
    }

    public function download(Request $request, int $expense, int $file, LibraryDownloads $links, TreasuryAccess $access, TreasuryFiles $storage): StreamedResponse
    {
        $context = $links->context($request);
        $unit = $access->unit($request->user(), $context, TreasuryAccess::VIEW);
        $record = TreasuryFile::where('local_unit_id', $unit->id)->where('expense_id', $expense)->findOrFail($file);
        $response = $storage->response($record, $request->boolean('preview'));
        AuditTrail::record(AuditAction::TreasuryFileOpened, $request->user()->id, $record->id, $unit, $context);

        return $response;
    }

    private function fields(bool $accepting = false): array
    {
        $required = $accepting ? 'required' : 'nullable';

        return [
            'kind' => [$required, Rule::in(array_keys(TreasuryDocument::KINDS))],
            'number' => [$accepting ? 'required_if:kind,invoice' : 'nullable', 'nullable', 'string', 'max:60'],
            'series' => ['nullable', 'string', 'max:20'],
            'issuer' => [$required, 'string', 'max:160'],
            'issuer_tax_id' => ['nullable', 'string', 'max:22'],
            'recipient_tax_id' => ['nullable', 'string', 'max:22'],
            'issued_on' => [$required, 'date_format:Y-m-d'],
            'amount' => [$required, 'string', 'max:25'],
            'access_key' => ['nullable', 'string', 'regex:/^\d{44}$/D'],
        ];
    }

    private function uploadRules(): array
    {
        return [
            'files' => ['nullable', 'array', 'max:4'], 'files.*' => ['required', 'file', 'max:'.TreasuryFiles::MAX_KIB],
            'photo' => ['nullable', 'file', 'max:'.TreasuryFiles::MAX_KIB],
        ];
    }

    private function uploads(array $data): array
    {
        $files = $data['files'] ?? [];
        if (isset($data['photo'])) {
            $files[] = $data['photo'];
        }
        if ($files === []) {
            throw ValidationException::withMessages(['files' => 'Fotografe ou selecione o arquivo da notinha.']);
        }

        return $files;
    }

    private function backToExpense(int $expense, array $criteria, string $message): RedirectResponse
    {
        return to_route('treasury.expenses.show', ['expense' => $expense] + $criteria)->with('status', $message);
    }
}
