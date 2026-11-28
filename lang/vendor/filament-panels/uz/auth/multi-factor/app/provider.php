<?php

return [
    'management_schema' => [
        'actions' => [
            'label' => 'Autentifikator ilovasi',
            'below_content' => 'Kirishni tasdiqlash uchun xavfsiz ilova orqali vaqtinchalik kod yarating.',
            'messages' => [
                'enabled' => 'Yoqilgan',
                'disabled' => 'O\'chirilgan',
            ],
        ],
    ],
    'login_form' => [
        'label' => 'Autentifikator ilovasidagi koddan foydalanish',
        'code' => [
            'label' => 'Autentifikator ilovasidagi 6 xonali kodni kiriting',
            'validation_attribute' => 'kod',
            'actions' => [
                'use_recovery_code' => [
                    'label' => 'Tiklash kodidan foydalanish',
                ],
            ],
            'messages' => [
                'invalid' => 'Kiritilgan kod noto\'g\'ri.',
            ],
        ],
        'recovery_code' => [
            'label' => 'Yoki tiklash kodini kiriting',
            'validation_attribute' => 'tiklash kodi',
            'messages' => [
                'invalid' => 'Kiritilgan tiklash kodi noto\'g\'ri.',
            ],
        ],
    ],
];
