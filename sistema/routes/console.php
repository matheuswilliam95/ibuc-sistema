<?php

use App\Announcements\Outbox;
use App\Http\Middleware\EnsureStructureDemo;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('announcements:deliver', function (Outbox $outbox) {
    app(EnsureStructureDemo::class)->assertDedicatedDatabase();
    $this->info('Avisos processados: '.$outbox->drain());
})->purpose('Processar as entregas internas pendentes dos avisos fictícios');
