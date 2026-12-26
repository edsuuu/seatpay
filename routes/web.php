<?php

declare(strict_types=1);

use App\Http\Controllers\LogoutController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (Request $request): RedirectResponse => redirect()->to($request->user()?->homeUrl() ?? route('login')))->name('home');
Route::view('/entrar', 'pages.auth.login')->middleware('guest')->name('login');
Route::post('/sair', LogoutController::class)->middleware('auth')->name('logout');

if (app()->environment('local', 'testing')) {
    Route::view('/design-system', 'pages.design-system')->name('design-system');
}
