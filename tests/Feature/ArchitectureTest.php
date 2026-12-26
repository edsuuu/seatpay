<?php

declare(strict_types=1);

function phpFiles(string $folder): array
{
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path($folder), FilesystemIterator::SKIP_DOTS)) as $file) {
        $files[] = (string) $file;
    }
    expect($files)->not->toBeEmpty();

    return $files;
}

arch('every application file declares strict types')->expect('App')->toUseStrictTypes();

arch('classes are final')->expect('App')->classes()->toBeFinal();

arch('domain knows nothing about the framework')->expect('App\Domain')->not->toUse(['Illuminate', 'Livewire', 'App\Models', 'App\Services', 'App\Gateways']);

arch('no debugging left behind')->expect(['dd', 'dump', 'ray', 'var_dump'])->not->toBeUsed();

arch('only the simulator screen, the demo and the provider binding know the fake gateway')
    ->expect('App\Gateways\Payments\FakeGateway')
    ->toOnlyBeUsedIn(['App\Livewire\Simulator', 'App\Console\Commands\Demo', 'App\Providers']);

arch('only the fake gateway reads fake charges')->expect('App\Models\FakeCharge')->toOnlyBeUsedIn('App\Gateways\Payments');

test('guest screens and services never touch the Laravel session', function (string $folder): void {
    foreach (phpFiles($folder) as $file) {
        expect(preg_match('/\bsession\(|\bSession::|Facades\\\\Session|->session\(\)|#\[Session/', (string) file_get_contents($file)))
            ->toBe(0, basename($file).' touches the session');
    }
})->with(['Livewire/Guest', 'Livewire/Concerns', 'Services']);

test('no float on the way of money', function (string $folder): void {
    foreach (phpFiles($folder) as $file) {
        foreach (PhpToken::tokenize((string) file_get_contents($file)) as $token) {
            $isFloat = $token->is([T_DNUMBER, T_DOUBLE_CAST, '/']) || ($token->is(T_STRING) && in_array($token->text, ['float', 'floatval', 'round', 'fdiv'], true));
            expect($isFloat)->toBeFalse(basename($file)." line {$token->line}: {$token->text}");
        }
    }
})->with(['Domain', 'Services', 'Gateways']);
