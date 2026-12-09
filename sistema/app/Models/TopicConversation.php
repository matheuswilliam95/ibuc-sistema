<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TopicConversation extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['public_id', 'family_user_id', 'guardian_link_id', 'last_message_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'immutable_datetime'];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(ClassroomTopic::class);
    }

    public function guardianLink(): BelongsTo
    {
        return $this->belongsTo(GuardianLink::class);
    }

    public function familyUser(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TopicMessage::class, 'conversation_id');
    }
}
