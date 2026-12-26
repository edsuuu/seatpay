<?php

declare(strict_types=1);

return [
    'required' => 'Preencha :attribute.',
    'string' => 'Confira :attribute.',
    'email' => 'Confira :attribute: o endereço não parece válido.',
    'integer' => 'Confira :attribute: use um número inteiro.',
    'between' => ['numeric' => 'Confira :attribute: de :min a :max.'],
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
        'parts' => 'o número de partes',
    ],
];
