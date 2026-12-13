<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CalendarMunicipality extends Model
{
    protected $fillable = ['ibge_code', 'name', 'uf'];

    protected function casts(): array
    {
        return ['ibge_code' => 'integer'];
    }
}
