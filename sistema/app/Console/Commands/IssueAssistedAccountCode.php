<?php

namespace App\Console\Commands;

use App\Accounts\AccountInput;
use App\Accounts\AccountLinks;
use App\Accounts\LinkPurpose;
use App\Http\Middleware\EnsureStructureDemo;
use Illuminate\Console\Command;

final class IssueAssistedAccountCode extends Command
{
    protected $signature = 'ibuc:entregar-codigo {purpose} {link?}';

    protected $description = 'Emitir um código individual para entrega assistida ao destinatário';

    public function handle(AccountLinks $links, EnsureStructureDemo $environment): int
    {
        $environment->assertDedicatedDatabase();
        if (! $this->input->isInteractive() || ! stream_isatty(STDOUT)) {
            $this->error('Abra um terminal privado e interativo de custódia.');

            return self::FAILURE;
        }
        $purpose = LinkPurpose::tryFrom($this->argument('purpose'));
        $id = $this->argument('link');
        if (! in_array($purpose, [LinkPurpose::LeadershipInvitation, LinkPurpose::StaffInvitation, LinkPurpose::Verification], true)
            || ($id !== null && (! ctype_digit($id) || (int) $id < 1)) || ($purpose !== LinkPurpose::Verification && $id === null)) {
            $this->error('Informe leadership ou staff com o identificador do convite, ou verify para confirmação do e-mail.');

            return self::FAILURE;
        }
        $email = AccountInput::email($this->secret('E-mail do destinatário conferido pela custódia'));
        $code = $links->issueAssistedCode($purpose, $email, $id === null ? null : (int) $id);
        $this->line(route($purpose->route()));
        $this->line($code);

        return self::SUCCESS;
    }
}
