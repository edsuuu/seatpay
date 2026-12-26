<?php

declare(strict_types=1);

/*
 * Monta uma cena no banco do teste de navegador e escreve em JSON onde ela está. O ambiente vem de quem chama.
 */

use Illuminate\Contracts\Console\Kernel;
use Tests\Support\Scenes;

require __DIR__.'/../../../vendor/autoload.php';

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$scene = (string) ($argv[1] ?? '');

echo json_encode((new Scenes)->{$scene}(), JSON_THROW_ON_ERROR);
