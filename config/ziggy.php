<?php

declare(strict_types=1);

// Ziggy @routes faqat Inertia frontend ishlatadigan route'larni chiqaradi (filament.*, livewire va h.k. oshkor bo'lmaydi).
return [
    'only' => [
        'home', 'home.ru', 'locale.update', 'login', 'register', 'logout', 'garage',
        'vehicles.*', 'visits.*', 'grants.*', 'shares.*', 'transfers.*', 'notifications.*',
        'share.public', 'vehicle.qr', 'evidence.show',
    ],
];
