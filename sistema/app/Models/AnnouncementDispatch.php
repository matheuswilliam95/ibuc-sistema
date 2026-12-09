<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnnouncementDispatch extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'announcement_outbox';

    protected $primaryKey = 'version_id';

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['version_id', 'available_at', 'processed_at', 'attempts', 'last_failure_at'];

    protected function casts(): array
    {
        return ['available_at' => 'immutable_datetime', 'processed_at' => 'immutable_datetime', 'last_failure_at' => 'immutable_datetime'];
    }
}
