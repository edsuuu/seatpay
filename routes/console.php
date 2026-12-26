<?php

declare(strict_types=1);

use App\Console\Commands\Reconcile;
use Illuminate\Support\Facades\Schedule;

Schedule::command(Reconcile::class)->everyMinute()->withoutOverlapping();
