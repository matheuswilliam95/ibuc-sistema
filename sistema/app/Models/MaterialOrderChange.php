<?php

namespace App\Models;

use App\Materials\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialOrderChange extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $guarded = ['id'];

    protected $hidden = ['receiver', 'reason', 'request_key'];

    protected function casts(): array
    {
        return ['status' => OrderStatus::class, 'version' => 'integer', 'quantity' => 'integer',
            'recorded_at' => 'immutable_datetime', 'receiver' => 'encrypted', 'reason' => 'encrypted'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
