<?php

declare(strict_types=1);

use App\Support\VinValidator;
use Database\Factories\VehicleFactory;

describe('normalize', function (): void {
    it('bo\'shliq va tirelarni olib tashlaydi, katta harfga o\'tkazadi', function (string $input, string $expected): void {
        expect(VinValidator::normalize($input))->toBe($expected);
    })->with([
        'kichik harf' => ['1m8gdm9axkp042788', '1M8GDM9AXKP042788'],
        'chetdagi bo\'shliq' => ["  1M8GDM9AXKP042788 \n", '1M8GDM9AXKP042788'],
        'ichidagi bo\'shliq va tire' => ['1M8 GDM9-AXKP 042788', '1M8GDM9AXKP042788'],
    ]);
});

describe('isValid', function (): void {
    it('to\'g\'ri VIN ni qabul qiladi', function (string $vin): void {
        expect(VinValidator::isValid($vin))->toBeTrue();
    })->with([
        '1M8GDM9AXKP042788',
        'XWBJA69V9KA123456',
        '11111111111111111',
        'kichik harf bilan' => '1m8gdm9axkp042788',
        'bo\'shliq bilan' => ' 1M8 GDM9AXKP042788 ',
        // I, O, Q VIN'da bo'lmaydi — normalize ularni 1/0 ga aylantiradi, shuning uchun bular ham qabul qilinadi.
        'I harfi (→1)' => '1M8GDM9AIKP042788',
        'O harfi (→0)' => '1M8GDM9AOKP042788',
        'Q harfi (→0)' => '1M8GDM9AQKP042788',
    ]);

    it('noto\'g\'ri VIN ni rad etadi', function (string $vin): void {
        expect(VinValidator::isValid($vin))->toBeFalse();
    })->with([
        'bo\'sh' => '',
        '16 belgi' => '1M8GDM9AXKP04278',
        '18 belgi' => '1M8GDM9AXKP0427888',
        'Y harfli 16 belgi' => '1M8GDM9AYKP04278',
        'maxsus belgi' => '1M8GDM9A#KP042788',
        'kirill' => '1M8GDM9AХKP04278',
    ]);
});

describe('checkDigitMatches', function (): void {
    it('ISO 3779 nazorat belgisi to\'g\'ri bo\'lsa true', function (string $vin): void {
        expect(VinValidator::checkDigitMatches($vin))->toBeTrue();
    })->with([
        'X nazorat belgisi' => '1M8GDM9AXKP042788',
        'raqamli nazorat belgisi' => '11111111111111111',
        'kichik harf' => '1m8gdm9axkp042788',
    ]);

    it('nazorat belgisi mos kelmasa false (faqat ogohlantirish)', function (string $vin): void {
        expect(VinValidator::checkDigitMatches($vin))->toBeFalse();
    })->with([
        'demo VIN' => 'XWBJA69V9KA123456',
        'bitta belgi o\'zgargan' => '1M8GDM9AXKP042789',
        'noto\'g\'ri format' => '1M8GDM9AXKP04278',
    ]);

    it('factory yaratgan VIN lar nazoratdan o\'tadi', function (): void {
        foreach (range(1, 50) as $_) {
            $vin = VehicleFactory::makeVin();

            expect(VinValidator::isValid($vin))->toBeTrue()
                ->and(VinValidator::checkDigitMatches($vin))->toBeTrue();
        }
    });
});

it('nazorat belgisi faqat Shimoliy Amerika VIN\'larida (WMI 1–5) qo\'llanadi', function (string $vin, bool $applies): void {
    expect(VinValidator::checkDigitApplies($vin))->toBe($applies);
})->with([
    'AQSh (1…)' => ['1M8GDM9AXKP042788', true],
    'Kanada (2…)' => ['2HGES16575H591234', true],
    'AQSh (5…)' => ['5YJSA1DN5DFP14705', true],
    'O\'zbekiston (XWB…)' => ['XWBJA69V9KA123456', false],
    'Koreya (K…)' => ['KMHD35LE5DU012345', false],
    'Germaniya (W…)' => ['WVWZZZ1JZXW000001', false],
    'noto\'g\'ri VIN' => ['123', false],
]);

it('demo VIN (XWB…) uchun ogohlantirish chiqmaydi, NA VIN\'da nazorat belgisi xato bo\'lsa chiqadi', function (): void {
    expect(VinValidator::checkDigitWarning('XWBJA69V9KA123456'))->toBeFalse()
        ->and(VinValidator::checkDigitWarning('1M8GDM9AXKP042788'))->toBeFalse()
        ->and(VinValidator::checkDigitWarning('1M8GDM9A0KP042788'))->toBeTrue();
});

it('I, O, Q harflarini 1/0 ga aylantiradi (adashib yozilgan raqamlar)', function (): void {
    expect(VinValidator::normalize('xwbja69v9ka12345o'))->toBe('XWBJA69V9KA123450')
        ->and(VinValidator::normalize('XWBJA69V9KA1234Q6'))->toBe('XWBJA69V9KA123406')
        ->and(VinValidator::normalize('XWBJA69V9KA12345I'))->toBe('XWBJA69V9KA123451')
        ->and(VinValidator::isValid(VinValidator::normalize('xwbja69v9ka12345o')))->toBeTrue();
});
