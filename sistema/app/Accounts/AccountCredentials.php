<?php

namespace App\Accounts;

use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AccountLink;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AccountCredentials
{
    public function __construct(private readonly AccountLinks $links) {}

    public function changePassword(User $actor, #[\SensitiveParameter] string $current, #[\SensitiveParameter] string $password): void
    {
        DB::transaction(function () use ($actor, $current, $password): void {
            $account = $this->authenticatedAccount($actor, $current);
            $account->forceFill([
                'password' => $password, 'auth_version' => $account->auth_version + 1, 'remember_token' => null,
            ])->save();
            AccountLink::available()->where('user_id', $account->id)->where('purpose', LinkPurpose::PasswordReset)
                ->update(['revoked_at' => now()]);
            AuditTrail::record(AuditAction::AccountPasswordChanged, $account->id, $account->id);
        }, 3);
    }

    public function requestEmailChange(User $actor, #[\SensitiveParameter] string $current, string $email): void
    {
        DB::transaction(function () use ($actor, $current, $email): void {
            $account = $this->authenticatedAccount($actor, $current);
            if (app()->environment('homologation') && str_ends_with($email, '@example.invalid')) {
                throw ValidationException::withMessages(['new_email' => 'Informe um e-mail em que possa receber a confirmação.']);
            }
            if (($account->hasVerifiedEmail() && $account->email === $email) ||
                User::where('email', $email)->whereKeyNot($account->id)->exists()) {
                throw ValidationException::withMessages(['new_email' => 'Informe um endereço diferente e disponível para confirmação.']);
            }
            $account->forceFill(['pending_email' => $email])->save();
            $this->links->prepareEmailChange($account);
            AuditTrail::record(AuditAction::AccountEmailChangeRequested, $account->id, $account->id);
        }, 3);
    }

    private function authenticatedAccount(User $actor, #[\SensitiveParameter] string $password): User
    {
        $account = User::whereKey($actor->id)->where('auth_version', $actor->auth_version)
            ->where('is_active', true)->whereNull('demo_code')->whereNotNull('pilot_provisioned_by')->lockForUpdate()->first();
        abort_unless($account, 403);
        if (strlen($password) > 72 || ! Hash::check($password, $account->password)) {
            throw ValidationException::withMessages(['current_password' => 'Confira a senha atual.']);
        }

        return $account;
    }
}
