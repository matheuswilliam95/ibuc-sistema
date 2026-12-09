<?php

namespace App\Models;

use App\Access\AccessContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AcknowledgementParticipant extends Model
{
    public $timestamps = false;

    protected $fillable = ['delivery_id', 'guardian_link_id', 'assignment_id', 'scope_keys'];

    protected function casts(): array
    {
        return ['scope_keys' => 'array'];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(AnnouncementDelivery::class);
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(AcknowledgementObligation::class);
    }

    public function reminders(): BelongsToMany
    {
        return $this->belongsToMany(AcknowledgementReminder::class, 'acknowledgement_reminder_recipients', 'participant_id', 'reminder_id');
    }

    public function scopeForContext(Builder $query, AccessContext $context): Builder
    {
        return $query->where($context->kind === 'family' ? 'guardian_link_id' : 'assignment_id', $context->id);
    }

    public function context(): AccessContext
    {
        return $this->guardian_link_id
            ? new AccessContext($this->delivery->user_id, 'family', $this->guardian_link_id)
            : new AccessContext($this->delivery->user_id, 'assignment', $this->assignment_id);
    }
}
