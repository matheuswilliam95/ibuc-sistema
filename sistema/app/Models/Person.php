<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Person extends Model
{
    protected $table = 'people';

    protected $fillable = ['reference', 'name'];

    public function classroomLinks(): HasMany
    {
        return $this->hasMany(ClassroomPersonLink::class, 'person_id');
    }
}
