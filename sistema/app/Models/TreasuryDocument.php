<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class TreasuryDocument extends Model
{
    public const KINDS = ['invoice' => 'Nota fiscal', 'coupon' => 'Cupom fiscal', 'receipt' => 'Recibo de compra'];

    public const STATUSES = ['pending' => 'Aguardando conferência', 'accepted' => 'Aceito', 'rejected' => 'Recusado'];

    protected $fillable = [
        'expense_id', 'local_unit_id', 'submitted_by', 'submission_key', 'status', 'kind', 'number',
        'series', 'issuer', 'issuer_tax_id', 'recipient_tax_id', 'access_key', 'number_identity', 'amount_cents', 'issued_on',
    ];

    protected function casts(): array
    {
        return ['issued_on' => 'immutable_date', 'amount_cents' => 'integer'];
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(TreasuryExpense::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(TreasuryFile::class, 'document_id')->orderBy('id');
    }
}
