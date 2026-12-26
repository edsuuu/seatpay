<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::prefix('m/{qrToken}')->name('table.')->where(['qrToken' => '[A-Za-z0-9]{32}'])->group(function (): void {
    Route::view('/', 'pages.table.show')->name('show');
    Route::view('/recibo', 'pages.table.receipt')->middleware('guest.table')->name('receipt');
});
