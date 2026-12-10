<?php

use App\Http\Controllers\PwaController;
use Illuminate\Support\Facades\Route;

Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/sem-conexao', [PwaController::class, 'offline'])->name('pwa.offline');
Route::get('/service-worker.js', [PwaController::class, 'worker'])->name('pwa.worker');
Route::get('/.well-known/assetlinks.json', [PwaController::class, 'assetLinks'])->name('pwa.asset-links');
