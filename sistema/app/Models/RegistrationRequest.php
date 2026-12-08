<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RegistrationRequest extends Model
{
    protected $fillable = ['user_id', 'invitation_id'];

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(AccountLink::class, 'invitation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function representationRequests(): HasMany
    {
        return $this->hasMany(RepresentationRequest::class);
    }
}
