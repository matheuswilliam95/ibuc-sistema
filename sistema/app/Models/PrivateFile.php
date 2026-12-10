<?php

namespace App\Models;

use App\Announcements\Audience;
use App\Library\LibraryFormat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PrivateFile extends Model
{
    public const UPDATED_AT = null;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $attributes = ['audience' => 'community'];

    protected $fillable = ['public_id', 'upload_key', 'region_id', 'local_unit_id', 'classroom_id', 'title', 'format',
        'audience', 'size_bytes', 'sha256', 'uploaded_by', 'withdrawn_by', 'withdrawn_at'];

    protected $hidden = ['upload_key', 'sha256'];

    protected function casts(): array
    {
        return ['format' => LibraryFormat::class, 'audience' => Audience::class, 'created_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime', 'size_bytes' => 'integer'];
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('withdrawn_at'));
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function localUnit(): BelongsTo
    {
        return $this->belongsTo(LocalUnit::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function origin(): Classroom|LocalUnit|Region
    {
        return $this->classroom ?? $this->localUnit ?? $this->region;
    }

    public function scopeLabel(): string
    {
        return match (true) {
            $this->classroom_id !== null => $this->classroom->name.' · '.$this->localUnit->name,
            $this->local_unit_id !== null => 'Núcleo · '.$this->localUnit->name,
            default => 'Regional · '.$this->region->name,
        };
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function storageKey(): string
    {
        return 'materials/'.$this->public_id;
    }

    public function downloadName(): string
    {
        $stem = Str::slug(Str::limit($this->title, 80, ''));

        return ($stem ?: 'material').'.'.$this->format->extension();
    }
}
