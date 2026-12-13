<?php

use App\Access\LeadershipAppointments;
use App\Accounts\AccountInput;
use App\Accounts\AccountLinks;
use App\Accounts\LinkPurpose;
use App\Announcements\Outbox;
use App\Calendar\HolidayCatalog;
use App\Http\Middleware\EnsureStructureDemo;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('announcements:deliver', function (Outbox $outbox) {
    app(EnsureStructureDemo::class)->assertDedicatedDatabase();
    $this->info('Avisos processados: '.$outbox->drain());
})->purpose('Processar as entregas internas pendentes dos avisos fictícios');

Artisan::command('agenda:atualizar-feriados', function (HolidayCatalog $catalog): int {
    app(EnsureStructureDemo::class)->assertDedicatedDatabase();
    try {
        $this->info('Localidades atualizadas no catálogo de feriados: '.$catalog->sync());
    } catch (Throwable $exception) {
        $this->error('A atualização dos feriados falhou. O último catálogo válido foi preservado.');
        report($exception);

        return 1;
    }

    return 0;
})->purpose('Atualizar o catálogo público de feriados nacionais, estaduais e municipais');

Schedule::command('agenda:atualizar-feriados')->weeklyOn(1, '04:15')
    ->timezone('America/Sao_Paulo')->withoutOverlapping(10);

Artisan::command('ibuc:entregar-codigo {purpose} {link?}', function (AccountLinks $links) {
    app(EnsureStructureDemo::class)->assertDedicatedDatabase();
    if (! $this->input->isInteractive() || ! stream_isatty(STDOUT)) {
        $this->error('Abra um terminal privado e interativo de custódia.');

        return 1;
    }
    $purpose = LinkPurpose::tryFrom($this->argument('purpose'));
    $id = $this->argument('link');
    if (! in_array($purpose, [LinkPurpose::LeadershipInvitation, LinkPurpose::StaffInvitation, LinkPurpose::Verification], true)
        || ($id !== null && (! ctype_digit($id) || (int) $id < 1)) || ($purpose !== LinkPurpose::Verification && $id === null)) {
        $this->error('Informe leadership ou staff com o identificador do convite, ou verify para confirmação do e-mail.');

        return 1;
    }
    $email = AccountInput::email($this->secret('E-mail do destinatário conferido pela custódia'));
    $code = $links->issueAssistedCode($purpose, $email, $id === null ? null : (int) $id);
    $this->line(route($purpose->route()));
    $this->line($code);

    return 0;
})->purpose('Emitir um código individual para entrega assistida ao destinatário');

Artisan::command('ibuc:autorizar-segunda-conta {assignment}', function (LeadershipAppointments $appointments) {
    app(EnsureStructureDemo::class)->assertDedicatedDatabase();
    if (! $this->input->isInteractive() || ! stream_isatty(STDOUT)) {
        $this->error('Abra um terminal privado e interativo de custódia.');

        return 1;
    }
    $id = $this->argument('assignment');
    if (! ctype_digit($id) || (int) $id < 1) {
        $this->error('Informe o identificador exibido em Conferir nomeação.');

        return 1;
    }
    $email = AccountInput::email($this->secret('E-mail do destinatário autorizado'));
    $reference = trim((string) $this->ask('Referência da decisão institucional independente'));
    $appointments->authorizeInitialApprover((int) $id, $email, $reference);
    $this->info('Autorização registrada. A conta aprovadora pode usar Administração global durante a vigência.');

    return 0;
})->purpose('Registrar a autorização institucional da segunda conta aprovadora');
