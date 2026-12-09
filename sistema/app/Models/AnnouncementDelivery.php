<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnnouncementDelivery extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['version_id', 'user_id', 'contexts', 'delivered_at', 'suppressed_at', 'opened_at'];

    protected $hidden = ['contexts'];

    protected function casts(): array
    {
        return ['contexts' => 'array', 'delivered_at' => 'immutable_datetime', 'suppressed_at' => 'immutable_datetime',
            'opened_at' => 'immutable_datetime'];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(AnnouncementVersion::class, 'version_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(AcknowledgementParticipant::class, 'delivery_id');
    }
}
