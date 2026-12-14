<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class UnitWaitlistEntry extends Model
{
    use MassPrunable;

    public const RELATIONSHIPS = ['mother' => 'Mãe', 'father' => 'Pai', 'guardian' => 'Responsável legal'];

    public const SEXES = ['male' => 'Masculino', 'female' => 'Feminino'];

    public $timestamps = false;

    protected $fillable = ['deduplication_key', 'details', 'created_at', 'expires_at', 'contacted_at'];

    protected $hidden = ['deduplication_key', 'details'];

    protected function casts(): array
    {
        return [
            'details' => 'encrypted:array', 'created_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime', 'contacted_at' => 'immutable_datetime',
        ];
    }

    public function scopeUnexpired(Builder $query): Builder
    {
        return $query->where('expires_at', '>', now());
    }

    public function prunable(): Builder
    {
        return static::where('expires_at', '<=', now());
    }
}
