<?php

declare(strict_types=1);

/*
 * Confere o que os testes podem ter deixado para trás: porta ocupada, processo de pé e banco temporário.
 * Só lista; quem limpa é a pessoa, porque um achado é defeito de quem abriu.
 */

$root = dirname(__DIR__);
$found = [];

foreach (range(4360, 4369) as $port) {
    $socket = @fsockopen('127.0.0.1', $port, $code, $message, 0.2);
    if ($socket !== false) {
        fclose($socket);
        $found[] = "porta {$port} ocupada";
    }
}

exec('ps -axo pid=,command=', $processes);
foreach ($processes as $process) {
    if (preg_match('#^\s*\d+\s+\S*(php|node)\S*\s.*tests/(Race/worker\.php|e2e/support/server\.ts)|/postgres\s.*/private/tmp/seatpay-#', $process) === 1) {
        $found[] = 'processo de pé: '.mb_trim(str_replace($root, '.', $process));
    }
}

$temporary = [
    ...(glob($root.'/storage/framework/testing/*.sqlite*') ?: []),
    ...(glob('/private/tmp/seatpay-*') ?: []),
];
foreach ($temporary as $path) {
    $found[] = 'temporário: '.str_replace($root.'/', '', $path);
}

if (count($found) === 0) {
    echo "Nada sobrou.\n";

    exit(0);
}

echo implode("\n", $found)."\n";

exit(1);
