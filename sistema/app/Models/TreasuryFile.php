<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class TreasuryFile extends Model
{
    protected $fillable = [
        'expense_id', 'local_unit_id', 'document_id', 'payment_id', 'path',
        'mime', 'extension', 'sha256', 'size_bytes',
    ];

    public function downloadName(): string
    {
        return ($this->payment_id ? 'comprovante-' : 'notinha-').$this->id.'.'.$this->extension;
    }
}
