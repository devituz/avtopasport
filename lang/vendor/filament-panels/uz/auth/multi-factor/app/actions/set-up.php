<?php

return [
    'label' => 'Sozlash',
    'modal' => [
        'heading' => 'Autentifikator ilovasini sozlash',
        'description' => 'Bu jarayonni yakunlash uchun Google Authenticator (<x-filament::link href="https://itunes.apple.com/us/app/google-authenticator/id388497605" target="_blank">iOS</x-filament::link>, <x-filament::link href="https://play.google.com/store/apps/details?id=com.google.android.apps.authenticator2" target="_blank">Android</x-filament::link>) kabi ilova kerak bo\'ladi.',
        'content' => [
            'qr_code' => [
                'instruction' => 'Ushbu QR kodni autentifikator ilovangiz bilan skanerlang:',
                'alt' => 'Autentifikator ilovasi bilan skanerlanadigan QR kod',
            ],
            'text_code' => [
                'instruction' => 'Yoki ushbu kodni qo\'lda kiriting:',
                'messages' => [
                    'copied' => 'Nusxalandi',
                ],
            ],
            'recovery_codes' => [
                'instruction' => 'Quyidagi tiklash kodlarini xavfsiz joyda saqlang. Ular faqat bir marta ko\'rsatiladi, lekin autentifikator ilovasiga kirish imkonini yo\'qotsangiz kerak bo\'ladi:',
            ],
        ],
        'form' => [
            'password' => [
                'label' => 'Joriy parol',
                'validation_attribute' => 'joriy parol',
            ],
            'code' => [
                'label' => 'Autentifikator ilovasidagi 6 xonali kodni kiriting',
                'validation_attribute' => 'kod',
                'below_content' => 'Har safar tizimga kirganda yoki muhim amallarni bajarganda autentifikator ilovasidagi 6 xonali kodni kiritishingiz kerak bo\'ladi.',
                'messages' => [
                    'invalid' => 'Kiritilgan kod noto\'g\'ri.',
                    'rate_limited' => 'Juda ko\'p urinish. Keyinroq qayta urinib ko\'ring.',
                ],
            ],
        ],
        'actions' => [
            'submit' => [
                'label' => 'Autentifikator ilovasini yoqish',
            ],
        ],
    ],
    'notifications' => [
        'enabled' => [
            'title' => 'Autentifikator ilovasi yoqildi',
        ],
    ],
];
