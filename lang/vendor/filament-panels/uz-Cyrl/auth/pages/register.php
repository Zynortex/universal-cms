<?php

// Сделано из lang/uz командой cms:transliterate. Проверить носителем языка. Исправленные строки команда не меняет.
return [
    'title' => 'Рўйхатдан ўтиш',
    'heading' => 'Ҳисоб қайдномасини рўйхатдан ўтказинг',
    'actions' => [
        'login' => [
            'before' => 'ёки',
            'label' => 'ўз ҳисоб қайдномангиз орқали киринг',
        ],
    ],
    'form' => [
        'email' => [
            'label' => 'Электрон почта манзили',
        ],
        'name' => [
            'label' => 'Исм',
        ],
        'password' => [
            'label' => 'Пароль',
            'validation_attribute' => 'password',
        ],
        'password_confirmation' => [
            'label' => 'Паролни тасдиқлаш',
        ],
        'actions' => [
            'register' => [
                'label' => 'Рўйхатдан ўтиш',
            ],
        ],
    ],
    'notifications' => [
        'throttled' => [
            'title' => 'Рўйхатдан ўтишга уринишлар жуда кўп',
            'body' => 'Илтимос, :seconds сониядан кейин қайта уриниб кўринг.',
        ],
    ],
];
