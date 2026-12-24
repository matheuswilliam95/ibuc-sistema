<?php

namespace App\Treasury;

use App\Models\LocalUnit;
use App\Models\TreasuryDocument;
use App\Models\TreasuryExpense;
use App\Models\TreasuryPayment;
use App\Organization\ResponsibilityArea;
use App\Profiles\ProfilePages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class TreasuryReports
{
    public const DATE_BASES = ['competence' => 'Competência', 'cash' => 'Caixa', 'due' => 'Vencimento'];

    public function filters(Request $request): array
    {
        return array_filter(Validator::make($request->query(), [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
            'basis' => ['nullable', Rule::in(array_keys(self::DATE_BASES))],
            'movement' => ['nullable', Rule::in(['payment', 'refund'])],
            'kind' => ['nullable', Rule::in(['expense', 'purchase'])],
            'status' => ['nullable', Rule::in([...array_keys(TreasuryExpense::STATUSES), 'confirmed'])],
            'docs' => ['nullable', Rule::in(array_keys(TreasuryExpense::DOCUMENT_STATES))],
            'coverage' => ['nullable', Rule::in(['documented', 'uncovered', 'exception'])],
            'return_to' => ['nullable', Rule::in(['report'])],
            'category' => ['nullable', 'integer', 'min:1'],
            'supplier' => ['nullable', 'integer', 'min:1'],
            'offering' => ['nullable', 'integer', 'min:1'],
            'area' => ['nullable', Rule::enum(ResponsibilityArea::class)],
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
        ])->validate(), static fn ($value) => $value !== null && $value !== '');
    }

    public function expenses(LocalUnit $unit, array $filters = []): Builder
    {
        $documents = TreasuryDocument::where('local_unit_id', $unit->id)->select('expense_id')
            ->selectRaw("SUM(CASE WHEN status = 'accepted' THEN amount_cents ELSE 0 END) AS documented")
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending")
            ->groupBy('expense_id');
        $expenses = TreasuryExpense::where('treasury_expenses.local_unit_id', $unit->id)
            ->leftJoinSub($documents, 'document_totals', 'document_totals.expense_id', '=', 'treasury_expenses.id')
            ->select('treasury_expenses.*')->selectRaw('COALESCE(document_totals.documented, 0) AS documented_cents')
            ->selectRaw("CASE WHEN kind = 'purchase' AND status IN ('open', 'paid', 'reversed') AND amount_cents > COALESCE(document_totals.documented, 0)
                THEN amount_cents - COALESCE(document_totals.documented, 0) ELSE 0 END AS uncovered_cents")
            ->selectRaw("CASE WHEN kind <> 'purchase' OR status IN ('draft', 'cancelled') THEN NULL
                WHEN document_exception IS NOT NULL THEN 'exception'
                WHEN COALESCE(document_totals.documented, 0) > amount_cents THEN 'difference'
                WHEN COALESCE(document_totals.pending, 0) > 0 THEN 'pending'
                WHEN COALESCE(document_totals.documented, 0) = amount_cents THEN 'complete'
                WHEN COALESCE(document_totals.documented, 0) > 0 THEN 'partial'
                ELSE 'missing' END AS document_state");

        $query = TreasuryExpense::query()->fromSub($expenses->toBase(), 'treasury_expenses');
        $query->when(isset($filters['kind']), fn (Builder $items) => $items->where('kind', $filters['kind']))
            ->when(isset($filters['status']), fn (Builder $items) => $filters['status'] === 'confirmed'
                ? $items->whereIn('status', ['open', 'paid', 'reversed']) : $items->where('status', $filters['status']))
            ->when(isset($filters['docs']), fn (Builder $items) => $items->where('document_state', $filters['docs']))
            ->when(isset($filters['category']), fn (Builder $items) => $items->where('category_id', $filters['category']))
            ->when(isset($filters['supplier']), fn (Builder $items) => $items->where('supplier_id', $filters['supplier']))
            ->when(isset($filters['offering']), fn (Builder $items) => $items->where('module_offering_id', $filters['offering']))
            ->when(isset($filters['area']), fn (Builder $items) => $items->where('area', $filters['area']));

        match ($filters['coverage'] ?? null) {
            'documented' => $query->where('documented_cents', '>', 0),
            'uncovered' => $query->where('uncovered_cents', '>', 0)->where('document_state', '<>', 'exception'),
            'exception' => $query->where('uncovered_cents', '>', 0)->where('document_state', 'exception'),
            default => null,
        };

        if (isset($filters['q'])) {
            $term = ProfilePages::namePattern(mb_strtolower($filters['q']));
            $query->where(fn (Builder $items) => $items->whereRaw('LOWER(description) LIKE ?', [$term])
                ->orWhereRaw('LOWER(supplier_name) LIKE ?', [$term])
                ->orWhereRaw('LOWER(event_name) LIKE ?', [$term])
                ->orWhereHas('documents', fn (Builder $notes) => $notes->whereRaw('LOWER(number) LIKE ?', [$term])));
        }

        $basis = $filters['basis'] ?? 'competence';
        if ($basis === 'cash') {
            $query->whereHas('effectivePayment', fn (Builder $payments) => $this->cashWindow($payments, $filters));
        } else {
            $this->dateWindow($query, $basis === 'due' ? 'due_on' : 'incurred_on', $filters);
        }

        return $query;
    }

    public function summary(LocalUnit $unit, array $period): array
    {
        $expenses = $this->expenses($unit, $period + ['status' => 'confirmed']);
        $totals = DB::query()->fromSub($expenses->toBase(), 'spending')
            ->selectRaw("COALESCE(SUM(amount_cents), 0) AS competence,
                COALESCE(SUM(CASE WHEN status = 'open' THEN amount_cents ELSE 0 END), 0) AS outstanding,
                COALESCE(SUM(CASE WHEN kind = 'purchase' THEN documented_cents ELSE 0 END), 0) AS documented,
                COALESCE(SUM(CASE WHEN document_state <> 'exception' THEN uncovered_cents ELSE 0 END), 0) AS uncovered,
                COALESCE(SUM(CASE WHEN document_state = 'exception' THEN uncovered_cents ELSE 0 END), 0) AS exceptions")
            ->first();
        $payments = TreasuryPayment::where('local_unit_id', $unit->id)->whereIn('status', ['paid', 'reversed']);
        $paid = (int) $this->dateWindow(clone $payments, 'paid_on', $period)->sum('amount_cents');
        $refunded = (int) $this->dateWindow((clone $payments)->whereNotNull('reversed_on'), 'reversed_on', $period)->sum('amount_cents');

        return array_map('intval', (array) $totals) + ['paid' => $paid, 'refunded' => $refunded, 'net' => $paid - $refunded];
    }

    public function cashAmounts(?TreasuryPayment $payment, array $filters): array
    {
        if ($payment === null) {
            return [0, 0];
        }
        $paid = $this->dateIncluded($payment->paid_on->toDateString(), $filters) ? $payment->amount_cents : 0;
        $refund = $payment->reversed_on && $this->dateIncluded($payment->reversed_on->toDateString(), $filters) ? $payment->amount_cents : 0;

        return [$paid, $refund];
    }

    private function dateIncluded(string $date, array $filters): bool
    {
        return (! isset($filters['from']) || $date >= $filters['from']) && (! isset($filters['to']) || $date <= $filters['to']);
    }

    private function cashWindow(Builder $query, array $filters): Builder
    {
        return match ($filters['movement'] ?? null) {
            'payment' => $this->dateWindow($query, 'paid_on', $filters),
            'refund' => $this->dateWindow($query->whereNotNull('reversed_on'), 'reversed_on', $filters),
            default => $query->where(fn (Builder $dates) => $dates
                ->where(fn (Builder $paid) => $this->dateWindow($paid->whereNotNull('paid_on'), 'paid_on', $filters))
                ->orWhere(fn (Builder $refund) => $this->dateWindow($refund->whereNotNull('reversed_on'), 'reversed_on', $filters))),
        };
    }

    private function dateWindow(Builder $query, string $column, array $filters): Builder
    {
        return $query->when(isset($filters['from']), fn (Builder $items) => $items->where($column, '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $items) => $items->where($column, '<=', $filters['to']));
    }
}
