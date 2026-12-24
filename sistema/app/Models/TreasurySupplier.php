<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class TreasurySupplier extends Model
{
    protected $fillable = ['local_unit_id', 'name', 'normalized_name', 'cnpj', 'contact', 'phone', 'email', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
