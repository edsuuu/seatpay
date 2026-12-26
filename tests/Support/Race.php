<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Larga vários processos PHP no mesmo instante contra o mesmo banco: SQLite em arquivo ou o banco
 * que as variáveis DB_* apontarem.
 */
final class Race
{
    private static ?string $databasePath = null;

    public static function prepare(): void
    {
        if (config('database.default') === 'sqlite') {
            self::$databasePath = storage_path('framework/testing/race.sqlite');
            touch(self::$databasePath);
            config(['database.connections.sqlite.database' => self::$databasePath]);
            DB::purge();
        }

        Artisan::call('migrate:fresh', ['--force' => true]);
        House::build();
    }

    public static function cleanUp(): void
    {
        DB::disconnect();
        if (is_null(self::$databasePath)) {
            return;
        }

        foreach (['', '-wal', '-shm'] as $suffix) {
            if (file_exists(self::$databasePath.$suffix)) {
                unlink(self::$databasePath.$suffix);
            }
        }
        self::$databasePath = null;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, int> quantos processos deram cada resultado
     */
    public static function run(int $processes, string $scenario, array $arguments = []): array
    {
        $environment = [...getenv(), 'APP_ENV' => 'testing', 'DB_BUSY_TIMEOUT' => '60000'];
        if (! is_null(self::$databasePath)) {
            $environment['DB_DATABASE'] = self::$databasePath;
        }

        $workers = [];
        try {
            foreach (range(1, $processes) as $number) {
                $command = [PHP_BINARY, base_path('tests/Race/worker.php'), $scenario, json_encode($arguments, JSON_THROW_ON_ERROR), (string) $number];
                $pipes = [];
                $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['redirect', 1]], $pipes, base_path(), $environment);
                if ($process === false) {
                    throw new RuntimeException('race process did not start');
                }
                $workers[] = [$process, $pipes];
            }

            foreach ($workers as [, $pipes]) {
                $line = fgets($pipes[1]);
                if ($line !== "ready\n") {
                    throw new RuntimeException('race process did not boot: '.$line.stream_get_contents($pipes[1]));
                }
            }
            foreach ($workers as [, $pipes]) {
                fwrite($pipes[0], "\n");
            }

            $results = [];
            foreach ($workers as [, $pipes]) {
                $results[] = mb_trim((string) stream_get_contents($pipes[1]));
            }

            if (DB::getDriverName() === 'mysql' && $scenario === 'evening') {
                fwrite(STDERR, DB::selectOne('SHOW ENGINE INNODB STATUS')->Status);
                fwrite(STDERR, json_encode([DB::select('SELECT @@transaction_isolation AS level'), DB::select("EXPLAIN UPDATE table_sessions SET day_closing_id = 1 WHERE status = 'closed' AND day_closing_id IS NULL")], JSON_THROW_ON_ERROR));
            }

            return array_count_values($results);
        } finally {
            foreach ($workers as [$process, $pipes]) {
                fclose($pipes[0]);
                fclose($pipes[1]);
                proc_terminate($process);
                proc_close($process);
            }
        }
    }
}
