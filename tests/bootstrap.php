<?php

declare(strict_types=1);

/*
 * Chave sorteada a cada execução: nenhum segredo mora no repositório. Vai para o ambiente porque os
 * processos da corrida nascem deste e precisam da mesma.
 */
if (getenv('APP_KEY') === false) {
    $key = 'base64:'.base64_encode(random_bytes(32));
    putenv("APP_KEY={$key}");
    $_ENV['APP_KEY'] = $key;
    $_SERVER['APP_KEY'] = $key;
}

require __DIR__.'/../vendor/autoload.php';
