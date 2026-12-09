<?php

namespace App\Models;

use App\Topics\ReportReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TopicReport extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['public_id', 'message_id', 'reporter_id', 'reporter_guardian_link_id', 'reporter_assignment_id',
        'reason', 'details', 'submitted_at', 'decision', 'reviewed_by', 'review_assignment_id', 'reviewed_at'];

    protected $hidden = ['details', 'reporter_id', 'reporter_guardian_link_id', 'reporter_assignment_id'];

    protected function casts(): array
    {
        return ['reason' => ReportReason::class, 'details' => 'encrypted', 'submitted_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime'];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(ClassroomTopic::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(TopicMessage::class);
    }
}
