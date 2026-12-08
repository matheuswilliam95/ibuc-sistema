<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationRequest extends Model
{
    protected $fillable = ['user_id', 'invitation_id'];

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(AccountLink::class, 'invitation_id');
    }
}
