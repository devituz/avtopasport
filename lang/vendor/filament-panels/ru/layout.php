<?php

declare(strict_types=1);

// Filament'ning ru tarjimasida yo'q kalitlar (paket ru faylini to'ldiradi, almashtirmaydi).
return [
    'skip_to_content' => [
        'label' => 'Перейти к содержимому',
    ],
    'actions' => [
        'open_database_notifications' => [
            'label_with_unread_count' => '{1} Уведомления, :count непрочитанное|[2,4] Уведомления, :count непрочитанных|[5,*] Уведомления, :count непрочитанных',
        ],
        'theme_switcher' => [
            'label' => 'Тема',
        ],
    ],
    'navigation' => [
        'label' => 'Боковое меню',
    ],
    'topbar' => [
        'label' => 'Верхняя панель',
    ],
];
