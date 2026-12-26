<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::prefix('gerencia')->name('manage.')->middleware(['auth', 'role:manager'])->group(function (): void {
    Route::view('/', 'pages.manage.menu')->name('menu');
    Route::view('/casa', 'pages.manage.house')->name('house');
    Route::view('/casa/qr', 'pages.manage.qr-sheet')->name('qr-sheet');
    Route::view('/relatorios', 'pages.manage.reports')->name('reports');
});
