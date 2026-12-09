<?php

use App\Announcements\Outbox;
use App\Http\Middleware\EnsureStructureDemo;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('announcements:deliver', function (Outbox $outbox) {
    app(EnsureStructureDemo::class)->assertAllowed(Request::create('/', server: ['REMOTE_ADDR' => '127.0.0.1']));
    $this->info('Avisos processados: '.$outbox->drain());
})->purpose('Processar as entregas internas pendentes dos avisos fictícios');
