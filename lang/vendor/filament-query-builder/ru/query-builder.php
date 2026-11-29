<?php

declare(strict_types=1);

// Filament'ning ru tarjimasida yo'q kalitlar (paket ru faylini to'ldiradi, almashtirmaydi).
return [
    'form' => [
        'or_groups' => [
            'group' => [
                'label' => 'Группа',
            ],
            'block' => [
                'picker_group' => 'Логика',
            ],
        ],
    ],
    'max_rules_reached_tooltip' => 'Достигнут максимум правил: :count.',
];
