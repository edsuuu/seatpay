<?php

declare(strict_types=1);

return [
    'required' => 'Preencha :attribute.',
    'string' => 'Confira :attribute.',
    'email' => 'Confira :attribute: o endereço não parece válido.',
    'integer' => 'Confira :attribute: use um número inteiro.',
    'between' => ['numeric' => 'Confira :attribute: de :min a :max.'],
    'digits' => 'Confira :attribute: são :digits números.',
    'exists' => 'Escolha :attribute.',
    'enum' => 'Escolha :attribute.',
    'required_if' => 'Escolha :attribute.',
    'unique' => 'Já existe uma conta com :attribute.',
    'min' => ['string' => 'Confira :attribute: precisa de pelo menos :min caracteres.'],
    'max' => ['string' => 'Confira :attribute: aceita até :max caracteres.'],

    'attributes' => [
        'description' => 'a descrição',
        'price' => 'o preço',
        'position' => 'a ordem',
        'categoryId' => 'a categoria',
        'stationId' => 'a estação',
        'role' => 'o posto',
        'groups.*.name' => 'o nome do grupo',
        'groups.*.min' => 'o mínimo',
        'groups.*.max' => 'o máximo',
        'groups.*.options.*.name' => 'o nome da opção',
        'groups.*.options.*.price' => 'o acréscimo',
        'name' => 'o nome',
        'email' => 'o e-mail',
        'password' => 'a senha',
        'pin' => 'o código da mesa',
        'nickname' => 'o apelido',
        'parts' => 'o número de partes',
    ],
];
