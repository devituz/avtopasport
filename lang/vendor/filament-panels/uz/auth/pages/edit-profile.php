<?php

return [
    'label' => 'Hisob qaydnomasi',
    'form' => [
        'email' => [
            'label' => 'Elektron pochta manzili',
        ],
        'name' => [
            'label' => 'Ism',
        ],
        'password' => [
            'label' => 'Yangi parol',
            'validation_attribute' => 'parol',
        ],
        'password_confirmation' => [
            'label' => 'Yangi parolni tasdiqlang',
            'validation_attribute' => 'parol tasdig\'i',
        ],
        'current_password' => [
            'label' => 'Joriy parol',
            'below_content' => 'Xavfsizlik uchun davom etishdan oldin parolingizni tasdiqlang.',
            'validation_attribute' => 'joriy parol',
        ],
        'actions' => [
            'save' => [
                'label' => 'O\'zgarishlarni saqlash',
            ],
        ],
    ],
    'multi_factor_authentication' => [
        'label' => 'Ikki bosqichli autentifikatsiya (2FA)',
    ],
    'notifications' => [
        'email_change_verification_sent' => [
            'title' => 'Email manzilni o\'zgartirish so\'rovi yuborildi',
            'body' => 'Email manzilni o\'zgartirish so\'rovi :email ga yuborildi. O\'zgarishni tasdiqlash uchun emailingizni tekshiring.',
        ],
        'saved' => [
            'title' => 'Saqlandi',
        ],
        'throttled' => [
            'title' => 'Juda ko\'p so\'rov. :seconds soniyadan keyin qayta urinib ko\'ring.',
            'body' => ':seconds soniyadan keyin qayta urinib ko\'ring.',
        ],
    ],
    'actions' => [
        'cancel' => [
            'label' => 'Bekor qilish',
        ],
    ],
];
