<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CalendarSetting extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'local_unit_id';

    protected $fillable = ['local_unit_id', 'requires_approval', 'approver_assignment_id'];

    protected function casts(): array
    {
        return ['requires_approval' => 'boolean'];
    }
}
