<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class TreasuryOption extends Model
{
    public const LABELS = ['category' => 'Categoria', 'account' => 'Conta de saída'];

    protected $fillable = ['local_unit_id', 'kind', 'name', 'normalized_name', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
