<?php

namespace App\Models;

use App\Representation\FamilyPower;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GuardianLink extends Model
{
    protected $table = 'guardian_links';

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $fillable = ['guardian_person_id', 'dependent_person_id', 'status', 'kind', 'starts_at', 'ends_at',
        'can_view', 'can_confirm', 'can_enroll', 'can_decide_image', 'can_authorize_pickup', 'can_pick_up',
        'verified_by', 'verified_at', 'verification_reference', 'sponsor_link_id', 'revoked_by', 'revoked_at', 'revocation_reference'];

    protected function casts(): array
    {
        return [
            'can_view' => 'boolean', 'can_confirm' => 'boolean', 'can_enroll' => 'boolean',
            'can_decide_image' => 'boolean', 'can_authorize_pickup' => 'boolean', 'can_pick_up' => 'boolean',
            'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime',
        ];
    }

    public function scopeInEffect(Builder $query): Builder
    {
        $instant = now();

        return $query->where('status', 'verified')->whereNull('revoked_at')
            ->where('verified_at', '<=', $instant)->where('starts_at', '<=', $instant)
            ->where(fn (Builder $period) => $period->whereNull('ends_at')->orWhere('ends_at', '>', $instant));
    }

    public function scopeWithPower(Builder $query, FamilyPower $power): Builder
    {
        $query->where($power->column(), true)
            ->whereDoesntHave('representationRequest.disputes', fn (Builder $disputes) => $disputes
                ->where('power', $power->value)->whereNull('resolved_at'));

        if ($power !== FamilyPower::PickUp) {
            return $query->where('kind', 'representative');
        }

        return $query->where(function (Builder $kind) {
            $kind->where('kind', 'representative')->orWhere(fn (Builder $pickup) => $pickup
                ->where('kind', 'pickup')
                ->whereHas('sponsor', fn (Builder $sponsor) => $sponsor->inEffect()->withPower(FamilyPower::AuthorizePickup)));
        });
    }

    public function scopeForFamilyContext(Builder $query): Builder
    {
        return $query->inEffect()->where('kind', 'representative')->where(function (Builder $powers) {
            foreach (FamilyPower::cases() as $power) {
                $powers->orWhere(fn (Builder $grant) => $grant->withPower($power));
            }
        });
    }

    public function allows(FamilyPower $power): bool
    {
        return self::inEffect()->withPower($power)->whereKey($this->id)->exists();
    }

    public function dependent(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'dependent_person_id');
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'guardian_person_id');
    }

    public function representationRequest(): HasOne
    {
        return $this->hasOne(RepresentationRequest::class);
    }

    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'sponsor_link_id');
    }

    public function supportContacts(): HasMany
    {
        return $this->hasMany(self::class, 'sponsor_link_id');
    }

    public function intakeEnrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'intake_guardian_link_id');
    }
}
