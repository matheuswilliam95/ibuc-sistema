<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class TreasuryPayment extends Model
{
    public const METHODS = [
        'pix' => 'Pix', 'cash' => 'Dinheiro', 'card' => 'Cartão',
        'transfer' => 'Transferência', 'boleto' => 'Boleto', 'other' => 'Outro',
    ];

    protected $fillable = [
        'expense_id', 'local_unit_id', 'recorded_by', 'account_id', 'account_name',
        'method', 'submission_key', 'amount_cents', 'paid_on', 'status', 'reversed_on',
    ];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'paid_on' => 'immutable_date', 'reversed_on' => 'immutable_date'];
    }

    public function files(): HasMany
    {
        return $this->hasMany(TreasuryFile::class, 'payment_id')->orderBy('id');
    }
}
