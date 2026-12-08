<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EnrollmentRequest extends Model
{
    public const LABELS = [
        'submitted' => 'Aguardando análise', 'waiting' => 'Em espera',
        'approved' => 'Aprovada', 'declined' => 'Recusada',
    ];

    public const WAITING_LABELS = [
        'started' => 'O módulo já iniciou. A família pode solicitar uma nova oferta.',
        'closed' => 'O período da oferta terminou. A família pode solicitar uma nova oferta.',
        'capacity' => 'A turma ou a oferta atingiu sua capacidade.',
    ];

    protected $fillable = ['guardian_link_id', 'dependent_person_id', 'requested_by', 'classroom_id', 'module_offering_id',
        'status', 'waiting_reason', 'reviewed_by', 'reviewed_at', 'decision_reference'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'immutable_datetime'];
    }

    public function dependent(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'dependent_person_id');
    }

    public function guardianLink(): BelongsTo
    {
        return $this->belongsTo(GuardianLink::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function enrollment(): HasOne
    {
        return $this->hasOne(Enrollment::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['submitted', 'waiting'], true);
    }
}
