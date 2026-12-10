<?php

namespace App\Models;

use App\Announcements\AnnouncementKind;
use App\Announcements\Audience;
use App\Announcements\Priority;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AnnouncementVersion extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $attributes = ['kind' => 'notice'];

    protected $fillable = ['announcement_id', 'region_id', 'number', 'title', 'body', 'priority', 'audience', 'published_at',
        'requires_acknowledgement', 'publication_key', 'kind'];

    protected function casts(): array
    {
        return ['priority' => Priority::class, 'audience' => Audience::class, 'kind' => AnnouncementKind::class, 'published_at' => 'immutable_datetime',
            'requires_acknowledgement' => 'boolean'];
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($later) => $later->selectRaw('1')->from('announcement_versions as later_version')
            ->whereColumn('later_version.announcement_id', 'announcement_versions.announcement_id')
            ->whereColumn('later_version.number', '>', 'announcement_versions.number'));
    }

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(AnnouncementTarget::class, 'version_id');
    }

    public function attachments(): BelongsToMany
    {
        return $this->belongsToMany(PrivateFile::class, 'announcement_version_files', 'version_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(AnnouncementDelivery::class, 'version_id');
    }

    public function obligations(): HasMany
    {
        return $this->hasMany(AcknowledgementObligation::class, 'version_id');
    }

    public function dispatch(): HasOne
    {
        return $this->hasOne(AnnouncementDispatch::class, 'version_id');
    }
}
