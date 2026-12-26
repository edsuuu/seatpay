<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::prefix('caixa')->name('cashier.')->middleware(['auth', 'role:cashier'])->group(function (): void {
    Route::view('/', 'pages.cashier.sessions')->name('sessions');
    Route::view('/comandas/{tableSession}', 'pages.cashier.session')->whereNumber('tableSession')->name('sessions.show');
    Route::view('/fechamento', 'pages.cashier.closing')->name('closing');
    Route::view('/fechamentos/{dayClosing}/csv', 'pages.cashier.export')->whereNumber('dayClosing')->name('closing.export');
});
