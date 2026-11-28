<?php

declare(strict_types=1);

use App\Support\PlateMasker;

it('davlat raqamini maskalaydi', function (?string $plate, ?string $expected): void {
    expect(PlateMasker::mask($plate))->toBe($expected);
})->with([
    'jismoniy shaxs' => ['01A123BC', '01 A *** BC'],
    'kichik harf va bo\'shliq' => ['01 a 123 bc', '01 A *** BC'],
    'tire bilan' => ['40-B-777-AA', '40 B *** AA'],
    'yuridik shaxs' => ['01123ABC', '01 *** ABC'],
    'yuridik, bo\'shliq bilan' => ['10 456 XYZ', '10 *** XYZ'],
    'noma\'lum format' => ['ABCD12345', 'AB *** 45'],
    'qisqa' => ['AB1', '***'],
    'null' => [null, null],
    'bo\'sh' => ['', null],
    'faqat bo\'shliq' => ['   ', null],
]);

it('maskalangan raqamda o\'rtadagi raqamlar ko\'rinmaydi', function (): void {
    $masked = (string) PlateMasker::mask('01A987BC');

    expect($masked)->not->toContain('987')
        ->and($masked)->toContain('***');
});

it('normalize raqamni katta harfga o\'tkazib, belgilarni olib tashlaydi', function (): void {
    expect(PlateMasker::normalize(' 01 a-123 bc '))->toBe('01A123BC');
});
