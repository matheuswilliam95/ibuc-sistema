<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AcknowledgementObligation extends Model
{
    public $timestamps = false;

    protected $fillable = ['dependent_person_id', 'staff_user_id'];

    public function version(): BelongsTo
    {
        return $this->belongsTo(AnnouncementVersion::class, 'version_id');
    }

    public function dependent(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'dependent_person_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_user_id');
    }

    public function subjectName(): string
    {
        return $this->dependent?->name ?? $this->staff->name;
    }

    public function participants(): HasMany
    {
        return $this->hasMany(AcknowledgementParticipant::class, 'obligation_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(AcknowledgementReceipt::class, 'obligation_id');
    }

    public function confirmation(): HasOne
    {
        return $this->hasOne(AcknowledgementReceipt::class, 'obligation_id')->oldestOfMany();
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(AcknowledgementReminder::class, 'obligation_id');
    }

    public function phoneCalls(): HasMany
    {
        return $this->hasMany(AcknowledgementPhoneCall::class, 'obligation_id');
    }
}
