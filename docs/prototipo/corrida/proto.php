<?php

declare(strict_types=1);

// Protótipo descartável do planejamento: prova que a trava por comanda (UPDATE na linha da sessão
// como primeira instrução da transação) mais a reivindicação condicional impedem cobrança dupla
// e item de fora, com processos concorrentes pedindo, dividindo, pagando e fechando a mesma mesa.

$dsn = (string) getenv('DSN');
$mode = $argv[1];
$pdo = new PDO($dsn, getenv('DBUSER') ?: null, getenv('DBPASS') ?: null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$sqlite = str_starts_with($dsn, 'sqlite');
if ($sqlite) {
    $pdo->exec('PRAGMA busy_timeout=30000');
    $pdo->exec('PRAGMA journal_mode=WAL');
}

const SAFE = 1;
const NAIVE = 2;

/** Roda $work com a comanda travada. Devolve null se a comanda já fechou. */
function locked(PDO $pdo, bool $sqlite, int $session, callable $work): mixed
{
    $pdo->exec($sqlite ? 'BEGIN IMMEDIATE' : 'BEGIN');
    try {
        $open = $pdo->exec("UPDATE sessions SET bill_version = bill_version + 1 WHERE id = $session AND status = 'open'");
        if ($open !== 1) {
            $pdo->exec('ROLLBACK');

            return null;
        }
        $result = $work();
        $pdo->exec('COMMIT');

        return $result;
    } catch (Throwable $exception) {
        $pdo->exec('ROLLBACK');
        throw $exception;
    }
}

function ids(PDO $pdo, string $sql): array
{
    return array_map('intval', $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN));
}

function parts(int $amount, int $count): array
{
    $base = intdiv($amount, $count);
    $extra = $amount % $count;
    $parts = [];
    for ($index = 0; $index < $count; $index++) {
        $parts[] = $base + ($index < $extra ? 1 : 0);
    }

    return $parts;
}

function placeOrder(PDO $pdo, bool $sqlite, int $session, array $prices): ?int
{
    return locked($pdo, $sqlite, $session, function () use ($pdo, $session, $prices): int {
        foreach ($prices as $price) {
            $pdo->exec("INSERT INTO units (session_id, price_cents) VALUES ($session, $price)");
        }

        return count($prices);
    });
}

/** $what: 'all', 'share' ou lista de ids de unidades. Devolve o id do pagamento ou null se nada pôde ser reivindicado. */
function startPayment(PDO $pdo, bool $sqlite, int $session, string $token, string|array $what): ?int
{
    return locked($pdo, $sqlite, $session, function () use ($pdo, $session, $token, $what): ?int {
        $existing = $pdo->query("SELECT id FROM payments WHERE client_token = '$token'")->fetchColumn();
        if ($existing !== false) {
            return (int) $existing;
        }
        $free = "session_id = $session AND payment_id IS NULL";
        $units = [];
        $shares = [];
        if ($what === 'all') {
            $units = ids($pdo, "SELECT id FROM units WHERE $free AND split_id IS NULL");
            $shares = ids($pdo, "SELECT id FROM shares WHERE $free");
        } elseif ($what === 'share') {
            $shares = ids($pdo, "SELECT id FROM shares WHERE $free ORDER BY id LIMIT 1");
        } else {
            $wanted = implode(',', $what);
            $units = ids($pdo, "SELECT id FROM units WHERE $free AND split_id IS NULL AND id IN ($wanted)");
            if (count($units) !== count($what)) {
                return null;
            }
        }
        if (count($units) + count($shares) === 0) {
            return null;
        }
        $amount = 0;
        if (count($units) > 0) {
            $amount += (int) $pdo->query('SELECT SUM(price_cents) FROM units WHERE id IN ('.implode(',', $units).')')->fetchColumn();
        }
        if (count($shares) > 0) {
            $amount += (int) $pdo->query('SELECT SUM(amount_cents) FROM shares WHERE id IN ('.implode(',', $shares).')')->fetchColumn();
        }
        $pdo->exec("INSERT INTO payments (session_id, amount_cents, status, client_token) VALUES ($session, $amount, 'pending', '$token')");
        $payment = (int) $pdo->query("SELECT id FROM payments WHERE client_token = '$token'")->fetchColumn();
        $claimed = 0;
        if (count($units) > 0) {
            $claimed += $pdo->exec("UPDATE units SET payment_id = $payment WHERE payment_id IS NULL AND split_id IS NULL AND id IN (".implode(',', $units).')');
        }
        if (count($shares) > 0) {
            $claimed += $pdo->exec("UPDATE shares SET payment_id = $payment WHERE payment_id IS NULL AND id IN (".implode(',', $shares).')');
        }
        if ($claimed !== count($units) + count($shares)) {
            throw new RuntimeException('reivindicacao parcial');
        }

        return $payment;
    });
}

/** O aviso do provedor. Devolve 1 se aplicou, 0 se era repetido, null se a comanda já fechou. */
function applyResult(PDO $pdo, bool $sqlite, int $session, int $payment, bool $approved): ?int
{
    return locked($pdo, $sqlite, $session, function () use ($pdo, $payment, $approved): int {
        $status = $approved ? 'approved' : 'failed';
        $changed = $pdo->exec("UPDATE payments SET status = '$status' WHERE id = $payment AND status = 'pending'");
        if ($changed === 1 && ! $approved) {
            $pdo->exec("UPDATE units SET payment_id = NULL WHERE payment_id = $payment");
            $pdo->exec("UPDATE shares SET payment_id = NULL WHERE payment_id = $payment");
        }

        return (int) $changed;
    });
}

function split(PDO $pdo, bool $sqlite, int $session, int $count): ?int
{
    return locked($pdo, $sqlite, $session, function () use ($pdo, $session, $count): ?int {
        $units = ids($pdo, "SELECT id FROM units WHERE session_id = $session AND payment_id IS NULL AND split_id IS NULL");
        if (count($units) === 0) {
            return null;
        }
        $list = implode(',', $units);
        $amount = (int) $pdo->query("SELECT SUM(price_cents) FROM units WHERE id IN ($list)")->fetchColumn();
        if ($amount < $count) {
            return null;
        }
        $split = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM splits')->fetchColumn();
        $pdo->exec("INSERT INTO splits (id, session_id, amount_cents) VALUES ($split, $session, $amount)");
        $pdo->exec("UPDATE units SET split_id = $split WHERE id IN ($list)");
        foreach (parts($amount, $count) as $part) {
            $pdo->exec("INSERT INTO shares (split_id, session_id, amount_cents) VALUES ($split, $session, $part)");
        }

        return $split;
    });
}

function close(PDO $pdo, bool $sqlite, int $session): ?int
{
    return locked($pdo, $sqlite, $session, function () use ($pdo, $session): int {
        $open = (int) $pdo->query("SELECT
            (SELECT COUNT(*) FROM units WHERE session_id = $session AND payment_id IS NULL AND split_id IS NULL)
          + (SELECT COUNT(*) FROM shares WHERE session_id = $session AND payment_id IS NULL)
          + (SELECT COUNT(*) FROM payments WHERE session_id = $session AND status = 'pending')")->fetchColumn();
        if ($open > 0) {
            return 0;
        }

        return (int) $pdo->exec("UPDATE sessions SET status = 'closed' WHERE id = $session");
    });
}

if ($mode === 'setup') {
    foreach (['shares', 'splits', 'units', 'payments', 'sessions'] as $table) {
        $pdo->exec("DROP TABLE IF EXISTS $table");
    }
    $key = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'SERIAL PRIMARY KEY';
    $pdo->exec("CREATE TABLE sessions (id INT PRIMARY KEY, status VARCHAR(10) NOT NULL, bill_version INT NOT NULL DEFAULT 0)");
    $pdo->exec("CREATE TABLE payments (id $key, session_id INT NOT NULL, amount_cents INT NOT NULL CHECK (amount_cents > 0), status VARCHAR(10) NOT NULL, client_token VARCHAR(60) NOT NULL UNIQUE)");
    $pdo->exec("CREATE TABLE splits (id INT PRIMARY KEY, session_id INT NOT NULL, amount_cents INT NOT NULL)");
    $pdo->exec("CREATE TABLE units (id $key, session_id INT NOT NULL, price_cents INT NOT NULL, split_id INT, payment_id INT, CHECK (split_id IS NULL OR payment_id IS NULL))");
    $pdo->exec("CREATE TABLE shares (id $key, split_id INT NOT NULL, session_id INT NOT NULL, amount_cents INT NOT NULL, payment_id INT)");
    $pdo->exec("INSERT INTO sessions (id, status) VALUES (1, 'open'), (2, 'open')");
    foreach ([1890, 1890, 3250, 990, 4500, 1200, 1200, 2790, 650, 3333] as $price) {
        $pdo->exec("INSERT INTO units (session_id, price_cents) VALUES (".SAFE.", $price)");
    }
    foreach ([2000, 2000, 2000, 2000, 2000] as $price) {
        $pdo->exec("INSERT INTO units (session_id, price_cents) VALUES (".NAIVE.", $price)");
    }
    exit(0);
}

if ($mode === 'worker') {
    $worker = (int) $argv[2];
    $start = (float) $argv[3];
    mt_srand($worker);
    usleep((int) max(0, ($start - microtime(true)) * 1e6));
    $out = [];

    // Ingênuo, na comanda 2: lê o que está livre, decide no PHP e grava sem condição nem trava.
    $free = ids($pdo, 'SELECT id FROM units WHERE session_id = '.NAIVE.' AND payment_id IS NULL');
    usleep(2000);
    if (count($free) > 0) {
        $list = implode(',', $free);
        $amount = (int) $pdo->query("SELECT SUM(price_cents) FROM units WHERE id IN ($list)")->fetchColumn();
        $pdo->exec("INSERT INTO payments (session_id, amount_cents, status, client_token) VALUES (".NAIVE.", $amount, 'approved', 'naive-$worker')");
        $payment = (int) $pdo->query("SELECT id FROM payments WHERE client_token = 'naive-$worker'")->fetchColumn();
        $pdo->exec("UPDATE units SET payment_id = $payment WHERE id IN ($list)");
        $out[] = 'ingenuo=1';
    }

    // Toque duplo e dois aparelhos com o mesmo token: 40 processos, 4 tokens.
    $payment = startPayment($pdo, $sqlite, SAFE, 'dup-'.($worker % 4), [$worker % 4 + 1]);
    if (! is_null($payment)) {
        $out[] = 'dup='.applyResult($pdo, $sqlite, SAFE, $payment, true);
    }

    for ($round = 0; $round < 8; $round++) {
        usleep(mt_rand(0, 3000));
        $token = "w$worker-r$round";
        $step = ($worker + $round) % 7;
        if ($step === 0) {
            $out[] = 'pedido='.placeOrder($pdo, $sqlite, SAFE, $round % 2 === 0 ? [1590, 720] : [2990]);
        }
        if ($step === 1 || $step === 5) {
            $payment = startPayment($pdo, $sqlite, SAFE, $token, 'all');
            if (! is_null($payment)) {
                $out[] = 'tudo='.applyResult($pdo, $sqlite, SAFE, $payment, $step === 1);
                applyResult($pdo, $sqlite, SAFE, $payment, true);
            }
        }
        if ($step === 2) {
            $payment = startPayment($pdo, $sqlite, SAFE, $token, [5, 6, 7]);
            $out[] = 'itens='.(is_null($payment) ? 'recusado' : applyResult($pdo, $sqlite, SAFE, $payment, true));
        }
        if ($step === 3) {
            $out[] = 'divisao='.(split($pdo, $sqlite, SAFE, 3) ?? 'nao');
        }
        if ($step === 3 || $step === 4) {
            $payment = startPayment($pdo, $sqlite, SAFE, $token, 'share');
            if (! is_null($payment)) {
                $out[] = 'parte='.applyResult($pdo, $sqlite, SAFE, $payment, $step === 3);
            }
        }
        if ($step === 6 && $round >= 6) {
            $out[] = 'fechar='.(close($pdo, $sqlite, SAFE) ?? 'ja-fechada');
        }
    }
    echo implode(' ', $out), " fim\n";
    exit(0);
}

if ($mode === 'finish') {
    // Depois da corrida: paga o que sobrou e fecha, como o caixa faria.
    for ($try = 0; $try < 50; $try++) {
        foreach (ids($pdo, 'SELECT id FROM payments WHERE session_id = '.SAFE." AND status = 'pending'") as $pending) {
            applyResult($pdo, $sqlite, SAFE, $pending, true);
        }
        $payment = startPayment($pdo, $sqlite, SAFE, "fim-$try", 'all');
        if (is_null($payment)) {
            break;
        }
        applyResult($pdo, $sqlite, SAFE, $payment, true);
    }
    echo 'fechou=', close($pdo, $sqlite, SAFE) ?? 'ja-fechada', "\n";
    exit(0);
}

if ($mode === 'check') {
    $one = fn (string $sql): int => (int) $pdo->query($sql)->fetchColumn();
    $safe = 'session_id = '.SAFE;
    $problems = [];
    $live = $pdo->query("SELECT id, amount_cents FROM payments WHERE $safe AND status IN ('pending', 'approved')")->fetchAll();
    foreach ($live as $payment) {
        $covered = $one("SELECT COALESCE(SUM(price_cents), 0) FROM units WHERE payment_id = {$payment['id']}")
            + $one("SELECT COALESCE(SUM(amount_cents), 0) FROM shares WHERE payment_id = {$payment['id']}");
        if ($covered !== (int) $payment['amount_cents']) {
            $problems[] = "pagamento {$payment['id']} cobrou {$payment['amount_cents']} e cobre $covered";
        }
    }
    $orphans = $one("SELECT COUNT(*) FROM units u JOIN payments p ON p.id = u.payment_id WHERE p.status = 'failed'")
        + $one("SELECT COUNT(*) FROM shares s JOIN payments p ON p.id = s.payment_id WHERE p.status = 'failed'");
    if ($orphans > 0) {
        $problems[] = "$orphans itens presos em pagamento que falhou";
    }
    foreach ($pdo->query("SELECT id, amount_cents FROM splits WHERE $safe")->fetchAll() as $split) {
        $shares = $one("SELECT SUM(amount_cents) FROM shares WHERE split_id = {$split['id']}");
        $units = $one("SELECT SUM(price_cents) FROM units WHERE split_id = {$split['id']}");
        if ($shares !== $units || $units !== (int) $split['amount_cents']) {
            $problems[] = "divisao {$split['id']}: partes $shares, itens $units";
        }
    }
    $total = $one("SELECT SUM(price_cents) FROM units WHERE $safe");
    $paid = $one("SELECT COALESCE(SUM(amount_cents), 0) FROM payments WHERE $safe AND status = 'approved'");
    $status = $pdo->query('SELECT status FROM sessions WHERE id = '.SAFE)->fetchColumn();
    $left = $one("SELECT COUNT(*) FROM units WHERE $safe AND payment_id IS NULL AND split_id IS NULL")
        + $one("SELECT COUNT(*) FROM shares WHERE $safe AND payment_id IS NULL");
    $pending = $one("SELECT COUNT(*) FROM payments WHERE $safe AND status = 'pending'");
    if ($status !== 'closed' || $paid !== $total || $left > 0 || $pending > 0) {
        $problems[] = "comanda $status: total $total, pago $paid, itens de fora $left, pendentes $pending";
    }
    $duplicated = $one("SELECT COUNT(*) FROM payments WHERE client_token LIKE 'dup-%'");
    if ($duplicated > 4) {
        $problems[] = "token repetido gerou $duplicated pagamentos";
    }
    $naiveTotal = $one('SELECT SUM(price_cents) FROM units WHERE session_id = '.NAIVE);
    $naivePaid = $one('SELECT COALESCE(SUM(amount_cents), 0) FROM payments WHERE session_id = '.NAIVE);
    printf(
        "comanda: %s | itens %d | total %d | pago %d | pagamentos aprovados %d, falhos %d | divisoes %d | token repetido: %d pagamentos\n",
        $status,
        $one("SELECT COUNT(*) FROM units WHERE $safe"),
        $total,
        $paid,
        $one("SELECT COUNT(*) FROM payments WHERE $safe AND status = 'approved'"),
        $one("SELECT COUNT(*) FROM payments WHERE $safe AND status = 'failed'"),
        $one("SELECT COUNT(*) FROM splits WHERE $safe"),
        $duplicated,
    );
    printf("ingenuo: total %d, cobrado %d (%d pagamentos)\n", $naiveTotal, $naivePaid, $one('SELECT COUNT(*) FROM payments WHERE session_id = '.NAIVE));
    echo count($problems) === 0 ? "INVARIANTES OK\n" : "FALHOU:\n - ".implode("\n - ", $problems)."\n";
    exit(count($problems) === 0 ? 0 : 1);
}
