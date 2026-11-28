<?php

return [
    'label' => 'Tiklash kodlarini yangilash',
    'modal' => [
        'heading' => 'Autentifikator ilovasi tiklash kodlarini yangilash',
        'description' => 'Tiklash kodlarini yo\'qotgan bo\'lsangiz, shu yerda yangisini yaratishingiz mumkin. Eski tiklash kodlari darhol bekor qilinadi.',
        'form' => [
            'code' => [
                'label' => 'Autentifikator ilovasidagi 6 xonali kodni kiriting',
                'validation_attribute' => 'kod',
                'messages' => [
                    'invalid' => 'Kiritilgan kod noto\'g\'ri.',
                    'rate_limited' => 'Juda ko\'p urinish. Keyinroq qayta urinib ko\'ring.',
                ],
            ],
            'password' => [
                'label' => 'Joriy parolingizni kiriting',
                'validation_attribute' => 'parol',
            ],
        ],
        'actions' => [
            'submit' => [
                'label' => 'Tiklash kodlarini yangilash',
            ],
        ],
    ],
    'notifications' => [
        'regenerated' => [
            'title' => 'Autentifikator ilovasi uchun yangi tiklash kodlari yaratildi',
        ],
    ],
    'show_new_recovery_codes' => [
        'modal' => [
            'heading' => 'Yangi tiklash kodlari',
            'description' => 'Quyidagi tiklash kodlarini xavfsiz joyda saqlang. Ular faqat bir marta ko\'rsatiladi, lekin autentifikator ilovasiga kirish imkonini yo\'qotsangiz kerak bo\'ladi:',
            'actions' => [
                'submit' => [
                    'label' => 'Yopish',
                ],
            ],
        ],
    ],
];
