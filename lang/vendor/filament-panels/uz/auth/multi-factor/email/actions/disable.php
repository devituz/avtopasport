<?php

return [
    'label' => 'O\'chirish',
    'modal' => [
        'heading' => 'Email tasdiqlash kodlarini o\'chirish',
        'description' => 'Email orqali tasdiqlash kodlarini olishni to\'xtatmoqchimisiz? Bu akkauntingizdagi qo\'shimcha himoya qatlamini olib tashlaydi.',
        'form' => [
            'code' => [
                'label' => 'Emailga yuborilgan 6 xonali kodni kiriting',
                'validation_attribute' => 'kod',
                'actions' => [
                    'resend' => [
                        'label' => 'Yangi kodni emailga yuborish',
                        'notifications' => [
                            'resent' => [
                                'title' => 'Yangi kod emailingizga yuborildi',
                            ],
                            'throttled' => [
                                'title' => 'Juda ko\'p qayta yuborish urinishi. Yangi kod so\'rashdan oldin biroz kuting.',
                            ],
                        ],
                    ],
                ],
                'messages' => [
                    'invalid' => 'Kiritilgan kod noto\'g\'ri.',
                    'rate_limited' => 'Juda ko\'p urinish. Keyinroq qayta urinib ko\'ring.',
                ],
            ],
        ],
        'actions' => [
            'submit' => [
                'label' => 'Email tasdiqlash kodlarini o\'chirish',
            ],
        ],
    ],
    'notifications' => [
        'disabled' => [
            'title' => 'Email tasdiqlash kodlari o\'chirildi',
        ],
    ],
];
