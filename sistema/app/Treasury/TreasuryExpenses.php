<?php

namespace App\Treasury;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Models\LocalUnit;
use App\Models\ModuleOffering;
use App\Models\TreasuryExpense;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TreasuryExpenses
{
    public function __construct(
        private readonly TreasuryAccess $access,
        private readonly TreasuryDirectory $directory,
        private readonly TreasuryDocuments $documents,
        private readonly TreasuryFiles $files,
    ) {}

    public function save(User $actor, AccessContext $context, array $data, ?int $id = null): TreasuryExpense
    {
        return $this->files->transaction(function (Closure $store) use ($actor, $context, $data, $id) {
            $unit = $this->access->unit($actor, $context, TreasuryAccess::EXPENSES, write: true);
            $query = TreasuryExpense::where('local_unit_id', $unit->id);
            if ($id === null && ($existing = (clone $query)->where('submission_key', $data['submission_key'])->first())) {
                return $existing;
            }
            $expense = $id === null ? new TreasuryExpense([
                'local_unit_id' => $unit->id, 'region_id' => $unit->region_id, 'created_by' => $actor->id,
                'submission_key' => $data['submission_key'], 'kind' => $data['kind'],
            ]) : $query->findOrFail($id);
            abort_if($expense->exists && ($expense->status !== 'draft' || $expense->kind !== $data['kind']), 409);

            $draft = $data['intent'] === 'draft';
            $supplier = $this->directory->supplierForExpense($actor, $context, $unit, $data);
            if (! $draft && $expense->kind === 'purchase' && $supplier === null) {
                throw ValidationException::withMessages(['supplier_id' => 'Selecione ou cadastre o fornecedor da compra.']);
            }
            $category = isset($data['category_id'])
                ? $this->directory->activeOption($unit, 'category', $data['category_id'], 'category_id') : null;
            $offering = isset($data['module_offering_id']) ? ModuleOffering::where('local_unit_id', $unit->id)
                ->where('region_id', $unit->region_id)->find($data['module_offering_id']) : null;
            if (isset($data['module_offering_id']) && ! $offering) {
                throw ValidationException::withMessages(['module_offering_id' => 'Escolha uma oferta de módulo deste núcleo.']);
            }

            $expense->fill([
                'status' => $draft ? 'draft' : 'open', 'description' => $data['description'] ?? null,
                'supplier_id' => $supplier?->id, 'supplier_name' => $supplier?->name,
                'category_id' => $category?->id, 'category_name' => $category?->name,
                'amount_cents' => TreasuryValues::cents($data['amount'] ?? null), 'incurred_on' => $data['incurred_on'] ?? null,
                'due_on' => $data['due_on'] ?? null, 'area' => $data['area'] ?? null, 'event_name' => $data['event_name'] ?? null,
                'module_offering_id' => $offering?->id, 'module_edition_id' => $offering?->curriculum_edition_id,
                'notes' => $data['notes'] ?? null,
            ])->save();
            TreasuryHistory::add($expense, $actor, $context, $unit,
                $draft ? AuditAction::TreasuryExpenseSaved : AuditAction::TreasuryExpenseConfirmed,
                $draft ? 'Rascunho salvo' : 'Despesa confirmada');

            if (($data['files'] ?? []) !== []) {
                $this->documents->receive($actor, $context, $unit, $expense,
                    ['submission_key' => $data['document_key']], $data['files'], $store);
            }
            if (! $draft && ($data['record_payment'] ?? false)) {
                $this->access->unit($actor, $context, TreasuryAccess::PAY);
                $this->recordPayment($actor, $context, $unit, $expense, $data, $store);
            }

            return $expense;
        });
    }

    public function pay(User $actor, AccessContext $context, int $id, array $data): void
    {
        $this->files->transaction(function (Closure $store) use ($actor, $context, $id, $data) {
            $unit = $this->access->unit($actor, $context, TreasuryAccess::PAY, write: true);
            $expense = TreasuryExpense::where('local_unit_id', $unit->id)->findOrFail($id);
            $this->recordPayment($actor, $context, $unit, $expense, $data, $store);
        });
    }

    public function addProof(User $actor, AccessContext $context, int $id, array $uploads): TreasuryExpense
    {
        return $this->files->transaction(function (Closure $store) use ($actor, $context, $id, $uploads) {
            $unit = $this->access->unit($actor, $context, TreasuryAccess::PAY, write: true);
            $expense = TreasuryExpense::where('local_unit_id', $unit->id)->findOrFail($id);
            $payment = $expense->effectivePayment()->firstOrFail();
            $before = $payment->files()->count();
            $store($expense, $payment, $uploads);
            if ($payment->files()->count() > $before) {
                TreasuryHistory::add($expense, $actor, $context, $unit, AuditAction::TreasuryFileAdded, 'Comprovante vinculado à baixa #'.$payment->id);
            }

            return $expense;
        });
    }

    public function adjust(User $actor, AccessContext $context, int $id, array $data): void
    {
        DB::transaction(function () use ($actor, $context, $id, $data) {
            $cancel = $data['decision'] === 'cancel';
            $unit = $this->access->unit($actor, $context, $cancel ? TreasuryAccess::EXPENSES : TreasuryAccess::PAY, write: true);
            $expense = TreasuryExpense::where('local_unit_id', $unit->id)->findOrFail($id);
            if ($cancel) {
                abort_unless($expense->status === 'open', 409);
                $expense->update(['status' => 'cancelled']);
                TreasuryHistory::add($expense, $actor, $context, $unit, AuditAction::TreasuryExpenseCancelled, 'Despesa cancelada', $data['reason']);

                return;
            }

            abort_unless($expense->status === 'paid', 409);
            $payment = $expense->effectivePayment()->firstOrFail();
            // Reject an outdated form after an invalidation followed by a new payment.
            abort_unless((int) $data['payment_id'] === $payment->id, 409);
            $reverse = $data['decision'] === 'reverse';
            if ($reverse && ($data['reversed_on'] < $payment->paid_on->toDateString() || $data['reversed_on'] > $this->today($unit))) {
                throw ValidationException::withMessages(['reversed_on' => 'Use uma data entre a baixa original e hoje.']);
            }
            $payment->update(['status' => $reverse ? 'reversed' : 'invalidated', 'reversed_on' => $reverse ? $data['reversed_on'] : null]);
            $expense->update(['status' => $reverse ? 'reversed' : 'open']);
            TreasuryHistory::add($expense, $actor, $context, $unit,
                $reverse ? AuditAction::TreasuryPaymentReversed : AuditAction::TreasuryPaymentInvalidated,
                $reverse ? 'Estorno da baixa #'.$payment->id : 'Baixa #'.$payment->id.' invalidada', $data['reason']);
        });
    }

    private function recordPayment(User $actor, AccessContext $context, LocalUnit $unit, TreasuryExpense $expense, array $data, Closure $store): void
    {
        if ($expense->payments()->where('submission_key', $data['payment_key'])->exists()) {
            return;
        }
        abort_unless($expense->status === 'open', 409, 'A situação da despesa mudou. Volte à despesa e confira o histórico.');
        if ($data['paid_on'] > $this->today($unit)) {
            throw ValidationException::withMessages(['paid_on' => 'Informe a data de um pagamento já realizado.']);
        }
        $account = $this->directory->activeOption($unit, 'account', $data['account_id'], 'account_id');
        $payment = $expense->payments()->create([
            'local_unit_id' => $unit->id, 'recorded_by' => $actor->id, 'account_id' => $account->id,
            'account_name' => $account->name, 'method' => $data['method'], 'submission_key' => $data['payment_key'],
            'paid_on' => $data['paid_on'], 'amount_cents' => $expense->amount_cents, 'status' => 'paid',
        ]);
        $store($expense, $payment, $data['payment_files'] ?? []);
        $expense->update(['status' => 'paid']);
        TreasuryHistory::add($expense, $actor, $context, $unit, AuditAction::TreasuryPaymentRecorded, 'Baixa #'.$payment->id.' registrada');
    }

    private function today(LocalUnit $unit): string
    {
        return now($unit->region->timezone)->toDateString();
    }
}
