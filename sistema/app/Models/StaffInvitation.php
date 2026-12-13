<?php

namespace App\Models;

use App\Access\RoleCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffInvitation extends Model
{
    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['account_link_id', 'issuer_assignment_id', 'assignment_id', 'replaces_assignment_id', 'classroom_id',
        'name', 'role', 'starts_at', 'ends_at', 'request_key', 'request_fingerprint', 'unit_responsibility_member_id'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(AccountLink::class, 'account_link_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(AccessAssignment::class);
    }

    public function replaces(): BelongsTo
    {
        return $this->belongsTo(AccessAssignment::class, 'replaces_assignment_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function responsibilityMember(): BelongsTo
    {
        return $this->belongsTo(UnitResponsibilityMember::class, 'unit_responsibility_member_id');
    }

    public function placementLabel(): string
    {
        $responsibility = $this->responsibilityMember?->responsibility;
        if ($responsibility) {
            return $responsibility->area->label().($responsibility->level ? ' · '.$responsibility->level->name : '');
        }

        return RoleCatalog::LABELS[$this->role].($this->classroom ? ' · '.$this->classroom->name : '');
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->link->revoked_at !== null => 'Cancelado',
            $this->assignment?->status === 'revoked' => 'Atribuição revogada',
            $this->ends_at !== null && $this->ends_at <= now() => 'Período encerrado',
            $this->assignment?->status === 'active' => $this->starts_at > now() ? 'Programado' : 'Vigente',
            $this->assignment !== null => $this->assignment->user->hasVerifiedEmail() ? 'Aguardando aprovação' : 'Aguardando confirmação de e-mail',
            $this->link->expires_at <= now() => 'Convite vencido',
            $this->link->assisted_issued_at === null && ! str_ends_with($this->link->recipient, '@example.invalid') => 'Aguardando entrega do convite',
            default => 'Aguardando aceite',
        };
    }
}
