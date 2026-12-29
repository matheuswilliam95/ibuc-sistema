<?php

use App\Announcements\Outbox;
use App\Calendar\HolidayCatalog;
use App\Http\Middleware\EnsureStructureDemo;
use App\Models\DirectEnrollmentIntake;
use App\Models\UnitWaitlistEntry;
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

Schedule::command('model:prune', ['--model' => [UnitWaitlistEntry::class, DirectEnrollmentIntake::class]])->hourly()
    ->environments(['local', 'homologation'])->withoutOverlapping(10);
