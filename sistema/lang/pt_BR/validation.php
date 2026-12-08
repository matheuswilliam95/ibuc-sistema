<?php

return [
    'required' => 'Informe :attribute.',
    'string' => 'O campo :attribute precisa ser um texto.',
    'email' => 'Informe um e-mail válido.',
    'ends_with' => 'Use um endereço de demonstração terminado em @example.invalid.',
    'integer' => 'Selecione uma opção válida para :attribute.',
    'confirmed' => 'A confirmação de senha precisa ser igual à senha.',
    'min' => [
        'numeric' => 'Selecione uma opção válida para :attribute.',
        'string' => 'Use pelo menos :min caracteres em :attribute.',
    ],
    'max' => [
        'string' => 'Use até :max caracteres em :attribute.',
    ],
    'regex' => 'Confira :attribute.',
    'attributes' => [
        'name' => 'seu nome',
        'email' => 'o e-mail',
        'password' => 'a senha',
        'unit_code' => 'o código do núcleo',
        'local_unit_id' => 'o núcleo',
        'link_token' => 'o código da mensagem',
        'mfa_code' => 'o código do autenticador',
        'recovery_code' => 'o código de recuperação',
    ],
];
