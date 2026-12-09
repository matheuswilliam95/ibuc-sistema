<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TopicMessage extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['topic_id', 'author_id', 'assignment_id', 'request_key', 'body', 'sent_at', 'hidden_at'];

    protected $hidden = ['body', 'request_key'];

    protected function casts(): array
    {
        return ['body' => 'encrypted', 'sent_at' => 'immutable_datetime', 'hidden_at' => 'immutable_datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
