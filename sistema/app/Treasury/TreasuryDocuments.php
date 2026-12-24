<?php

namespace App\Treasury;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Models\LocalUnit;
use App\Models\TreasuryDocument;
use App\Models\TreasuryExpense;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TreasuryDocuments
{
    public function __construct(private readonly TreasuryAccess $access, private readonly TreasuryFiles $files) {}

    public function submit(User $actor, AccessContext $context, int $expenseId, array $data, array $uploads): TreasuryDocument
    {
        return $this->files->transaction(function (Closure $store) use ($actor, $context, $expenseId, $data, $uploads) {
            $unit = $this->access->unit($actor, $context, TreasuryAccess::EXPENSES, write: true);
            $expense = TreasuryExpense::where('local_unit_id', $unit->id)->findOrFail($expenseId);

            return $this->receive($actor, $context, $unit, $expense, $data, $uploads, $store);
        });
    }

    public function receive(
        User $actor,
        AccessContext $context,
        LocalUnit $unit,
        TreasuryExpense $expense,
        array $data,
        array $uploads,
        Closure $store,
    ): TreasuryDocument {
        abort_unless(in_array($expense->status, ['draft', 'open', 'paid', 'reversed'], true), 409);
        if ($existing = $expense->documents()->where('submission_key', $data['submission_key'])->first()) {
            return $existing;
        }
        $details = $this->details($data);
        $this->requireUnique($unit, $details);
        $document = $expense->documents()->create($details + [
            'local_unit_id' => $unit->id, 'submitted_by' => $actor->id,
            'submission_key' => $data['submission_key'], 'status' => 'pending',
        ]);
        $store($expense, $document, $uploads);
        $expense->update(['document_exception' => null]);
        TreasuryHistory::add($expense, $actor, $context, $unit, AuditAction::TreasuryDocumentSubmitted, 'Notinha #'.$document->id.' enviada para conferência');

        return $document;
    }

    public function addFiles(User $actor, AccessContext $context, int $id, array $uploads): TreasuryExpense
    {
        return $this->files->transaction(function (Closure $store) use ($actor, $context, $id, $uploads) {
            $unit = $this->access->unit($actor, $context, TreasuryAccess::EXPENSES, write: true);
            $document = TreasuryDocument::where('local_unit_id', $unit->id)->with('expense')->findOrFail($id);
            abort_if($document->status === 'rejected' || $document->expense->status === 'cancelled', 409);
            $before = $document->files()->count();
            $store($document->expense, $document, $uploads);
            if ($document->files()->count() > $before) {
                TreasuryHistory::add($document->expense, $actor, $context, $unit, AuditAction::TreasuryFileAdded, 'Arquivos adicionados à notinha #'.$document->id);
            }

            return $document->expense;
        });
    }

    public function review(User $actor, AccessContext $context, int $id, array $data): TreasuryExpense
    {
        return DB::transaction(function () use ($actor, $context, $id, $data) {
            $unit = $this->access->unit($actor, $context, TreasuryAccess::REVIEW, write: true);
            $document = TreasuryDocument::where('local_unit_id', $unit->id)->with('expense')->findOrFail($id);
            $expense = $document->expense;
            abort_unless(in_array($expense->status, ['open', 'paid', 'reversed'], true), 409);
            $status = $data['decision'];
            abort_unless($status === 'pending' ? $document->status !== 'pending' : $document->status === 'pending', 409);

            if ($status === 'accepted') {
                $details = $this->details($data);
                $this->requireUnique($unit, $details, $document->id);
                if (! $document->files()->exists()) {
                    throw ValidationException::withMessages(['files' => 'Anexe o documento de compra antes de aceitá-lo.']);
                }
                $document->fill($details);
            } elseif ($status === 'pending') {
                $this->requireUnique($unit, $document->only(['access_key', 'number_identity']), $document->id);
            }
            $document->update(['status' => $status]);
            $expense->update(['document_exception' => null]);
            $result = match ($status) {
                'accepted' => 'aceita',
                'rejected' => 'recusada',
                'pending' => 'reaberta',
            };
            TreasuryHistory::add($expense, $actor, $context, $unit, AuditAction::TreasuryDocumentReviewed,
                'Notinha #'.$document->id.' '.$result, $data['reason'] ?? null);

            return $expense;
        });
    }

    public function exception(User $actor, AccessContext $context, int $id, ?string $reason): void
    {
        DB::transaction(function () use ($actor, $context, $id, $reason) {
            $unit = $this->access->unit($actor, $context, TreasuryAccess::REVIEW, write: true);
            $expense = TreasuryExpense::where('local_unit_id', $unit->id)->where('kind', 'purchase')->findOrFail($id);
            abort_unless(in_array($expense->status, ['open', 'paid', 'reversed'], true), 409);
            if ($reason !== null && $expense->documents()->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['reason' => 'Confira os documentos recebidos antes de encerrar a pendência.']);
            }
            $expense->update(['document_exception' => $reason]);
            TreasuryHistory::add($expense, $actor, $context, $unit, AuditAction::TreasuryDocumentException,
                $reason === null ? 'Pendência documental reaberta' : 'Pendência documental encerrada', $reason);
        });
    }

    private function details(array $data): array
    {
        $issuerId = TreasuryValues::taxId($data['issuer_tax_id'] ?? null, 'issuer_tax_id', allowCpf: true);
        $identity = null;
        if (isset($data['number'], $data['kind']) && ($issuerId || isset($data['issuer']))) {
            $number = Str::lower(Str::squish($data['number']));
            $series = Str::lower(Str::squish($data['series'] ?? ''));
            $issuer = $issuerId ?? TreasuryValues::name($data['issuer']);
            $identity = hash('sha256', json_encode([$issuer, $data['kind'], ltrim($series, '0'), ltrim($number, '0')], JSON_THROW_ON_ERROR));
        }

        return [
            'kind' => $data['kind'] ?? null, 'number' => $data['number'] ?? null, 'series' => $data['series'] ?? null,
            'issuer' => $data['issuer'] ?? null, 'issuer_tax_id' => $issuerId,
            'recipient_tax_id' => TreasuryValues::taxId($data['recipient_tax_id'] ?? null, 'recipient_tax_id', allowCpf: true),
            'issued_on' => $data['issued_on'] ?? null, 'access_key' => $data['access_key'] ?? null,
            'amount_cents' => TreasuryValues::cents($data['amount'] ?? null), 'number_identity' => $identity,
        ];
    }

    private function requireUnique(LocalUnit $unit, array $details, ?int $except = null): void
    {
        $key = $details['access_key'];
        $number = $details['number_identity'];
        if (($key !== null || $number !== null) && TreasuryDocument::where('local_unit_id', $unit->id)
            ->where('status', '<>', 'rejected')->when($except, fn ($query) => $query->whereKeyNot($except))
            ->where(fn ($query) => $query->when($key !== null, fn ($match) => $match->orWhere('access_key', $key))
                ->when($number !== null, fn ($match) => $match->orWhere('number_identity', $number)))->exists()) {
            throw ValidationException::withMessages(['number' => 'Já existe uma notinha com esta identificação neste núcleo. Anexe outra via ao documento já cadastrado.']);
        }
    }
}
