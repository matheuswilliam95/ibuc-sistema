<?php

namespace App\Console\Commands;

use App\Access\LeadershipAppointments;
use App\Accounts\AccountInput;
use App\Http\Middleware\EnsureStructureDemo;
use Illuminate\Console\Command;

final class AuthorizeInitialApprover extends Command
{
    protected $signature = 'ibuc:autorizar-segunda-conta {assignment}';

    protected $description = 'Registrar a autorização institucional da segunda conta aprovadora';

    public function handle(LeadershipAppointments $appointments, EnsureStructureDemo $environment): int
    {
        $environment->assertDedicatedDatabase();
        if (! $this->input->isInteractive() || ! stream_isatty(STDOUT)) {
            $this->error('Abra um terminal privado e interativo de custódia.');

            return self::FAILURE;
        }
        $id = $this->argument('assignment');
        if (! ctype_digit($id) || (int) $id < 1) {
            $this->error('Informe o identificador exibido em Conferir nomeação.');

            return self::FAILURE;
        }
        $email = AccountInput::email($this->secret('E-mail do destinatário autorizado'));
        $reference = trim((string) $this->ask('Referência da decisão institucional independente'));
        $appointments->authorizeInitialApprover((int) $id, $email, $reference);
        $this->info('Autorização registrada. A conta aprovadora pode usar Administração global durante a vigência.');

        return self::SUCCESS;
    }
}
