<?php

use App\Http\Controllers\MaterialCatalogController;
use App\Http\Controllers\MaterialDeliveryController;
use App\Http\Controllers\MaterialOrdersController;
use App\Http\Middleware\EnsureCommunityAccount;
use App\Http\Middleware\EnsureStructureDemo;
use App\Http\Middleware\RequireAccessContext;
use App\Materials\OrderAction;
use Illuminate\Support\Facades\Route;

Route::prefix('materiais')->name('orders.')->middleware([EnsureStructureDemo::class, EnsureCommunityAccount::class, RequireAccessContext::class])->group(function () {
    Route::get('/', [MaterialOrdersController::class, 'index'])->name('index');
    Route::get('/catalogo', [MaterialCatalogController::class, 'index'])->name('catalog.index');
    Route::get('/catalogo/{material}/solicitar', [MaterialOrdersController::class, 'create'])->whereNumber('material')->name('create');
    Route::post('/catalogo/{material}/solicitar', [MaterialOrdersController::class, 'store'])->whereNumber('material')->name('store');
    Route::get('/pedidos/{order}', [MaterialOrdersController::class, 'show'])->whereUuid('order')->name('show');
    Route::get('/pedidos/{order}/cancelar', [MaterialOrdersController::class, 'action'])->whereUuid('order')->name('action');
    Route::post('/pedidos/{order}/cancelar', [MaterialOrdersController::class, 'transition'])->whereUuid('order')->name('transition');

    Route::prefix('atendimento')->name('fulfillment.')->group(function () {
        Route::get('/', [MaterialOrdersController::class, 'index'])->name('index');
        Route::get('/catalogo', [MaterialCatalogController::class, 'index'])->name('catalog.index');
        Route::get('/catalogo/novo', [MaterialCatalogController::class, 'create'])->name('catalog.create');
        Route::post('/catalogo/novo', [MaterialCatalogController::class, 'store'])->name('catalog.store');
        Route::get('/catalogo/{material}/estoque', [MaterialCatalogController::class, 'edit'])->whereNumber('material')->name('catalog.edit');
        Route::post('/catalogo/{material}/estoque', [MaterialCatalogController::class, 'update'])->whereNumber('material')->name('catalog.update');
        Route::get('/pedidos/{order}', [MaterialOrdersController::class, 'show'])->whereUuid('order')->name('show');
        Route::get('/pedidos/{order}/entregar', [MaterialDeliveryController::class, 'create'])->whereUuid('order')->name('delivery.create');
        Route::post('/pedidos/{order}/entregar/conferir', [MaterialDeliveryController::class, 'preview'])->whereUuid('order')->name('delivery.preview');
        Route::post('/pedidos/{order}/entregar', [MaterialDeliveryController::class, 'store'])->whereUuid('order')->name('delivery.store');
        Route::get('/pedidos/{order}/{operation}', [MaterialOrdersController::class, 'action'])
            ->whereUuid('order')->whereIn('operation', array_column(OrderAction::cases(), 'value'))->name('action');
        Route::post('/pedidos/{order}/{operation}', [MaterialOrdersController::class, 'transition'])
            ->whereUuid('order')->whereIn('operation', array_column(OrderAction::cases(), 'value'))->name('transition');
    });
});
