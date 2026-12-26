<?php

declare(strict_types=1);

return [
    'required' => 'Preencha :attribute.',
    'string' => 'Confira :attribute.',
    'email' => 'Confira :attribute: o endereço não parece válido.',
    'digits' => 'Confira :attribute: são :digits números.',
    'unique' => 'Já existe uma conta com :attribute.',
    'min' => ['string' => 'Confira :attribute: precisa de pelo menos :min caracteres.'],
    'max' => ['string' => 'Confira :attribute: aceita até :max caracteres.'],

    'attributes' => [
        'name' => 'o nome',
        'email' => 'o e-mail',
        'password' => 'a senha',
        'pin' => 'o código da mesa',
        'nickname' => 'o apelido',
    ],
];
