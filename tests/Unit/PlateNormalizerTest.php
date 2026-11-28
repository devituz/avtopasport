<?php

declare(strict_types=1);

use App\Support\PlateNormalizer;
use App\Support\RetryAfter;

it('raqamni normallashtiradi: katta harf, bo\'shliq va chiziqchasiz', function (string $input, string $expected): void {
    expect(PlateNormalizer::normalize($input))->toBe($expected);
})->with([
    [' 01 a 123 bc ', '01A123BC'],
    ['01-A-123-BC', '01A123BC'],
    ['01 – 123 abc', '01123ABC'],
    // Kirill harf JIM TASHLANMAYDI — qoladi va format tekshiruvidan o'tmaydi.
    ['01-Ф-123', '01Ф123'],
]);

it('to\'g\'ri davlat raqamlarini qabul qiladi', function (string $plate): void {
    expect(PlateNormalizer::isValid(PlateNormalizer::normalize($plate)))->toBeTrue();
})->with([
    'jismoniy' => ['01 A 123 BC'],
    'yuridik' => ['01 123 ABC'],
    'diplomatik' => ['CMD 0012'],
    'eski format' => ['30Z 4821'],
    'xorijiy' => ['A123BC77'],
    '5 belgi' => ['AB123'],
    '10 belgi' => ['ABCDE12345'],
]);

it('noto\'g\'ri davlat raqamlarini rad etadi', function (string $plate): void {
    expect(PlateNormalizer::isValid(PlateNormalizer::normalize($plate)))->toBeFalse();
})->with([
    'kirill harf' => ['01-Ф-123'],
    'kirill A (lotin A ga o\'xshash)' => ['01А123ВС'],
    'faqat harf' => ['UNDEFINED'],
    'faqat raqam' => ['01123'],
    'faqat raqam, uzun' => ['0112345678'],
    'qisqa' => ['1A2B'],
    'uzun' => ['ABCDE123456'],
    'tinish belgisi' => ['01A123B!'],
    'bo\'sh' => [''],
]);

it('limit kutish vaqtini daqiqa/soniyada beradi', function (int $seconds, string $expected): void {
    expect(RetryAfter::human($seconds))->toBe($expected);
})->with([
    [1300, '22 daqiqadan'],
    [60, '1 daqiqadan'],
    [61, '2 daqiqadan'],
    [59, '59 soniyadan'],
    [0, '1 soniyadan'],
]);

it('limit xabari soniyalarni xom ko\'rinishda chiqarmaydi', function (): void {
    expect(RetryAfter::message(1300))->toBe("Juda ko'p urinish. 22 daqiqadan keyin qayta urinib ko'ring.");
});
