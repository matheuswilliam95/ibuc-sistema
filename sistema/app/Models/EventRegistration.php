<?php

namespace App\Models;

use App\Calendar\RegistrationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventRegistration extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => RegistrationStatus::class, 'submitted_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime'];
    }

    public function dependent(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'dependent_person_id');
    }

    public function occurrence(): BelongsTo
    {
        return $this->belongsTo(CalendarOccurrence::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }
}
