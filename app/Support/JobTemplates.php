<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ServiceAction as A;
use App\Enums\ServiceCategory as C;

/**
 * Tayyor ish shablonlari: usta ishni tanlaydi — kategoriya, harakat, tavsif va qism nomi o'zi to'ladi.
 * Qidiruv xatoga chidamli: lotin/kirill, apostrofsiz, ruscha va so'zlashuv nomlari (maslo, kolodka, GRM...),
 * mos kelmasa ham eng yaqinlari qaytadi.
 */
final class JobTemplates
{
    /**
     * key => [kategoriya, harakat, nom (uz), nom (ru), qism nomi|null, qo'shimcha kalit so'zlar]
     *
     * @var array<string, array{0: C, 1: A, 2: string, 3: string, 4: ?string, 5: string}>
     */
    private const CATALOG = [
        // Motor moyi
        'oil_filter' => [C::EngineOil, A::Replaced, 'Motor moyi va moy filtri almashtirildi', 'Замена моторного масла и масляного фильтра', 'Motor moyi, moy filtri', 'maslo moy filtr то масло замена'],
        'oil_only' => [C::EngineOil, A::Replaced, 'Motor moyi almashtirildi', 'Замена моторного масла', 'Motor moyi', 'maslo moy масло'],
        'oil_topup' => [C::EngineOil, A::Installed, 'Motor moyi qo‘shildi (to‘ldirildi)', 'Долив моторного масла', 'Motor moyi', 'maslo dolit doliv долив'],
        'oil_leak' => [C::EngineOil, A::Repaired, 'Moy oqishi bartaraf etildi (salnik/prokladka)', 'Устранение течи масла (сальник/прокладка)', 'Salnik, prokladka', 'tech techi oqish salnik prokladka течь'],

        // Filtrlar
        'air_filter' => [C::Engine, A::Replaced, 'Havo filtri almashtirildi', 'Замена воздушного фильтра', 'Havo filtri', 'vozdushniy filtr havo воздушный'],
        'cabin_filter' => [C::Ac, A::Replaced, 'Salon filtri almashtirildi', 'Замена салонного фильтра', 'Salon filtri', 'salonniy filtr салонный'],
        'fuel_filter' => [C::Fuel, A::Replaced, 'Yoqilg‘i filtri almashtirildi', 'Замена топливного фильтра', 'Yoqilg‘i filtri', 'toplivniy filtr benzin yoqilgi топливный'],
        'all_filters' => [C::EngineOil, A::Replaced, 'Moy, havo, salon va yoqilg‘i filtrlari almashtirildi', 'Замена всех фильтров (масло, воздух, салон, топливо)', 'Filtrlar to‘plami', 'filtrlar hammasi комплект фильтров'],

        // Dvigatel
        'spark_plugs' => [C::Engine, A::Replaced, 'Svechalar almashtirildi', 'Замена свечей зажигания', 'Svechalar', 'svecha svechi свечи zajiganie'],
        'ignition_coil' => [C::Engine, A::Replaced, 'O‘t oldirish g‘altagi almashtirildi', 'Замена катушки зажигания', 'O‘t oldirish g‘altagi', 'katushka zajiganiya катушка'],
        'timing_belt' => [C::Engine, A::Replaced, 'GRM tasmasi va roliklari almashtirildi', 'Замена ремня ГРМ и роликов', 'GRM tasmasi, roliklar', 'grm remen tasma rolik ремень грм'],
        'timing_chain' => [C::Engine, A::Replaced, 'GRM zanjiri almashtirildi', 'Замена цепи ГРМ', 'GRM zanjiri', 'grm sep zanjir цепь'],
        'drive_belt' => [C::Engine, A::Replaced, 'Generator (navesnoy) tasmasi almashtirildi', 'Замена приводного ремня', 'Tasma', 'remen generator navesnoy ремень'],
        'valve_cover_gasket' => [C::Engine, A::Replaced, 'Klapan qopqog‘i prokladkasi almashtirildi', 'Замена прокладки клапанной крышки', 'Prokladka', 'klapan kryshka prokladka клапанная'],
        'head_gasket' => [C::Engine, A::Replaced, 'Blok kallagi prokladkasi almashtirildi', 'Замена прокладки ГБЦ', 'GBTs prokladkasi', 'gbts golovka prokladka гбц'],
        'valve_adjust' => [C::Engine, A::Adjusted, 'Klapanlar sozlandi', 'Регулировка клапанов', null, 'klapan regulirovka клапаны'],
        'engine_mounts' => [C::Engine, A::Replaced, 'Dvigatel podushkalari almashtirildi', 'Замена подушек двигателя', 'Dvigatel podushkasi', 'podushka opora подушка'],
        'throttle_clean' => [C::Engine, A::Repaired, 'Drossel tozalandi', 'Чистка дроссельной заслонки', null, 'drossel chistka дроссель'],
        'engine_overhaul' => [C::Engine, A::Repaired, 'Dvigatel kapital ta’mirlandi', 'Капитальный ремонт двигателя', null, 'kapital kapremont motor капремонт'],

        // Sovutish
        'coolant' => [C::Cooling, A::Replaced, 'Antifriz almashtirildi', 'Замена антифриза', 'Antifriz', 'antifriz tosol sovutish антифриз'],
        'radiator' => [C::Cooling, A::Replaced, 'Radiator almashtirildi', 'Замена радиатора', 'Radiator', 'radiator радиатор'],
        'thermostat' => [C::Cooling, A::Replaced, 'Termostat almashtirildi', 'Замена термостата', 'Termostat', 'termostat термостат'],
        'water_pump' => [C::Cooling, A::Replaced, 'Suv nasosi (pompa) almashtirildi', 'Замена помпы', 'Pompa', 'pompa nasos помпа'],

        // Tormoz
        'front_pads' => [C::Brakes, A::Replaced, 'Old tormoz kolodkalari almashtirildi', 'Замена передних тормозных колодок', 'Old tormoz kolodkalari', 'kolodka oldi perednie колодки'],
        'rear_pads' => [C::Brakes, A::Replaced, 'Orqa tormoz kolodkalari almashtirildi', 'Замена задних тормозных колодок', 'Orqa tormoz kolodkalari', 'kolodka orqa zadnie колодки'],
        'brake_discs' => [C::Brakes, A::Replaced, 'Tormoz disklari almashtirildi', 'Замена тормозных дисков', 'Tormoz disklari', 'disk tormoz диски'],
        'brake_fluid' => [C::Brakes, A::Replaced, 'Tormoz suyuqligi almashtirildi', 'Замена тормозной жидкости', 'Tormoz suyuqligi', 'tormoznaya jidkost dot4 жидкость'],
        'handbrake' => [C::Brakes, A::Adjusted, 'Qo‘l tormozi sozlandi', 'Регулировка ручника', null, 'ruchnik qol tormoz ручник'],

        // Osma / rul
        'shock_front' => [C::Suspension, A::Replaced, 'Old amortizatorlar almashtirildi', 'Замена передних амортизаторов', 'Old amortizatorlar', 'amortizator stoyka амортизатор'],
        'shock_rear' => [C::Suspension, A::Replaced, 'Orqa amortizatorlar almashtirildi', 'Замена задних амортизаторов', 'Orqa amortizatorlar', 'amortizator orqa задние'],
        'ball_joint' => [C::Suspension, A::Replaced, 'Sharovoy opora almashtirildi', 'Замена шаровой опоры', 'Sharovoy opora', 'sharovoy sharovaya шаровая'],
        'stabilizer_links' => [C::Suspension, A::Replaced, 'Stabilizator tirgaklari (stoykalari) almashtirildi', 'Замена стоек стабилизатора', 'Stabilizator stoykasi', 'stabilizator stoyka стабилизатор'],
        'silent_blocks' => [C::Suspension, A::Replaced, 'Saylentbloklar almashtirildi', 'Замена сайлентблоков', 'Saylentbloklar', 'saylent silent blok сайлентблок'],
        'wheel_bearing' => [C::Suspension, A::Replaced, 'G‘ildirak podshipnigi almashtirildi', 'Замена ступичного подшипника', 'Stupitsa podshipnigi', 'podshipnik stupitsa подшипник'],
        'cv_joint' => [C::Transmission, A::Replaced, 'SHRUS (granata) almashtirildi', 'Замена ШРУСа (граната)', 'SHRUS', 'shrus granata шрус граната'],
        'tie_rod' => [C::Steering, A::Replaced, 'Rul uchligi (nakonechnik) almashtirildi', 'Замена рулевого наконечника', 'Rul nakonechnigi', 'nakonechnik rul тяга наконечник'],
        'steering_rack' => [C::Steering, A::Repaired, 'Rul reykasi ta’mirlandi', 'Ремонт рулевой рейки', 'Rul reykasi', 'reyka rulevaya рейка'],
        'power_steering_fluid' => [C::Steering, A::Replaced, 'Gidrouchaytirgich moyi almashtirildi', 'Замена жидкости ГУР', 'GUR moyi', 'gur gidrousilitel гур'],
        'alignment' => [C::Suspension, A::Adjusted, 'G‘ildiraklar razvali sozlandi', 'Развал-схождение', null, 'razval shojdenie развал'],

        // Transmissiya
        'gearbox_oil' => [C::Transmission, A::Replaced, 'Uzatmalar qutisi moyi almashtirildi', 'Замена масла в коробке передач', 'Uzatmalar qutisi moyi', 'korobka maslo kpp atf akpp коробка'],
        'clutch_kit' => [C::Transmission, A::Replaced, 'Ilashish (stseplenie) komplekti almashtirildi', 'Замена комплекта сцепления', 'Stseplenie komplekti', 'stseplenie sseplenie disk korzina сцепление'],
        'gearbox_repair' => [C::Transmission, A::Repaired, 'Uzatmalar qutisi ta’mirlandi', 'Ремонт коробки передач', null, 'korobka kpp akpp remont коробка ремонт'],

        // Elektrika
        'battery' => [C::Electrical, A::Replaced, 'Akkumulyator almashtirildi', 'Замена аккумулятора', 'Akkumulyator', 'akkumulyator akb аккумулятор'],
        'generator' => [C::Electrical, A::Repaired, 'Generator ta’mirlandi', 'Ремонт генератора', 'Generator', 'generator генератор'],
        'starter' => [C::Electrical, A::Repaired, 'Starter ta’mirlandi', 'Ремонт стартера', 'Starter', 'starter стартер'],
        'bulbs' => [C::Electrical, A::Replaced, 'Chiroq lampalari almashtirildi', 'Замена ламп', 'Lampalar', 'lampa fara chiroq лампы фары'],
        'wiring' => [C::Electrical, A::Repaired, 'Elektr simlari ta’mirlandi', 'Ремонт электропроводки', null, 'provodka sim elektrik проводка'],

        // Diagnostika / ko'rik
        'computer_diag' => [C::Diagnostics, A::Inspected, 'Kompyuter diagnostikasi o‘tkazildi', 'Компьютерная диагностика', null, 'diagnostika kompyuter skaner диагностика'],
        'suspension_diag' => [C::Diagnostics, A::Inspected, 'Osma (hodovoy) diagnostikasi', 'Диагностика ходовой', null, 'hodovoy diagnostika ходовая'],
        'pre_purchase' => [C::Inspection, A::Inspected, 'Sotib olishdan oldingi to‘liq ko‘rik', 'Осмотр перед покупкой', null, 'kopik korik pokupka осмотр покупка'],
        'scheduled_service' => [C::Inspection, A::Inspected, 'Rejali texnik xizmat (TO)', 'Плановое ТО', null, 'to texnik xizmat плановое'],

        // Konditsioner
        'ac_refill' => [C::Ac, A::Installed, 'Konditsionerga freon quyildi', 'Заправка кондиционера', 'Freon', 'freon konditsioner zapravka кондиционер фреон'],
        'ac_repair' => [C::Ac, A::Repaired, 'Konditsioner ta’mirlandi', 'Ремонт кондиционера', null, 'konditsioner remont кондиционер'],

        // Shinalar
        'tire_change' => [C::Tires, A::Replaced, 'Shinalar almashtirildi (mavsumiy)', 'Сезонная замена шин', 'Shinalar', 'shina balon pokrishka шиномонтаж'],
        'balancing' => [C::Tires, A::Adjusted, 'G‘ildiraklar balansirovka qilindi', 'Балансировка колёс', null, 'balansirovka балансировка'],
        'puncture' => [C::Tires, A::Repaired, 'Shina teshigi yamaldi', 'Ремонт прокола шины', null, 'prokol teshik vulkanizatsiya прокол'],

        // Yoqilg'i / chiqarish
        'injectors' => [C::Fuel, A::Repaired, 'Forsunkalar tozalandi', 'Чистка форсунок', 'Forsunkalar', 'forsunka injektor форсунки'],
        'fuel_pump' => [C::Fuel, A::Replaced, 'Benzonasos almashtirildi', 'Замена бензонасоса', 'Benzonasos', 'benzonasos nasos бензонасос'],
        'gas_system' => [C::Fuel, A::Inspected, 'Gaz (metan/propan) uskunasi tekshirildi', 'Проверка газового оборудования', null, 'gaz metan propan ballon газ'],
        'muffler' => [C::Exhaust, A::Repaired, 'Glushitel ta’mirlandi', 'Ремонт глушителя', 'Glushitel', 'glushitel глушитель'],
        'catalyst' => [C::Exhaust, A::Replaced, 'Katalizator almashtirildi', 'Замена катализатора', 'Katalizator', 'katalizator катализатор'],

        // Kuzov / bo'yoq / oyna
        'body_repair' => [C::Body, A::Repaired, 'Kuzov ta’mirlandi (rixtovka)', 'Кузовной ремонт', null, 'kuzov rixtovka вмятина кузов'],
        'paint_part' => [C::Paint, A::Repaired, 'Detal bo‘yaldi', 'Покраска детали', null, 'boyoq kraska pokraska покраска'],
        'polish' => [C::Paint, A::Repaired, 'Kuzov polirovka qilindi', 'Полировка кузова', null, 'polirovka полировка'],
        'windshield' => [C::Glass, A::Replaced, 'Old oyna almashtirildi', 'Замена лобового стекла', 'Old oyna', 'lobovoe steklo oyna стекло'],
        'wipers' => [C::Glass, A::Replaced, 'Dvorniklar almashtirildi', 'Замена дворников', 'Dvorniklar', 'dvornik дворники'],
    ];

    /**
     * Keyingi xizmat odatiy oralig'i: key => [km|null, oy|null]. Umumiy tavsiya; usta o'zgartira oladi.
     *
     * @var array<string, array{0: ?int, 1: ?int}>
     */
    private const NEXT_SERVICE = [
        'oil_filter' => [10_000, 6],
        'oil_only' => [10_000, 6],
        'air_filter' => [15_000, 12],
        'cabin_filter' => [15_000, 12],
        'fuel_filter' => [30_000, 24],
        'all_filters' => [10_000, 6],
        'spark_plugs' => [30_000, null],
        'timing_belt' => [60_000, 48],
        'drive_belt' => [60_000, null],
        'coolant' => [40_000, 24],
        'front_pads' => [30_000, null],
        'rear_pads' => [40_000, null],
        'brake_fluid' => [null, 24],
        'gearbox_oil' => [60_000, null],
        'power_steering_fluid' => [60_000, null],
        'alignment' => [15_000, 12],
        'battery' => [null, 48],
        'scheduled_service' => [10_000, 12],
        'ac_refill' => [null, 12],
        'tire_change' => [null, 6],
        'balancing' => [10_000, 6],
        'wipers' => [null, 12],
        'injectors' => [30_000, null],
    ];

    /** Eng yaqin natijalar soni. */
    private const LIMIT = 12;

    /**
     * @return array{category: string, action: string, description: string, part_name: ?string, next_service_km: ?int, next_service_months: ?int}|null
     */
    public static function get(string $key): ?array
    {
        $t = self::CATALOG[$key] ?? null;

        if ($t === null) {
            return null;
        }

        return [
            'category' => $t[0]->value,
            'action' => $t[1]->value,
            'description' => self::label($key),
            'part_name' => $t[4],
            'next_service_km' => self::NEXT_SERVICE[$key][0] ?? null,
            'next_service_months' => self::NEXT_SERVICE[$key][1] ?? null,
        ];
    }

    public static function label(string $key): string
    {
        $t = self::CATALOG[$key] ?? null;

        if ($t === null) {
            return '';
        }

        return app()->getLocale() === 'ru' ? $t[3] : $t[2];
    }

    /**
     * Hammasi (qidiruv bo'sh bo'lganda ko'rsatiladi).
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $out = [];
        foreach (array_keys(self::CATALOG) as $key) {
            $out[$key] = self::label($key);
        }

        return $out;
    }

    /**
     * Eng yaqin shablonlar: avval to'liq mos keladiganlar, keyin xatoli yozilganlar.
     * Hech narsa yaqin bo'lmasa ham eng yaqin 5 tasi qaytadi.
     *
     * @return array<string, string>
     */
    public static function search(?string $query): array
    {
        $q = self::normalize((string) $query);

        if ($q === '') {
            return array_slice(self::options(), 0, self::LIMIT, true);
        }

        $qWords = array_values(array_filter(explode(' ', $q), static fn (string $w): bool => $w !== ''));
        $scores = [];

        foreach (self::CATALOG as $key => $t) {
            $hay = self::normalize($t[2].' '.$t[3].' '.($t[4] ?? '').' '.$t[5].' '.$t[0]->label());
            $words = array_values(array_unique(array_filter(explode(' ', $hay), static fn (string $w): bool => $w !== '')));

            $score = 0.0;
            if (str_contains($hay, $q)) {
                $score += 2.0;
            }

            foreach ($qWords as $qw) {
                $best = 0.0;
                foreach ($words as $w) {
                    $best = max($best, self::wordScore($qw, $w));
                    if ($best >= 1.0) {
                        break;
                    }
                }
                $score += $best;
            }

            $scores[$key] = $score / (count($qWords) + 2);
        }

        arsort($scores);

        $good = array_filter($scores, static fn (float $s): bool => $s >= 0.3);
        $keys = array_keys($good !== [] ? array_slice($good, 0, self::LIMIT, true) : array_slice($scores, 0, 5, true));

        $out = [];
        foreach ($keys as $key) {
            $out[$key] = self::label($key);
        }

        return $out;
    }

    /**
     * Bitta so'z o'xshashligi 0..1: prefiks — yuqori, aks holda Levenshtein nisbati (xatoli yozuv uchun).
     */
    private static function wordScore(string $q, string $w): float
    {
        if ($q === $w) {
            return 1.0;
        }

        if (strlen($q) >= 2 && str_starts_with($w, $q)) {
            return 0.9;
        }

        if (strlen($q) >= 3 && str_contains($w, $q)) {
            return 0.75;
        }

        if (strlen($q) < 3) {
            return 0.0;
        }

        // Prefiks bo'yicha xato (masalan "kolotka" ~ "kolodka"), so'z uzunroq bo'lsa ham.
        $wCut = substr($w, 0, max(strlen($q), 1));
        $dist = min(levenshtein($q, $w), levenshtein($q, $wCut));
        $ratio = 1 - $dist / max(strlen($q), 1);

        return $ratio >= 0.6 ? $ratio * 0.8 : 0.0;
    }

    /**
     * Kichik harf, kirill → lotin, apostrof/belgilarsiz.
     */
    public static function normalize(string $s): string
    {
        $s = mb_strtolower($s);
        $s = strtr($s, [
            'ғ' => 'g', 'қ' => 'q', 'ҳ' => 'h', 'ў' => 'o',
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'yo', 'ж' => 'j',
            'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o',
            'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'x', 'ц' => 'ts',
            'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sh', 'ъ' => '', 'ы' => 'i', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
        ]);
        $s = (string) preg_replace("/[‘’'`ʼʻ]/u", '', $s);
        $s = (string) preg_replace('/[^a-z0-9]+/', ' ', $s);

        return trim($s);
    }
}
