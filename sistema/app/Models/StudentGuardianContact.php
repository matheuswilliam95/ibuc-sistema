<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentGuardianContact extends Model
{
    protected $fillable = ['student_profile_id', 'person_id', 'guardian_link_id', 'phone'];

    protected $hidden = ['phone'];

    protected function casts(): array
    {
        return ['phone' => 'encrypted'];
    }
}
