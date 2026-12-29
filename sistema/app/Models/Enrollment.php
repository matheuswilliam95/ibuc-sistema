<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Expression;

class Enrollment extends Model
{
    public const TRANSFER_REASONS = [
        'schedule' => 'Ajuste de horário', 'capacity' => 'Redistribuição de vagas', 'organization' => 'Organização da turma',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected $fillable = ['dependent_person_id', 'classroom_id', 'module_offering_id', 'curriculum_module_id',
        'pedagogical_rule_id', 'rule_version', 'enrollment_request_id', 'previous_enrollment_id', 'approved_by',
        'approved_at', 'decision_reference', 'transfer_reason', 'starts_at', 'ends_at', 'enrollment_demo',
        'waitlist_entry_id', 'direct_intake_id', 'intake_guardian_link_id', 'signed_document_id'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime',
            'enrollment_demo' => 'boolean'];
    }

    public function scopeEffectiveAt(Builder $query, CarbonInterface|Expression $instant): Builder
    {
        $instant = $instant instanceof CarbonInterface ? $instant->format('Y-m-d H:i:s.uP') : $instant;

        return $query->where('starts_at', '<=', $instant)->where('ends_at', '>', $instant);
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->successor !== null => 'Transferida',
            $this->ends_at->isPast() || $this->ends_at->equalTo(now()) => 'Encerrada',
            default => 'Vigente',
        };
    }

    public function dependent(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'dependent_person_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function signedDocument(): BelongsTo
    {
        return $this->belongsTo(EnrollmentSignedDocument::class, 'signed_document_id');
    }

    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_enrollment_id');
    }

    public function successor(): HasOne
    {
        return $this->hasOne(self::class, 'previous_enrollment_id');
    }
}
