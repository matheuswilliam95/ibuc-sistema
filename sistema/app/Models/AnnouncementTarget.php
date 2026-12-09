<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnnouncementTarget extends Model
{
    public $timestamps = false;

    protected $fillable = ['version_id', 'region_id', 'local_unit_id', 'classroom_id', 'scope_key', 'label'];
}
