<?php

declare(strict_types=1);

/*
 * Sobe um PostgreSQL descartável em 127.0.0.1:4361, roda nele a suíte inteira e a corrida, e encerra.
 * Argumentos a mais vão para o Pest da corrida (ex.: --filter=closing).
 */

const PORT = 4361;

$root = dirname(__DIR__, 2);
$binaries = __DIR__.'/node_modules/@embedded-postgres/darwin-arm64/native/bin';
if (! is_file("{$binaries}/postgres")) {
    fwrite(STDERR, "Faltam os binários. Rode: npm ci --prefix tools/pg\n");

    exit(1);
}
if (isPortOpen()) {
    fwrite(STDERR, 'A porta '.PORT." está ocupada.\n");

    exit(1);
}

function isPortOpen(): bool
{
    $socket = @fsockopen('127.0.0.1', PORT, $code, $message, 0.3);
    if ($socket === false) {
        return false;
    }
    fclose($socket);

    return true;
}

/**
 * @param  array<int, string>  $command
 * @param  array<string, string>  $environment
 */
function run(array $command, string $directory, array $environment, ?string $output = null): int
{
    $streams = is_null($output) ? [STDIN, STDOUT, STDERR] : [STDIN, ['file', $output, 'a'], ['redirect', 1]];
    $process = proc_open($command, $streams, $pipes, $directory, $environment);

    return $process === false ? 1 : proc_close($process);
}

function removeFolder(string $folder): void
{
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) {
        $entry->isDir() && ! $entry->isLink() ? rmdir((string) $entry) : unlink((string) $entry);
    }
    rmdir($folder);
}

// Ctrl+C e a fila do computador viram exceção, para o finally sempre rodar.
pcntl_async_signals(true);
foreach ([SIGINT, SIGTERM, SIGHUP] as $signal) {
    pcntl_signal($signal, fn (int $number) => throw new RuntimeException("signal {$number}"));
}

$folder = '/private/tmp/seatpay-'.bin2hex(random_bytes(3));
mkdir($folder, 0700);
$data = "{$folder}/data";
$log = "{$folder}/postgres.log";
$processId = 0;
$exitCode = 1;

try {
    $environment = [...getenv(), 'LC_ALL' => 'C'];
    if (run(["{$binaries}/initdb", '-D', $data, '-U', 'seatpay', '-A', 'trust', '--encoding=UTF8', '--locale=C', '--no-sync'], $root, $environment, $log) !== 0) {
        throw new RuntimeException('initdb failed');
    }

    $options = '-p '.PORT.' -c listen_addresses=127.0.0.1 -c unix_socket_directories= -c fsync=off';
    if (run(["{$binaries}/pg_ctl", 'start', '-w', '-t', '30', '-D', $data, '-l', $log, '-o', $options], $root, $environment, $log) !== 0) {
        throw new RuntimeException('pg_ctl start failed');
    }
    $processId = (int) file("{$data}/postmaster.pid")[0];
    echo 'PostgreSQL de pé na porta '.PORT.", processo {$processId}\n";

    $database = [
        ...getenv(),
        'DB_CONNECTION' => 'pgsql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) PORT,
        'DB_DATABASE' => 'postgres', 'DB_USERNAME' => 'seatpay', 'DB_PASSWORD' => '',
    ];
    $pest = [PHP_BINARY, 'vendor/bin/pest'];
    $exitCode = run([...$pest, '--configuration=phpunit.xml'], $root, $database);
    if ($exitCode === 0) {
        $exitCode = run([...$pest, '--configuration=phpunit.race.xml', ...array_slice($argv, 1)], $root, $database);
    }
} catch (RuntimeException $exception) {
    $exitCode = 1;
    fwrite(STDERR, $exception->getMessage()."\n".(is_file($log) ? file_get_contents($log) : ''));
} finally {
    if ($processId > 0) {
        run(["{$binaries}/pg_ctl", 'stop', '-m', 'fast', '-w', '-t', '30', '-D', $data], $root, getenv(), $log);
        if (posix_kill($processId, 0)) {
            posix_kill($processId, SIGKILL);
            usleep(500_000);
        }
    }
    removeFolder($folder);
}

if (isPortOpen()) {
    fwrite(STDERR, 'A porta '.PORT." continua ocupada.\n");
    $exitCode = 1;
}

exit($exitCode);
