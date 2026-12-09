<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

class EventRegistrationWindow extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'occurrence_id';

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['capacity', 'opens_at', 'closes_at'];

    protected function casts(): array
    {
        return ['capacity' => 'integer', 'opens_at' => 'immutable_datetime', 'closes_at' => 'immutable_datetime'];
    }

    public function deadline(CalendarOccurrence $date): CarbonImmutable
    {
        return min($this->closes_at, $date->starts_at);
    }

    public function isOpenFor(CalendarOccurrence $date): bool
    {
        $instant = now();

        return $date->acceptsRegistration() && $instant >= $this->opens_at && $instant < $this->deadline($date);
    }
}
