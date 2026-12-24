<?php

use App\Http\Controllers\TreasuryController;
use App\Http\Controllers\TreasuryDirectoryController;
use App\Http\Controllers\TreasuryDocumentController;
use Illuminate\Support\Facades\Route;

Route::prefix('tesouraria')->name('treasury.')->group(function (): void {
    Route::get('/', [TreasuryController::class, 'overview'])->name('overview');
    Route::get('/prestacao-de-contas', [TreasuryController::class, 'report'])->name('report');
    Route::get('/prestacao-de-contas/csv', [TreasuryController::class, 'export'])->name('export');

    Route::prefix('despesas')->name('expenses.')->controller(TreasuryController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/nova', 'create')->name('create');
        Route::post('/', 'save')->name('store');
        Route::get('/{expense}', 'show')->whereNumber('expense')->name('show');
        Route::get('/{expense}/editar', 'edit')->whereNumber('expense')->name('edit');
        Route::put('/{expense}', 'save')->whereNumber('expense')->name('update');
        Route::get('/{expense}/pagamento', 'paymentForm')->whereNumber('expense')->name('payment');
        Route::post('/{expense}/pagamento', 'pay')->whereNumber('expense')->name('pay');
        Route::post('/{expense}/pagamento/comprovantes', 'addProof')->whereNumber('expense')->name('proof');
        Route::get('/{expense}/ajuste/{decision}', 'adjustmentForm')->whereNumber('expense')
            ->whereIn('decision', ['cancel', 'invalidate', 'reverse'])->name('adjustment');
        Route::post('/{expense}/ajuste/{decision}', 'adjust')->whereNumber('expense')
            ->whereIn('decision', ['cancel', 'invalidate', 'reverse'])->name('adjust');
    });

    Route::controller(TreasuryDocumentController::class)->name('documents.')->group(function (): void {
        Route::get('/conferencia', 'queue')->name('queue');
        Route::get('/conferencia/{document}', 'show')->whereNumber('document')->name('show');
        Route::post('/conferencia/{document}', 'review')->whereNumber('document')->name('review');
        Route::get('/despesas/{expense}/notinhas/nova', 'create')->whereNumber('expense')->name('create');
        Route::post('/despesas/{expense}/notinhas', 'store')->whereNumber('expense')->name('store');
        Route::post('/notinhas/{document}/arquivos', 'append')->whereNumber('document')->name('append');
        Route::get('/despesas/{expense}/pendencia', 'exceptionForm')->whereNumber('expense')->name('exception-form');
        Route::post('/despesas/{expense}/pendencia', [TreasuryDocumentController::class, 'exception'])->whereNumber('expense')->name('exception');
        Route::get('/despesas/{expense}/arquivos/{file}', 'download')->whereNumber(['expense', 'file'])
            ->middleware('signed')->name('file');
    });

    Route::controller(TreasuryDirectoryController::class)->group(function (): void {
        Route::prefix('fornecedores')->name('suppliers.')->group(function (): void {
            Route::get('/', 'suppliers')->name('index');
            Route::get('/novo', 'supplierForm')->name('create');
            Route::post('/', 'saveSupplier')->name('store');
            Route::get('/{supplier}/editar', 'supplierForm')->whereNumber('supplier')->name('edit');
            Route::put('/{supplier}', 'saveSupplier')->whereNumber('supplier')->name('update');
            Route::patch('/{supplier}/situacao', 'supplierState')->whereNumber('supplier')->name('state');
        });
        Route::prefix('configuracoes')->name('settings.')->group(function (): void {
            Route::get('/', 'configurations')->name('index');
            Route::get('/{kind}/nova', 'optionForm')->whereIn('kind', ['category', 'account'])->name('create');
            Route::post('/{kind}', 'saveOption')->whereIn('kind', ['category', 'account'])->name('store');
            Route::get('/{kind}/{option}/editar', 'optionForm')->whereIn('kind', ['category', 'account'])
                ->whereNumber('option')->name('edit');
            Route::put('/{kind}/{option}', 'saveOption')->whereIn('kind', ['category', 'account'])
                ->whereNumber('option')->name('update');
        });
    });
});
