<?php

declare(strict_types=1);

use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/pagamentos/aviso', WebhookController::class)->middleware('throttle:600,1')->name('payments.webhook');
Route::view('/simulador/pix/{charge}', 'pages.simulator.pix')->middleware('web')->where('charge', '[A-Za-z0-9]{32}')->name('simulator.pix');
