<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AcknowledgementReminder extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['operator_id', 'assignment_id', 'request_key', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'immutable_datetime'];
    }

    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(AcknowledgementParticipant::class, 'acknowledgement_reminder_recipients', 'reminder_id', 'participant_id');
    }
}
