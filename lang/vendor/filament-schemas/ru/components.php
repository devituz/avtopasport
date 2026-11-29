<?php

declare(strict_types=1);

// Filament'ning ru tarjimasida yo'q kalitlar (paket ru faylini to'ldiradi, almashtirmaydi).
return [
    'callout' => [
        'statuses' => [
            'danger' => 'Ошибка:',
            'info' => 'Примечание:',
            'success' => 'Готово:',
            'warning' => 'Внимание:',
        ],
    ],
    'section' => [
        'actions' => [
            'collapse' => [
                'label' => 'Свернуть раздел',
            ],
            'expand' => [
                'label' => 'Развернуть раздел',
            ],
        ],
    ],
    'tabs' => [
        'actions' => [
            'more' => [
                'label' => 'Ещё вкладки',
            ],
        ],
    ],
    'wizard' => [
        'header' => [
            'step' => [
                'statuses' => [
                    'completed' => 'Завершён',
                    'upcoming' => 'Не завершён',
                ],
            ],
        ],
    ],
];
