<?php

return [
    'label' => 'O\'chirish',
    'modal' => [
        'heading' => 'Autentifikator ilovasini o\'chirish',
        'description' => 'Autentifikator ilovasidan foydalanishni to\'xtatmoqchimisiz? Bu akkauntingizdagi qo\'shimcha himoya qatlamini olib tashlaydi.',
        'form' => [
            'password' => [
                'label' => 'Joriy parol',
                'validation_attribute' => 'joriy parol',
            ],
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
                    'rate_limited' => 'Juda ko\'p urinish. Keyinroq qayta urinib ko\'ring.',
                ],
            ],
            'recovery_code' => [
                'label' => 'Yoki tiklash kodini kiriting',
                'validation_attribute' => 'tiklash kodi',
                'messages' => [
                    'invalid' => 'Kiritilgan tiklash kodi noto\'g\'ri.',
                    'rate_limited' => 'Juda ko\'p urinish. Keyinroq qayta urinib ko\'ring.',
                ],
            ],
        ],
        'actions' => [
            'submit' => [
                'label' => 'Autentifikator ilovasini o\'chirish',
            ],
        ],
    ],
    'notifications' => [
        'disabled' => [
            'title' => 'Autentifikator ilovasi o\'chirildi',
        ],
    ],
];
