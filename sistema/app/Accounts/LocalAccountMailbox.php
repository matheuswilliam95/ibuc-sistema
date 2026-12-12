<?php

namespace App\Accounts;

use App\Models\AccountLink;
use App\Support\EvaluationEnvironment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class LocalAccountMailbox
{
    public function deliver(AccountLink $link, #[\SensitiveParameter] string $token): void
    {
        abort_unless(config('accounts.demo_enabled') && EvaluationEnvironment::enabled()
            && str_ends_with($link->recipient, '@example.invalid'), 404);
        DB::table('account_demo_mail')->insert(['link_id' => $link->id, 'ciphertext' => Crypt::encryptString($token)]);
    }

    public function messages(string $recipient): Collection
    {
        return AccountLink::available()->where('recipient', $recipient)
            ->whereIn('id', DB::table('account_demo_mail')->select('link_id'))
            ->with(['localUnit:id,code', 'staffInvitation.classroom:id,name', 'staffInvitation.responsibilityMember.responsibility.level:id,name'])
            ->latest('id')->get();
    }

    public function token(AccountLink $link): string
    {
        $encrypted = DB::table('account_demo_mail')->where('link_id', $link->id)->value('ciphertext');
        abort_unless(is_string($encrypted), 404);

        return Crypt::decryptString($encrypted);
    }

    public function discardUnavailable(): void
    {
        DB::table('account_demo_mail')->whereIn('link_id', AccountLink::whereNotNull('consumed_at')
            ->orWhereNotNull('revoked_at')->orWhere('expires_at', '<=', now())->select('id'))->delete();
    }
}
