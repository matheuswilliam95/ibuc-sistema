<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassroomTopic extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['public_id', 'region_id', 'local_unit_id', 'classroom_id', 'author_id', 'assignment_id',
        'title', 'body', 'published_at', 'closed_at', 'hidden_at'];

    protected function casts(): array
    {
        return ['published_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime', 'hidden_at' => 'immutable_datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(TopicConversation::class, 'topic_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(TopicReport::class, 'topic_id');
    }

    public function acceptsReplies(): bool
    {
        return $this->closed_at === null && $this->hidden_at === null;
    }
}
