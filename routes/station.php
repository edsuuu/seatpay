<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::prefix('cozinha')->name('station.')->middleware(['auth', 'role:station'])->group(function (): void {
    Route::view('/', 'pages.station.board')->name('board');
    Route::view('/esgotados', 'pages.station.sold-out')->name('sold-out');
});
