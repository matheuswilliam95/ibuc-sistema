<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RepresentationRequest extends Model
{
    protected $fillable = ['registration_request_id', 'dependent_code', 'status', 'guardian_link_id',
        'reviewed_by', 'reviewed_at', 'decision_reference'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'immutable_datetime'];
    }

    public function registrationRequest(): BelongsTo
    {
        return $this->belongsTo(RegistrationRequest::class);
    }

    public function guardianLink(): BelongsTo
    {
        return $this->belongsTo(GuardianLink::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(RepresentationDispute::class);
    }

    public function statusLabel(): string
    {
        $underReview = $this->disputes->contains(fn (RepresentationDispute $dispute) => $dispute->resolved_at === null);

        return match ($this->status) {
            'pending' => $underReview ? 'Em revisão' : 'Aguardando conferência',
            'approved' => match (true) {
                $this->guardianLink->status === 'revoked' => 'Vínculo encerrado',
                $this->guardianLink->starts_at->isFuture() => 'Vínculo programado',
                $this->guardianLink->ends_at?->lessThanOrEqualTo(now()) => 'Vínculo vencido',
                $underReview => 'Vínculo em revisão',
                default => 'Vínculo conferido',
            },
            'declined' => 'Pedido não aprovado',
        };
    }
}
