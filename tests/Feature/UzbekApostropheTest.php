<?php

declare(strict_types=1);

use App\Support\UzbekTranslator;

// O'zbekcha matnda tutuq belgisi hamma joyda bir xil — o‘/g‘ (jamoa sinovi: panelda "ro'yxatdan" va "ro‘yxatdan" aralash edi).

it('o\'zbekcha chiqish matni o‘/g‘ ga keltiriladi, ruscha kalit izlash buzilmaydi', function (): void {
    app()->setLocale('uz');
    expect(__("Ustaxonani ro'yxatdan o'tkazish"))->toBe('Ustaxonani ro‘yxatdan o‘tkazish')
        ->and(__('validation.required', ['attribute' => 'nomi']))->not->toContain("o'");

    app()->setLocale('ru');
    expect(__("Ustaxonani ro'yxatdan o'tkazish"))->toBe('Регистрация автосервиса');
});

it('faqat so\'z ichidagi tutuqqa tegadi, qo\'shtirnoqdagi iboraga emas', function (string $in, string $out): void {
    expect(UzbekTranslator::normalizeApostrophes($in))->toBe($out);
})->with([
    'ASCII' => ["bo'lmadi, g'ildirak", 'bo‘lmadi, g‘ildirak'],
    'okina (U+02BB)' => ['oʻzgartirish', 'o‘zgartirish'],
    'U+2019' => ['ko’rish', 'ko‘rish'],
    'qo\'shtirnoq' => ["'Pro' tarif", "'Pro' tarif"],
    'e\' (tutuq belgisi)' => ["e'tiroz, ta'mir", "e'tiroz, ta'mir"],
]);
