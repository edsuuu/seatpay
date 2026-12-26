<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\RaceScenario;

/*
 * Um processo da corrida: sobe a aplicação, avisa que está pronto, espera a largada pela entrada
 * padrão e escreve o resultado. Uso: php worker.php <cenário> <argumentos em JSON> <número>
 */

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$scenario = new RaceScenario(json_decode($argv[2], true, 8, JSON_THROW_ON_ERROR), (int) $argv[3]);
DB::connection()->getPdo();

echo "ready\n";
fgets(STDIN);

echo $scenario->run($argv[1]);
