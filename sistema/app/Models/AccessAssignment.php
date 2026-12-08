<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccessAssignment extends Model
{
    protected $table = 'access_assignments';

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['user_id', 'role', 'scope', 'region_id', 'local_unit_id', 'classroom_id', 'starts_at', 'ends_at', 'is_substitute', 'status', 'requested_by', 'approved_by', 'approved_at', 'revoked_by', 'revoked_at', 'reason', 'decision_reference', 'request_key', 'request_fingerprint'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'is_substitute' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    public function localUnit(): BelongsTo
    {
        return $this->belongsTo(LocalUnit::class, 'local_unit_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }
}
