<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class StudentProfile extends Model
{
    protected $fillable = ['person_id', 'local_unit_id', 'birth_date', 'city', 'state', 'updated_by'];

    protected $hidden = ['birth_date', 'city', 'state'];

    protected function casts(): array
    {
        return ['birth_date' => 'encrypted', 'city' => 'encrypted', 'state' => 'encrypted'];
    }

    public function age(string $timezone): ?int
    {
        return $this->birth_date ? Carbon::parse($this->birth_date, $timezone)->age : null;
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(StudentGuardianContact::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
