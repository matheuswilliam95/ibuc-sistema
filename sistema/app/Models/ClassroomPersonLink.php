<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassroomPersonLink extends Model
{
    protected $table = 'classroom_person_links';

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['person_id', 'classroom_id', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id');
    }

    public function scopeEffectiveAt(Builder $query, CarbonInterface $instant): Builder
    {
        $time = $instant->format('Y-m-d H:i:s.uP');

        return $query->where('starts_at', '<=', $time)
            ->where(fn (Builder $period) => $period->whereNull('ends_at')->orWhere('ends_at', '>', $time));
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'classroom_id');
    }
}
