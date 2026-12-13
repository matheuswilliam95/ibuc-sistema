<?php

return [
    'data_url' => 'https://raw.githubusercontent.com/luishw12/feriados-app/main/data/seed',
    'data_source' => 'https://github.com/luishw12/feriados-app/tree/main/data/seed',

    // Where the open feed is incomplete, use the published civil dates for the year.
    'confirmed_dates' => [
        3168705 => [
            2026 => [
                'source' => 'https://www8.tjmg.jus.br/institucional/at/pdf/pc18142026.pdf#page=31',
                'dates' => [
                    '04-03' => 'Paixão de Cristo',
                    '04-29' => 'Aniversário de Timóteo',
                    '06-04' => 'Corpus Christi',
                    '08-15' => 'Assunção de Nossa Senhora',
                ],
            ],
            2027 => [
                'source' => 'https://intranet.timoteo.mg.gov.br/Arquivos/diariooficial/058288.pdf#page=3',
                'dates' => [
                    '03-26' => 'Paixão de Cristo',
                    '04-29' => 'Aniversário de Timóteo',
                    '05-27' => 'Corpus Christi',
                    '08-15' => 'Assunção de Nossa Senhora',
                ],
            ],
        ],
    ],
];
