<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuardianLink extends Model
{
    protected $table = 'guardian_links';

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['guardian_person_id', 'dependent_person_id', 'status', 'can_view', 'starts_at', 'ends_at', 'verified_by', 'verified_at', 'revoked_at'];

    protected function casts(): array
    {
        return ['can_view' => 'boolean', 'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'verified_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }

    public function dependent(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'dependent_person_id');
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'guardian_person_id');
    }
}
