<?php

namespace App\Models;

use App\Announcements\Audience;
use App\Announcements\Priority;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AnnouncementVersion extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['announcement_id', 'region_id', 'number', 'title', 'body', 'priority', 'audience', 'published_at'];

    protected function casts(): array
    {
        return ['priority' => Priority::class, 'audience' => Audience::class, 'published_at' => 'immutable_datetime'];
    }

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(AnnouncementTarget::class, 'version_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(AnnouncementDelivery::class, 'version_id');
    }

    public function dispatch(): HasOne
    {
        return $this->hasOne(AnnouncementDispatch::class, 'version_id');
    }
}
