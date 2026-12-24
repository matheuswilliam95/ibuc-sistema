<?php

namespace App\Http\Controllers;

use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\LocalUnit;
use App\Models\ModuleOffering;
use App\Models\TreasuryExpense;
use App\Models\TreasuryOption;
use App\Models\TreasuryPayment;
use App\Models\TreasurySupplier;
use App\Organization\ResponsibilityArea;
use App\Treasury\TreasuryAccess;
use App\Treasury\TreasuryExpenses;
use App\Treasury\TreasuryFiles;
use App\Treasury\TreasuryPages;
use App\Treasury\TreasuryReports;
use App\Treasury\TreasuryValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class TreasuryController extends Controller
{
    public function __construct(
        private readonly TreasuryPages $pages,
        private readonly TreasuryExpenses $expenses,
        private readonly TreasuryReports $reports,
    ) {}

    public function overview(Request $request): View
    {
        $data = $this->pages->data($request, 'Tesouraria', 'overview');
        $dates = $this->reports->filters($request);
        $today = now($data['region']->timezone);
        $period = ['from' => $dates['from'] ?? $today->copy()->startOfMonth()->toDateString(),
            'to' => $dates['to'] ?? $today->copy()->endOfMonth()->toDateString()];
        if ($period['from'] > $period['to']) {
            throw ValidationException::withMessages(['to' => 'Informe uma data final igual ou posterior à inicial.']);
        }

        return view('treasury.overview', $data + ['period' => $period, 'totals' => $this->reports->summary($data['unit'], $period)]);
    }

    public function index(Request $request): View
    {
        return $this->listing($request, reporting: false);
    }

    public function report(Request $request): View
    {
        return $this->listing($request, reporting: true);
    }

    private function listing(Request $request, bool $reporting): View
    {
        $data = $this->pages->data($request, $reporting ? 'Prestação de contas' : 'Despesas', $reporting ? 'report' : 'expenses');
        $criteria = $this->reports->filters($request);
        $records = $this->reports->expenses($data['unit'], $criteria)->with(['effectivePayment', 'offering:id,name'])
            ->orderByDesc('id')->paginate(20)->appends($criteria);

        return view('treasury.index', $data + $this->options($data['unit'], includeInactive: true)
            + compact('criteria', 'records', 'reporting'));
    }

    public function create(Request $request): View
    {
        $kind = $request->query('mode') === 'purchase' ? 'purchase' : 'expense';
        $data = $this->pages->data($request, $kind === 'purchase' ? 'Lançar compra' : 'Nova despesa', 'expenses', TreasuryAccess::EXPENSES);

        return $this->form($request, $data, new TreasuryExpense(['kind' => $kind, 'status' => 'draft']));
    }

    public function edit(Request $request, int $expense): View
    {
        $data = $this->pages->data($request, 'Retomar rascunho', 'expenses', TreasuryAccess::EXPENSES);
        $record = TreasuryExpense::where('local_unit_id', $data['unit']->id)->where('status', 'draft')->findOrFail($expense);

        return $this->form($request, $data, $record);
    }

    private function form(Request $request, array $data, TreasuryExpense $record): View
    {
        return view('treasury.expense-form', $data + $this->options($data['unit']) + [
            'expense' => $record, 'criteria' => $this->reports->filters($request),
            'today' => now($data['region']->timezone)->toDateString(), 'documentKey' => (string) Str::uuid(),
            'paymentKey' => (string) Str::uuid(), 'submissionKey' => $record->submission_key ?? (string) Str::uuid(),
        ]);
    }

    public function save(Request $request, ?int $expense = null): RedirectResponse
    {
        $page = $this->pages->data($request, 'Lançar despesa', 'expenses', TreasuryAccess::EXPENSES);
        $criteria = $this->reports->filters($request);
        $draft = $request->input('intent') === 'draft';
        $needed = $draft ? 'nullable' : 'required';
        $paying = ! $draft && $request->boolean('record_payment');
        $data = $request->validate([
            'submission_key' => ['required', 'uuid'],
            'document_key' => ['required', 'uuid'],
            'intent' => ['required', Rule::in(['draft', 'confirm'])],
            'kind' => ['required', Rule::in(['expense', 'purchase'])],
            'description' => [$needed, 'string', 'max:250'],
            'amount' => [$needed, 'string', 'max:25'],
            'category_id' => [$needed, 'integer', 'min:1'],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'new_supplier' => ['nullable', 'string', 'max:160'],
            'incurred_on' => [$needed, 'date_format:Y-m-d'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'area' => ['nullable', Rule::enum(ResponsibilityArea::class)],
            'event_name' => ['nullable', 'string', 'max:140'],
            'module_offering_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'record_payment' => ['nullable', 'boolean'],
            ...$this->paymentRules($paying),
            ...$this->uploadRules(),
        ]);
        $data['files'] = $this->uploads($data);
        $record = $this->expenses->save($request->user(), $page['currentContext'], $data, $expense);

        return to_route('treasury.expenses.show', ['expense' => $record->id] + $criteria)
            ->with('status', $record->status === 'draft' ? 'Rascunho salvo.' : 'Despesa registrada.');
    }

    public function show(Request $request, int $expense): View
    {
        $data = $this->pages->data($request, 'Detalhes da despesa', 'expenses');
        $record = $this->reports->expenses($data['unit'])->with([
            'offering', 'documents.files', 'payments.files', 'effectivePayment', 'activity.actor:id,name',
        ])->findOrFail($expense);
        AuditTrail::record(AuditAction::TreasuryExpenseViewed, $request->user()->id, $record->id, $data['unit'], $data['currentContext']);

        return view('treasury.show', $data + ['expense' => $record, 'criteria' => $this->reports->filters($request)]);
    }

    public function paymentForm(Request $request, int $expense): View
    {
        $data = $this->pages->data($request, 'Registrar pagamento', 'expenses', TreasuryAccess::PAY);
        $record = TreasuryExpense::where('local_unit_id', $data['unit']->id)->where('status', 'open')->findOrFail($expense);

        return view('treasury.payment', $data + [
            'expense' => $record, 'criteria' => $this->reports->filters($request),
            'accounts' => $this->options($data['unit'])['accounts'],
            'today' => now($data['region']->timezone)->toDateString(), 'paymentKey' => (string) Str::uuid(),
        ]);
    }

    public function pay(Request $request, int $expense): RedirectResponse
    {
        $page = $this->pages->data($request, 'Registrar pagamento', 'expenses', TreasuryAccess::PAY);
        $criteria = $this->reports->filters($request);
        $this->expenses->pay($request->user(), $page['currentContext'], $expense, $request->validate($this->paymentRules(true)));

        return $this->backToExpense($expense, $criteria, 'Pagamento registrado.');
    }

    public function addProof(Request $request, int $expense): RedirectResponse
    {
        $page = $this->pages->data($request, 'Anexar comprovante', 'expenses', TreasuryAccess::PAY);
        $criteria = $this->reports->filters($request);
        $data = $request->validate([
            'payment_files' => ['required', 'array', 'min:1', 'max:4'],
            'payment_files.*' => ['required', 'file', 'max:'.TreasuryFiles::MAX_KIB],
        ]);
        $this->expenses->addProof($request->user(), $page['currentContext'], $expense, $data['payment_files']);

        return $this->backToExpense($expense, $criteria, 'Comprovante registrado.');
    }

    public function adjustmentForm(Request $request, int $expense, string $decision): View
    {
        $title = ['cancel' => 'Cancelar despesa', 'invalidate' => 'Corrigir baixa', 'reverse' => 'Registrar estorno'][$decision];
        $data = $this->pages->data($request, $title, 'expenses', $decision === 'cancel' ? TreasuryAccess::EXPENSES : TreasuryAccess::PAY);
        $record = TreasuryExpense::where('local_unit_id', $data['unit']->id)
            ->where('status', $decision === 'cancel' ? 'open' : 'paid')->with('effectivePayment')->findOrFail($expense);

        return view('treasury.adjust', $data + [
            'expense' => $record, 'decision' => $decision, 'criteria' => $this->reports->filters($request),
            'today' => now($data['region']->timezone)->toDateString(),
        ]);
    }

    public function adjust(Request $request, int $expense, string $decision): RedirectResponse
    {
        $page = $this->pages->data($request, 'Ajustar despesa', 'expenses', $decision === 'cancel' ? TreasuryAccess::EXPENSES : TreasuryAccess::PAY);
        $criteria = $this->reports->filters($request);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'payment_id' => [Rule::requiredIf($decision !== 'cancel'), 'nullable', 'integer'],
            'reversed_on' => [Rule::requiredIf($decision === 'reverse'), 'nullable', 'date_format:Y-m-d'],
        ]);
        $this->expenses->adjust($request->user(), $page['currentContext'], $expense, $data + ['decision' => $decision]);

        return $this->backToExpense($expense, $criteria, 'Ajuste registrado no histórico.');
    }

    public function export(Request $request): StreamedResponse
    {
        $data = $this->pages->data($request, 'Exportar despesas', 'report', TreasuryAccess::EXPORT);
        $criteria = $this->reports->filters($request);
        AuditTrail::record(AuditAction::TreasuryExported, $request->user()->id, scope: $data['unit'], context: $data['currentContext']);
        $expenses = $this->reports->expenses($data['unit'], $criteria)->with(['effectivePayment', 'offering:id,name']);

        return response()->streamDownload(function () use ($data, $criteria, $expenses) {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            $print = static fn (array $row) => fputcsv($stream, $row, ';', '"', '');
            $print(['Regional', $this->csvText($data['region']->name), 'Núcleo', $this->csvText($data['unit']->name),
                'Emitido em', now($data['region']->timezone)->format('d/m/Y H:i')]);
            $print(['Base de datas', TreasuryReports::DATE_BASES[$criteria['basis'] ?? 'competence'],
                'De', $criteria['from'] ?? '', 'Até', $criteria['to'] ?? '']);
            $labels = ['movement' => 'Movimento', 'kind' => 'Tipo', 'status' => 'Despesa', 'docs' => 'Documentação',
                'coverage' => 'Cobertura documental', 'category' => 'Categoria', 'supplier' => 'Fornecedor', 'offering' => 'Oferta', 'area' => 'Área', 'q' => 'Busca'];
            foreach (array_intersect_key($criteria, $labels) as $key => $value) {
                $print([$labels[$key], $this->csvText((string) $value)]);
            }
            $print(['Despesa', 'Descrição', 'Fornecedor', 'Categoria', 'Oferta', 'Competência', 'Vencimento', 'Valor',
                'Situação', 'Data da baixa', 'Estornado em', 'Pago no período', 'Estornado no período', 'Gasto líquido no período',
                'Documentação', 'Valor documentado', 'Saldo documental', 'Justificativa documental']);
            foreach ($expenses->lazyById(200) as $item) {
                $payment = $item->effectivePayment;
                [$paid, $refund] = $this->reports->cashAmounts($payment, $criteria);
                $print([
                    $item->id, $this->csvText($item->description), $this->csvText($item->supplier_name), $this->csvText($item->category_name),
                    $this->csvText($item->offering?->name), $item->incurred_on?->format('d/m/Y'), $item->due_on?->format('d/m/Y'),
                    $item->amount_cents === null ? '' : TreasuryValues::decimal($item->amount_cents), TreasuryExpense::STATUSES[$item->status],
                    $payment?->paid_on->format('d/m/Y'), $payment?->reversed_on?->format('d/m/Y'), TreasuryValues::decimal($paid),
                    TreasuryValues::decimal($refund), TreasuryValues::decimal($paid - $refund),
                    TreasuryExpense::DOCUMENT_STATES[$item->document_state] ?? '', TreasuryValues::decimal($item->documented_cents),
                    TreasuryValues::decimal($item->uncovered_cents), $this->csvText($item->document_exception),
                ]);
            }
            fclose($stream);
        }, 'tesouraria-nucleo-'.$data['unit']->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function options(LocalUnit $unit, bool $includeInactive = false): array
    {
        $options = TreasuryOption::where('local_unit_id', $unit->id)
            ->when(! $includeInactive, fn ($query) => $query->where('active', true))->orderBy('name')->get()->groupBy('kind');

        return [
            'categories' => $options->get('category', collect()), 'accounts' => $options->get('account', collect()),
            'suppliers' => TreasurySupplier::where('local_unit_id', $unit->id)->when(! $includeInactive, fn ($query) => $query->where('active', true))->orderBy('name')->get(),
            'offerings' => ModuleOffering::where('local_unit_id', $unit->id)->where('region_id', $unit->region_id)->orderBy('name')->get(['id', 'name', 'code']),
        ];
    }

    private function paymentRules(bool $required): array
    {
        $needed = $required ? 'required' : 'nullable';

        return [
            'payment_key' => [$needed, 'uuid'], 'paid_on' => [$needed, 'date_format:Y-m-d'],
            'account_id' => [$needed, 'integer', 'min:1'], 'method' => [$needed, Rule::in(array_keys(TreasuryPayment::METHODS))],
            'payment_files' => ['nullable', 'array', 'max:4'], 'payment_files.*' => ['required', 'file', 'max:'.TreasuryFiles::MAX_KIB],
        ];
    }

    private function uploadRules(): array
    {
        return ['files' => ['nullable', 'array', 'max:4'], 'files.*' => ['required', 'file', 'max:'.TreasuryFiles::MAX_KIB],
            'photo' => ['nullable', 'file', 'max:'.TreasuryFiles::MAX_KIB]];
    }

    private function uploads(array $data): array
    {
        return [...($data['files'] ?? []), ...(isset($data['photo']) ? [$data['photo']] : [])];
    }

    private function backToExpense(int $expense, array $criteria, string $status): RedirectResponse
    {
        return to_route('treasury.expenses.show', ['expense' => $expense] + $criteria)->with('status', $status);
    }

    private function csvText(?string $value): string
    {
        $value ??= '';

        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) ? "'".$value : $value;
    }
}
