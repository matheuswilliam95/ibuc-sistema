<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentGuardianContact extends Model
{
    protected $fillable = ['student_profile_id', 'person_id', 'guardian_link_id', 'phone'];

    protected $hidden = ['phone'];

    protected function casts(): array
    {
        return ['phone' => 'encrypted'];
    }

    public function guardianLink(): BelongsTo
    {
        return $this->belongsTo(GuardianLink::class);
    }
}
