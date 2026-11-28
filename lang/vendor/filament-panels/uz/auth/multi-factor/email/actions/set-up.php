<?php

return [
    'label' => 'Sozlash',
    'modal' => [
        'heading' => 'Email tasdiqlash kodlarini sozlash',
        'description' => 'Har safar tizimga kirganda yoki muhim amallarni bajarganda emailga yuborilgan 6 xonali kodni kiritishingiz kerak bo\'ladi. Sozlashni yakunlash uchun emailingizdagi 6 xonali kodni tekshiring.',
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
                'label' => 'Email tasdiqlash kodlarini yoqish',
            ],
        ],
    ],
    'notifications' => [
        'enabled' => [
            'title' => 'Email tasdiqlash kodlari yoqildi',
        ],
    ],
];
