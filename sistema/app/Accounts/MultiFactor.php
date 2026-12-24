<?php

namespace App\Accounts;

use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\User;
use App\Support\EvaluationEnvironment;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

final class MultiFactor
{
    public function __construct(private readonly Google2FA $totp) {}

    public function newSecret(): string
    {
        return $this->totp->generateSecretKey();
    }

    public function qr(User $user, #[\SensitiveParameter] string $secret): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(196), new SvgImageBackEnd));
        $issuer = EvaluationEnvironment::examplesEnabled() ? 'IBUC Demonstração' : 'IBUC';
        $uri = $this->totp->getQRCodeUrl($issuer, $user->email, $secret);

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($uri));
    }

    public function enable(User $actor, #[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code): array
    {
        return DB::transaction(function () use ($actor, $secret, $code) {
            $user = $this->lockAccount($actor);
            abort_if($user->mfa_confirmed_at, 403);
            // The library returns a boolean when the previous step is null.
            $step = $this->totp->verifyKeyNewer($secret, $code, 0, 1, $this->currentStep());
            if (! is_int($step)) {
                throw $this->invalidCode('mfa_code');
            }
            $codes = [];
            for ($index = 0; $index < 8; $index++) {
                $codes[] = strtoupper(bin2hex(random_bytes(10)));
            }
            $user->forceFill([
                'mfa_secret' => $secret,
                'mfa_last_step' => $step,
                'mfa_confirmed_at' => now(),
                'mfa_recovery_hashes' => array_map(fn (string $value) => hash('sha256', $value), $codes),
                'auth_version' => $user->auth_version + 1,
            ])->save();

            AuditTrail::record(AuditAction::MfaEnabled, $user->id, $user->id);

            return [$user, $codes];
        }, 3);
    }

    public function challenge(User $actor, #[\SensitiveParameter] string $code, bool $recovery): User
    {
        return DB::transaction(function () use ($actor, $code, $recovery) {
            $user = $this->lockAccount($actor);
            abort_unless($user->mfa_confirmed_at && $user->mfa_secret, 403);
            if ($recovery) {
                $hashes = $user->mfa_recovery_hashes ?? [];
                $match = array_search(hash('sha256', strtoupper($code)), $hashes, true);
                if ($match === false) {
                    throw $this->invalidCode('recovery_code');
                }
                unset($hashes[$match]);
                $user->forceFill(['mfa_recovery_hashes' => array_values($hashes)])->save();
            } else {
                $step = $this->totp->verifyKeyNewer($user->mfa_secret, $code, $user->mfa_last_step ?? 0, 1, $this->currentStep());
                if (! is_int($step)) {
                    throw $this->invalidCode('mfa_code');
                }
                $user->forceFill(['mfa_last_step' => $step])->save();
            }

            $action = $recovery ? AuditAction::MfaRecoveryUsed : AuditAction::MfaVerified;
            AuditTrail::record($action, $user->id, $user->id);

            return $user;
        }, 3);
    }

    private function lockAccount(User $actor): User
    {
        $user = User::whereKey($actor->id)->where('auth_version', $actor->auth_version)
            ->where('is_active', true)->whereNull('demo_code')
            ->lockForUpdate()->first();
        abort_unless($user && ($user->hasAccessEmail() || ($user->isPilotProvisioned() && $user->mfa_confirmed_at))
            && app(AccessControl::class)->requiresGlobalMfa($user), 403);

        return $user;
    }

    private function currentStep(): int
    {
        return intdiv(now()->timestamp, $this->totp->getKeyRegeneration());
    }

    private function invalidCode(string $field): ValidationException
    {
        return ValidationException::withMessages([$field => 'Código inválido ou já utilizado. Confira o código e tente novamente.']);
    }
}
