<?php

namespace App\Models;

use App\Calendar\SeriesFrequency;
use Illuminate\Database\Eloquent\Model;

class CalendarSeries extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'event_id';

    protected $fillable = ['frequency', 'occurrence_count'];

    protected function casts(): array
    {
        return ['frequency' => SeriesFrequency::class, 'occurrence_count' => 'integer'];
    }
}
