<?php

namespace App\Models;

use App\Announcements\PhoneOutcome;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcknowledgementPhoneCall extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['participant_id', 'operator_id', 'assignment_id', 'request_key', 'outcome', 'recorded_at'];

    protected function casts(): array
    {
        return ['outcome' => PhoneOutcome::class, 'recorded_at' => 'immutable_datetime'];
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(AcknowledgementParticipant::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
