<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RepresentationDispute extends Model
{
    protected $fillable = ['power', 'opened_by', 'opening_reference', 'resolved_by', 'resolved_at', 'resolution_reference', 'outcome'];

    protected function casts(): array
    {
        return ['resolved_at' => 'immutable_datetime'];
    }
}
