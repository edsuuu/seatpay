<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * A página usa o papel de verdade: os dois CSS da comanda e as fontes saem daqui, sem versão própria.
 */
final class Site extends Command
{
    /** @var array<string, string> */
    public const array COPIES = [
        'resources/css/tokens.css' => 'site/css/tokens.css',
        'resources/css/tab.css' => 'site/css/tab.css',
        'public/fonts/alfa-slab-one-400.woff2' => 'site/fonts/alfa-slab-one-400.woff2',
        'public/fonts/courier-prime-400.woff2' => 'site/fonts/courier-prime-400.woff2',
        'public/fonts/courier-prime-700.woff2' => 'site/fonts/courier-prime-700.woff2',
        'public/fonts/OFL.txt' => 'site/fonts/OFL.txt',
        'public/favicon.svg' => 'site/favicon.svg',
    ];

    protected $signature = 'seatpay:site';

    protected $description = 'Copia o CSS da comanda e as fontes para a página estática';

    public function handle(): int
    {
        foreach (self::COPIES as $source => $target) {
            File::ensureDirectoryExists(dirname(base_path($target)));
            File::copy(base_path($source), base_path($target));
            $this->line($target);
        }

        return self::SUCCESS;
    }
}
