<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AbsenceContactAttempt extends Model
{
    public const COMPLETED = 'completed';

    public const FOLLOW_UP = 'follow_up';

    public const OUTCOMES = [
        'no_answer' => 'Sem retorno',
        self::FOLLOW_UP => 'Retorno agendado',
        self::COMPLETED => 'Contato concluído',
    ];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $guarded = ['id'];

    protected $hidden = ['note', 'request_key'];

    protected function casts(): array
    {
        return ['recorded_at' => 'immutable_datetime', 'next_contact_on' => 'immutable_date', 'note' => 'encrypted'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
