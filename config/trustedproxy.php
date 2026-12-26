<?php

declare(strict_types=1);

return [
    // Endereços dos proxies, separados por vírgula. Sem isto, atrás de um proxy todo cliente chega com o endereço
    // dele e o limite de erros do código da mesa vira um limite da casa inteira.
    'proxies' => env('TRUSTED_PROXIES'),
];
