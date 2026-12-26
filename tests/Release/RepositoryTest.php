<?php

declare(strict_types=1);

use App\Console\Commands\Site;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

const FIXED_DOCUMENTS = ['docs/objetivo.md', 'docs/arquitetura.md', 'docs/plano.md', 'docs/decisoes.md', 'docs/validacao.md'];

/** Uma lista de palavras pega o comum, não tudo: a leitura de uma pessoa continua valendo. */
const PORTUGUESE_WORDS = [
    'mesa', 'mesas', 'pedido', 'pedidos', 'conta', 'contas', 'comanda', 'comandas', 'cozinha', 'caixa', 'salao', 'garcom', 'cardapio',
    'pagamento', 'pagamentos', 'pagar', 'canhoto', 'dividir', 'divisao', 'fechamento', 'gerente', 'gerencia', 'casa', 'equipe', 'cliente',
    'clientes', 'estorno', 'recibo', 'senha', 'usuario', 'usuarios', 'teste', 'testes', 'tarefa', 'tarefas', 'roteiro', 'dono', 'primeiras',
    'evidencia', 'evidencias', 'modelo', 'modelos', 'prototipo', 'pagina', 'paginas', 'imagem', 'imagens', 'fonte', 'fontes', 'erro', 'ideia',
    'gravar', 'conferir', 'limpar', 'subir', 'sobras', 'corrida', 'noite', 'demonstracao', 'criar', 'apagar', 'empacotar', 'publicar',
];

/**
 * @return array<int, string>
 */
function trackedFiles(): array
{
    $process = Process::fromShellCommandline('git ls-files -z', base_path())->mustRun();

    return array_values(array_filter(explode("\0", $process->getOutput()), fn (string $file): bool => $file !== '' && is_file(base_path($file))));
}

function contentsOf(string $file): string
{
    return (string) file_get_contents(base_path($file));
}

function isText(string $file): bool
{
    return preg_match('/\.(webp|jpg|png|mp4|woff2)$/', $file) !== 1;
}

/**
 * O que denuncia a máquina e a pessoa, lido na hora. No CI o usuário é genérico e não entra.
 *
 * @return array<string, string>
 */
function personalMarks(): array
{
    $person = posix_getpwuid(posix_getuid());
    $marks = [
        'pasta de usuário' => '#(?<![\w(|])/(?:Users|home)/[A-Za-z0-9]#',
        'pasta pessoal' => '#'.preg_quote((string) $person['dir'], '#').'#',
        'chave da aplicação' => '#APP_KEY=base64:[A-Za-z0-9+/]{20}#',
        'chave privada' => '#-----BEGIN [A-Z ]*PRIVATE KEY#',
        'token' => '#\b(?:gh[pousr]_[A-Za-z0-9]{30}|github_pat_\w{30}|AKIA[0-9A-Z]{16}|sk_live_\w{10})#',
    ];
    if (getenv('CI') === false) {
        $marks['usuário do sistema'] = '#\b'.preg_quote((string) $person['name'], '#').'\b#i';
        $fullName = mb_trim(explode(',', (string) $person['gecos'])[0]);
        if (str_contains($fullName, ' ')) {
            $marks['nome completo'] = '#'.preg_quote($fullName, '#').'#iu';
        }
    }

    return $marks;
}

/**
 * Os endereços de href, src, srcset e poster.
 *
 * @return array<int, string>
 */
function pageAddresses(): array
{
    preg_match_all('/\b(?:href|src|srcset|poster)="([^"]+)"/', contentsOf('site/index.html'), $matches);

    return array_values(array_unique($matches[1]));
}

test('the files a visitor looks for exist', function (string $file): void {
    expect(is_file(base_path($file)))->toBeTrue()->and(filesize(base_path($file)))->toBeGreaterThan(0);
})->with([
    'README.md', 'README.en.md', 'LICENSE', 'NOTICE', 'CONTRIBUTING.md', 'CODE_OF_CONDUCT.md', 'SECURITY.md',
    '.github/ISSUE_TEMPLATE/bug.yml', '.github/ISSUE_TEMPLATE/idea.yml', '.github/ISSUE_TEMPLATE/config.yml',
    '.github/pull_request_template.md', '.github/workflows/ci.yml', '.github/workflows/pages.yml',
    'docs/first-tasks.md', 'docs/owner-runbook.md', 'docs/test-checklist.html', 'docs/validacao.md',
    'site/index.html', 'site/fonts/OFL.txt', 'site/media/table.mp4', 'site/media/table.vtt', 'site/media/cover.jpg',
    'docs/evidence/design/site/first-fold-1440x900.webp',
]);

test('no tracked file shows the machine, the person or a secret', function (): void {
    $found = [];
    foreach (trackedFiles() as $file) {
        expect(basename($file))->not->toMatch('/^\.env(?!\.(example|testing)$)/');
        foreach (personalMarks() as $label => $pattern) {
            if (preg_match($pattern, $file."\n".contentsOf($file)) === 1) {
                $found[] = "{$label} em {$file}";
            }
        }
    }

    expect($found)->toBe([]);
});

test('every e-mail is a sample one or belongs to a license', function (): void {
    $found = [];
    foreach (array_filter(trackedFiles(), isText(...)) as $file) {
        if (in_array(basename($file), ['composer.lock', 'package-lock.json', 'OFL.txt'], true)) {
            continue;
        }
        preg_match_all('/[\w.+-]+@[\w-]+\.[a-z]{2,}(?:\.[a-z]+)*/i', contentsOf($file), $matches);
        foreach (array_unique($matches[0]) as $email) {
            if (preg_match('/@(seatpay\.test|exemplo\.com|users\.noreply\.github\.com)$/', $email) !== 1) {
                $found[] = "{$email} em {$file}";
            }
        }
    }

    expect($found)->toBe([]);
});

test('the Git history is clean too', function (): void {
    $process = new Process(['git', 'log', '--all', '-p', '--no-color', '--no-ext-diff', '--format=%H%n%an%n%ae%n%cn%n%ce%n%B'], base_path(), timeout: 300);
    $found = [];
    $marks = personalMarks();
    $rest = '';
    $process->mustRun(function (string $type, string $output) use (&$found, &$rest, $marks): void {
        $output = $rest.$output;
        foreach ($marks as $label => $pattern) {
            if (preg_match($pattern, $output) === 1) {
                $found[$label] = $label;
            }
        }
        $rest = mb_strcut($output, -200, null, '8bit');
    });
    $emails = Process::fromShellCommandline('git log --all --format=%ae%n%ce', base_path())->mustRun()->getOutput();

    expect(array_values($found))->toBe([])
        ->and(array_values(array_filter(array_unique(explode("\n", mb_trim($emails))), fn (string $email): bool => preg_match('/@users\.noreply\.github\.com$|^noreply@github\.com$/', $email) !== 1)))->toBe([]);
});

test('third party work is credited, with its license beside it', function (): void {
    expect(contentsOf('LICENSE'))->toContain('MIT License')
        ->and(contentsOf('NOTICE'))->toContain('Alfa Slab One')->toContain('Courier Prime')->toContain('Lucide')->toContain('ISC')->toContain('SIL Open Font License')
        ->and(contentsOf('public/fonts/OFL.txt'))->toContain('SIL OPEN FONT LICENSE')->toContain('Alfa Slab')->toContain('Courier Prime')
        ->and(contentsOf('resources/views/components/icon/LICENSE'))->toContain('ISC License');
});

test('folders, files, scripts and commands are named in English', function (): void {
    $names = array_diff(trackedFiles(), FIXED_DOCUMENTS);
    foreach (['composer.json', 'package.json'] as $manifest) {
        array_push($names, ...array_keys(json_decode(contentsOf($manifest), true, 512, JSON_THROW_ON_ERROR)['scripts']));
    }
    foreach (glob(app_path('Console/Commands/*.php')) ?: [] as $command) {
        preg_match("/signature = '([^']+)'/", (string) file_get_contents($command), $signature);
        $names[] = (string) preg_replace('/ : [^}]*/', '', $signature[1]);
    }

    $found = [];
    foreach ($names as $name) {
        $words = preg_split('/[^a-z]+/', mb_strtolower((string) preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $name)));
        if (array_intersect((array) $words, PORTUGUESE_WORDS) !== [] || preg_match('/[^\x20-\x7E]/', $name) === 1) {
            $found[] = $name;
        }
    }

    expect($found)->toBe([]);
});

test('tools are PHP, and TypeScript only drives the browser', function (): void {
    foreach (trackedFiles() as $file) {
        expect($file)->not->toMatch('/\.(sh|bash|zsh|py|rb|mjs|cjs)$|(^|\/)Makefile$/');
        if (preg_match('/\.[jt]s$/', $file) === 1) {
            expect($file)->toMatch('#^(tests/e2e/.+\.ts|playwright\.config\.ts|vite\.config\.js|resources/js/.+\.js|site/js/.+\.js)$#');
        }
    }
});

test('the workflows only call scripts that exist, and only main publishes', function (): void {
    $scripts = [
        'composer' => [...array_keys(json_decode(contentsOf('composer.json'), true, 512, JSON_THROW_ON_ERROR)['scripts']), 'install', 'audit'],
        'npm run' => array_keys(json_decode(contentsOf('package.json'), true, 512, JSON_THROW_ON_ERROR)['scripts']),
    ];
    $workflows = contentsOf('.github/workflows/ci.yml').contentsOf('.github/workflows/pages.yml');
    foreach ($scripts as $runner => $known) {
        preg_match_all('/run: '.$runner.' ([\w:-]+)/', $workflows, $matches);
        expect($matches[1])->not->toBeEmpty()->and(array_diff($matches[1], $known))->toBe([]);
    }

    expect(contentsOf('.github/workflows/pages.yml'))->toContain("branches: [main]\n")->not->toContain('work/build')
        ->and(contentsOf('.github/workflows/ci.yml'))->not->toContain('pages');
});

test('composer only swaps @php at the start of a script line', function (): void {
    foreach (json_decode(contentsOf('composer.json'), true, 512, JSON_THROW_ON_ERROR)['scripts'] as $lines) {
        foreach ((array) $lines as $line) {
            expect(mb_strrpos($line, '@php') ?: 0)->toBe(0, $line);
        }
    }
});

test('the page has no broken link and asks nothing from outside', function (): void {
    $page = contentsOf('site/index.html');
    foreach (pageAddresses() as $address) {
        if (str_starts_with($address, '#')) {
            expect($page)->toContain('id="'.mb_substr($address, 1).'"');
        } elseif (! str_starts_with($address, 'https://')) {
            expect(is_file(base_path("site/{$address}")))->toBeTrue("falta site/{$address}");
        }
    }

    expect(preg_match('/<(?:link|script|img|source|video|track|iframe)[^>]+(?:src|srcset|href|poster)="(?:https?:)?\/\//', $page))->toBe(0);
    foreach (['tokens.css', 'tab.css', 'site.css'] as $sheet) {
        preg_match_all('/url\("?([^")]+)"?\)/', contentsOf("site/css/{$sheet}"), $matches);
        foreach ($matches[1] as $address) {
            expect(is_file(base_path("site/css/{$address}")))->toBeTrue("falta site/css/{$address}");
        }
    }
    foreach (['planejad', 'em breve', 'em obra'] as $promise) {
        expect(mb_strtolower($page))->not->toContain($promise);
    }
});

test('the page uses the paper of the product, copied as it is', function (): void {
    foreach (Site::COPIES as $source => $target) {
        expect(contentsOf($target))->toBe(contentsOf($source), "{$target} está velho: php artisan seatpay:site");
    }
});

test('the film lasts more than twenty seconds', function (): void {
    $film = contentsOf('site/media/table.mp4');
    $header = unpack('Nscale/Nduration', $film, (int) strpos($film, 'mvhd') + 16);

    expect($header['duration'] / $header['scale'])->toBeGreaterThan(20);
});

test('links between documents lead somewhere', function (): void {
    $headings = [];
    preg_match_all('/^#+ (.+)$/m', contentsOf('README.md'), $matches);
    foreach ($matches[1] as $heading) {
        $headings[] = Str::of($heading)->lower()->replaceMatches('/[^\p{L}\p{N}\s-]/u', '')->replace(' ', '-')->toString();
    }
    expect($headings)->toContain('limites-conhecidos');

    foreach (array_filter(trackedFiles(), fn (string $file): bool => str_ends_with($file, '.md')) as $document) {
        preg_match_all('/\]\((?!https?:|#|mailto:)([^)#\s]+)|<img src="(?!https?:)([^"]+)"/', contentsOf($document), $matches);
        foreach (array_filter([...$matches[1], ...$matches[2]]) as $address) {
            expect(file_exists(dirname(base_path($document))."/{$address}"))->toBeTrue("{$document} aponta para {$address}");
        }
    }
});

test('the README opens with what is simulated and does not hide what was not tested', function (): void {
    foreach (['README.md' => ['pagamento é simulado', 'não testado'], 'README.en.md' => ['Payments are simulated', 'not tested']] as $file => $words) {
        $text = contentsOf($file);
        expect(mb_substr($text, 0, 1500))->toContain($words[0])->toContain('SEATPAY_DEMO=true')
            ->and(mb_strtolower($text))->toContain($words[1])
            ->and($text)->toContain('TRUSTED_PROXIES')->not->toContain('@@');
    }
});
