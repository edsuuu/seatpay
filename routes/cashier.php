<?php

declare(strict_types=1);

use App\Http\Controllers\ClosingExportController;
use Illuminate\Support\Facades\Route;

Route::prefix('caixa')->name('cashier.')->middleware(['auth', 'role:cashier'])->group(function (): void {
    Route::view('/', 'pages.cashier.sessions')->name('sessions');
    Route::view('/comandas/{tableSession}', 'pages.cashier.session')->whereNumber('tableSession')->name('sessions.show');
    Route::view('/fechamento', 'pages.cashier.closing')->name('closing');
    Route::get('/fechamentos/{dayClosing}/csv', ClosingExportController::class)->whereNumber('dayClosing')->name('closing.export');
});
