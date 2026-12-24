<?php

namespace App\Models;

use App\Organization\ResponsibilityArea;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class TreasuryExpense extends Model
{
    public const STATUSES = [
        'draft' => 'Rascunho', 'open' => 'Em aberto', 'paid' => 'Paga',
        'cancelled' => 'Cancelada', 'reversed' => 'Estornada',
    ];

    public const DOCUMENT_STATES = [
        'missing' => 'Falta documento', 'pending' => 'Aguardando conferência',
        'partial' => 'Parcial', 'complete' => 'Completa',
        'difference' => 'Valor em divergência', 'exception' => 'Encerrada com justificativa',
    ];

    protected $fillable = [
        'local_unit_id', 'region_id', 'created_by', 'submission_key', 'kind', 'status', 'description',
        'supplier_id', 'supplier_name', 'category_id', 'category_name', 'amount_cents', 'incurred_on',
        'due_on', 'area', 'event_name', 'module_offering_id', 'module_edition_id', 'notes', 'document_exception',
    ];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer', 'incurred_on' => 'immutable_date', 'due_on' => 'immutable_date',
            'area' => ResponsibilityArea::class, 'documented_cents' => 'integer',
            'uncovered_cents' => 'integer',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(TreasurySupplier::class);
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(ModuleOffering::class, 'module_offering_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TreasuryDocument::class, 'expense_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(TreasuryPayment::class, 'expense_id');
    }

    public function effectivePayment(): HasOne
    {
        return $this->hasOne(TreasuryPayment::class, 'expense_id')->whereIn('status', ['paid', 'reversed']);
    }

    public function activity(): HasMany
    {
        return $this->hasMany(TreasuryExpenseEvent::class, 'expense_id')->latest('id');
    }
}
