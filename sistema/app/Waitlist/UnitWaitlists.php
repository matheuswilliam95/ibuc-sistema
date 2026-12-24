<?php

namespace App\Waitlist;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\LocalUnit;
use App\Models\UnitWaitlist;
use App\Models\UnitWaitlistEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class UnitWaitlists
{
    public const NOTICE_TEXT_VERSION = 2;

    public const HEALTH_CONSENT = 'Autorizo o uso das informações de saúde que eu fornecer para planejar os cuidados da criança ou adolescente em uma eventual participação nas atividades do núcleo.';

    public const DENOMINATION_CONSENT = 'Autorizo o uso da igreja ou denominação que eu informar para orientar o atendimento da minha família pela secretaria do núcleo.';

    public function __construct(private readonly WaitlistAccess $access) {}

    public function configure(User $actor, AccessContext $context, LocalUnit $unit, array $fields, bool $open): void
    {
        DB::transaction(function () use ($actor, $context, $unit, $fields, $open): void {
            abort_unless($this->access->permissions($actor, $context, $unit)['manage'], 403);
            LocalUnit::whereKey($unit->id)->lockForUpdate()->firstOrFail();
            $list = UnitWaitlist::where('local_unit_id', $unit->id)->lockForUpdate()->first()
                ?? new UnitWaitlist(['local_unit_id' => $unit->id, 'public_token' => bin2hex(random_bytes(16))]);
            abort_if($list->is_open && ! $open, 409);
            $list->fill($fields + ['is_open' => $open]);
            if ($list->exists && $list->isDirty(['controller_name', 'privacy_email', 'retention_days', 'is_open'])) {
                $list->notice_version++;
            }
            $list->save();
            AuditTrail::record($open ? AuditAction::WaitlistOpened : AuditAction::WaitlistConfigured, $actor->id, $list->id, $unit, $context);
        });
    }

    public function pause(User $actor, AccessContext $context, LocalUnit $unit): void
    {
        DB::transaction(function () use ($actor, $context, $unit): void {
            abort_unless($this->access->permissions($actor, $context, $unit)['manage'], 403);
            $list = UnitWaitlist::where('local_unit_id', $unit->id)->lockForUpdate()->firstOrFail();
            if ($list->is_open) {
                $list->update(['is_open' => false, 'notice_version' => $list->notice_version + 1]);
                AuditTrail::record(AuditAction::WaitlistPaused, $actor->id, $list->id, $unit, $context);
            }
        });
    }

    public function submit(string $token, array $fields): void
    {
        DB::transaction(function () use ($token, $fields): void {
            $list = UnitWaitlist::where('public_token', $token)->where('is_open', true)->sharedLock()->firstOrFail();
            if ((int) $fields['notice_version'] !== $list->notice_version) {
                throw ValidationException::withMessages(['consent' => 'O aviso de privacidade mudou. Leia o novo aviso e confirme antes de enviar.']);
            }

            $key = hash_hmac('sha256', json_encode([
                Str::lower(Str::squish($fields['child_name'])), $fields['birth_date'], $fields['guardian_phone'],
            ], JSON_THROW_ON_ERROR), config('app.key'));
            $list->entries()->where('deduplication_key', $key)->where('expires_at', '<=', now())->delete();
            $details = [
                'guardian_name' => $fields['guardian_name'],
                'guardian_relationship' => $fields['guardian_relationship'],
                'guardian_phone' => $fields['guardian_phone'],
                'guardian_additional_phone' => $fields['guardian_additional_phone'] ?? null,
                'guardian_email' => $fields['guardian_email'] ?? null,
                'address' => $fields['address'] ?? null,
                'child_name' => $fields['child_name'],
                'birth_date' => $fields['birth_date'],
                'child_sex' => $fields['child_sex'] ?? null,
                'notice' => [
                    'text_version' => self::NOTICE_TEXT_VERSION,
                    'settings_version' => $list->notice_version,
                    'controller_name' => $list->controller_name,
                    'privacy_email' => $list->privacy_email,
                    'retention_days' => $list->retention_days,
                ],
            ];
            if (isset($fields['health_consent'], $fields['health'])) {
                $details['health'] = ['value' => $fields['health'], 'consent' => self::HEALTH_CONSENT];
            }
            if (isset($fields['denomination_consent'], $fields['denomination'])) {
                $details['denomination'] = ['value' => $fields['denomination'], 'consent' => self::DENOMINATION_CONSENT];
            }
            $entry = $list->entries()->firstOrCreate(['deduplication_key' => $key], [
                'details' => $details, 'created_at' => now(), 'expires_at' => now()->addDays($list->retention_days),
            ]);
            if ($entry->wasRecentlyCreated) {
                AuditTrail::record(AuditAction::WaitlistSubmitted, null, $entry->id, $list->localUnit);
            }
        }, 3);
    }

    public function remove(User $actor, AccessContext $context, LocalUnit $unit, int $entryId): void
    {
        DB::transaction(function () use ($actor, $context, $unit, $entryId): void {
            abort_unless($this->access->permissions($actor, $context, $unit)['read'], 403);
            $entry = $this->lockedEntry($unit, $entryId);
            $entry->delete();
            AuditTrail::record(AuditAction::WaitlistEntryRemoved, $actor->id, $entry->id, $unit, $context);
        });
    }

    public function updateContact(User $actor, AccessContext $context, LocalUnit $unit, int $entryId, bool $contacted): void
    {
        DB::transaction(function () use ($actor, $context, $unit, $entryId, $contacted): void {
            abort_unless($this->access->permissions($actor, $context, $unit)['read'], 403);
            $entry = $this->lockedEntry($unit, $entryId);
            abort_if($entry->enrollment()->exists(), 409);
            if (($entry->contacted_at !== null) !== $contacted) {
                $entry->update(['contacted_at' => $contacted ? now() : null]);
                AuditTrail::record(AuditAction::WaitlistEntryContactUpdated, $actor->id, $entry->id, $unit, $context);
            }
        }, 3);
    }

    public function withdrawConsent(User $actor, AccessContext $context, LocalUnit $unit, int $entryId, string $purpose): void
    {
        $key = match ($purpose) {
            'saude' => 'health',
            'denominacao' => 'denomination',
        };

        DB::transaction(function () use ($actor, $context, $unit, $entryId, $key): void {
            abort_unless($this->access->permissions($actor, $context, $unit)['read'], 403);
            $entry = $this->lockedEntry($unit, $entryId);
            $details = $entry->details;
            if (isset($details[$key])) {
                unset($details[$key]);
                $entry->update(['details' => $details]);
                AuditTrail::record(AuditAction::WaitlistConsentWithdrawn, $actor->id, $entry->id, $unit, $context);
            }
        }, 3);
    }

    private function lockedEntry(LocalUnit $unit, int $entryId): UnitWaitlistEntry
    {
        $list = UnitWaitlist::where('local_unit_id', $unit->id)->firstOrFail();

        return $list->entries()->unexpired()->lockForUpdate()->findOrFail($entryId);
    }
}
