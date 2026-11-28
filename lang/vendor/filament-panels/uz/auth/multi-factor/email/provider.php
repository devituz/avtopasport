<?php

return [
    'management_schema' => [
        'actions' => [
            'label' => 'Email tasdiqlash kodlari',
            'below_content' => 'Kirishda shaxsingizni tasdiqlash uchun email manzilingizga vaqtinchalik kod oling.',
            'messages' => [
                'enabled' => 'Yoqilgan',
                'disabled' => 'O\'chirilgan',
            ],
        ],
    ],
    'login_form' => [
        'label' => 'Emailga kod yuborish',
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
            ],
        ],
    ],
];
