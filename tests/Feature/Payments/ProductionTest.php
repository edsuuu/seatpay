<?php

declare(strict_types=1);

/*
 * Processos de verdade: a recusa acontece quando a aplicação sobe, antes de qualquer tela.
 *
 * @return array{int, string}
 */
function bootInProduction(string $script, array $arguments, array $environment = []): array
{
    $process = proc_open([PHP_BINARY, $script, ...$arguments], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, base_path(), [
        ...getenv(), 'APP_ENV' => 'production', 'APP_DEBUG' => 'true', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
        'LOG_LEVEL' => 'emergency', 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', ...$environment,
    ]);
    $output = (string) stream_get_contents($pipes[1]);

    return [proc_close($process), $output];
}

test('in production the simulated provider is refused, with the reason, unless it is a demo', function (): void {
    $web = ['APP_RUNNING_IN_CONSOLE' => 'false', 'REQUEST_URI' => '/up', 'REQUEST_METHOD' => 'GET'];
    $refusal = 'simulated provider in production';

    expect(bootInProduction('public/index.php', [], $web)[1])->toContain($refusal)
        ->and(bootInProduction('public/index.php', [], [...$web, 'SEATPAY_DEMO' => 'true'])[1])->not->toContain($refusal)->toContain('Application up');
});

test('the terminal refuses to touch money too, but still installs', function (): void {
    expect(bootInProduction('artisan', ['seatpay:reconcile'])[1])->toContain('simulated provider in production')
        ->and(bootInProduction('artisan', ['package:discover'])[0])->toBe(0);
});
