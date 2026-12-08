<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CollaboratorProfile extends Model
{
    protected $fillable = ['access_assignment_id', 'preferred_name', 'phone', 'updated_by'];

    protected $hidden = ['preferred_name', 'phone'];

    protected function casts(): array
    {
        return ['preferred_name' => 'encrypted', 'phone' => 'encrypted'];
    }
}
