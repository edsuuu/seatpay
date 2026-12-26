<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::prefix('salao')->name('floor.')->middleware(['auth', 'role:waiter'])->group(function (): void {
    Route::view('/', 'pages.floor.tables')->name('tables');
    Route::view('/mesas/{diningTable}', 'pages.floor.table')->whereNumber('diningTable')->name('tables.show');
    Route::view('/mesas/{diningTable}/pedido', 'pages.floor.order')->whereNumber('diningTable')->name('tables.order');
});
