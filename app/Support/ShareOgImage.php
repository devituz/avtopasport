<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Vehicle;
use GdImage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use RuntimeException;
use Throwable;

/**
 * Xaridor havolasi uchun dinamik OG rasm (1200×630 JPEG): marka/model/yil, tasdiqlangan xizmatlar soni,
 * oxirgi probeg, umumiy ishonch darajasi, AvtoPasport logosi; egasi yuklagan mashina rasmi bo'lsa — o'ngda.
 *
 * MAXFIYLIK: ega ismi/telefoni, davlat raqami, VIN, narx rasmga CHIQMAYDI — kirish ma'lumoti faqat shu maydonlar.
 * Natija diskda keshlanadi (kalit — kirish ma'lumotlarining xeshi): ma'lumot o'zgarsa kalit ham o'zgaradi.
 */
final class ShareOgImage
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    /** Dizayn o'zgarsa oshiriladi — eski kesh fayllari ishlatilmaydi. */
    public const VERSION = 1;

    private const CACHE_DIR = 'framework/cache/og';

    private const BG = '#020617';

    private const CARD = '#0f172a';

    private const CARD_BORDER = '#1e293b';

    private const TRUST_COLORS = [
        'high' => '#10b981',
        'medium' => '#f59e0b',
        'low' => '#ef4444',
    ];

    /**
     * @param  array{visits_count: int, last_km: int|null, warnings: int, trust_level: string|null}  $stats
     */
    public static function cacheKey(Vehicle $vehicle, array $stats, string $locale): string
    {
        return substr(hash('sha256', json_encode([
            self::VERSION,
            $locale,
            $vehicle->brand,
            $vehicle->model,
            $vehicle->year,
            VehiclePhoto::version($vehicle),
            $stats,
            parse_url(Seo::siteUrl(), PHP_URL_HOST),
        ], JSON_THROW_ON_ERROR)), 0, 32);
    }

    /**
     * JPEG baytlari (keshdan yoki yangi yasalgan).
     *
     * @param  array{visits_count: int, last_km: int|null, warnings: int, trust_level: string|null}  $stats
     */
    public static function render(Vehicle $vehicle, array $stats, string $locale): string
    {
        $key = self::cacheKey($vehicle, $stats, $locale);
        $path = storage_path(self::CACHE_DIR.'/'.$key.'.jpg');

        if (is_file($path)) {
            $cached = file_get_contents($path);

            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $bytes = self::draw($vehicle, $stats, $locale);

        try {
            File::ensureDirectoryExists(dirname($path));
            $tmp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
            file_put_contents($tmp, $bytes);
            rename($tmp, $path);
        } catch (Throwable $e) {
            Log::warning('OG rasm keshga yozilmadi', ['error' => $e->getMessage()]);
        }

        return $bytes;
    }

    /**
     * @param  array{visits_count: int, last_km: int|null, warnings: int, trust_level: string|null}  $stats
     */
    public static function draw(Vehicle $vehicle, array $stats, string $locale): string
    {
        $img = imagecreatetruecolor(self::WIDTH, self::HEIGHT);

        if ($img === false) {
            throw new RuntimeException('GD: rasm yaratilmadi.');
        }

        imagealphablending($img, true);
        imagesavealpha($img, false);
        imagefilledrectangle($img, 0, 0, self::WIDTH, self::HEIGHT, self::color($img, self::BG));

        // Yuqori chapda yumshoq yashil nur (brend rangi): konsentrik shaffof bo'lmagan doiralar — fon → yashil.
        for ($r = 560; $r > 0; $r -= 6) {
            $t = (1 - $r / 560) ** 1.6 * 0.30;
            imagefilledellipse($img, 60, 0, $r * 2, $r * 2, self::mix($img, self::BG, '#059669', $t));
        }
        imagefilledrectangle($img, 0, self::HEIGHT - 6, self::WIDTH, self::HEIGHT, self::color($img, '#059669'));

        $photo = self::photo($vehicle);
        $left = 72;
        $textRight = $photo !== null ? 712 : self::WIDTH - 72;
        $textWidth = $textRight - $left;

        // Logo + nom
        $logo = imagecreatefrompng(resource_path('og/logo-112.png'));
        if ($logo !== false) {
            imagecopyresampled($img, $logo, $left, 56, 0, 0, 56, 56, imagesx($logo), imagesy($logo));
        }
        self::text($img, 'AvtoPasport', $left + 74, 96, 28, 'SemiBold', '#ffffff');

        // Sarlavha: XIZMAT TARIXI / Chevrolet Cobalt / 2019
        self::text($img, mb_strtoupper(Seo::line('og.kicker', $locale)), $left, 182, 20, 'SemiBold', '#34d399');

        $name = trim(implode(' ', array_filter([(string) $vehicle->brand, (string) $vehicle->model])));
        $name = $name === '' ? Seo::line('share.vehicle_fallback', $locale) : $name;
        [$name, $size] = self::fit($name, $textWidth, 64, 40, 'Bold');
        self::text($img, $name, $left, 262, $size, 'Bold', '#ffffff');

        if ($vehicle->year !== null && $vehicle->year > 0) {
            self::text($img, (string) $vehicle->year, $left, 318, 36, 'SemiBold', '#cbd5e1');
        }

        // 3 ta ko'rsatkich
        $gap = 16;
        $cardW = (int) floor(($textWidth - 2 * $gap) / 3);
        $cardY = 372;
        $cardH = 150;
        $level = $stats['trust_level'];
        $trustColor = self::TRUST_COLORS[$level ?? ''] ?? '#64748b';

        $cards = [
            [Seo::number($stats['visits_count']), Seo::line('og.visits', $locale), '#ffffff'],
            [$stats['last_km'] === null ? '—' : Seo::number($stats['last_km']), Seo::line('og.last_km', $locale), '#ffffff'],
            [Seo::line('og.trust.'.($level ?? 'none'), $locale), Seo::line('og.trust', $locale), $trustColor],
        ];

        foreach ($cards as $i => [$value, $label, $color]) {
            $x = $left + $i * ($cardW + $gap);
            self::roundedRect($img, $x, $cardY, $cardW, $cardH, 20, self::CARD_BORDER);
            self::roundedRect($img, $x + 2, $cardY + 2, $cardW - 4, $cardH - 4, 18, self::CARD);

            $valueX = $x + 22;
            if ($i === 2) {
                imagefilledellipse($img, $x + 32, $cardY + 62, 18, 18, self::color($img, $color));
                $valueX = $x + 50;
            }
            [$value, $valueSize] = self::fit($value, $cardW - ($valueX - $x) - 16, 40, 22, 'Bold');
            self::text($img, $value, $valueX, $cardY + 62 + (int) round($valueSize * 0.36), $valueSize, 'Bold', $color);

            foreach (self::wrap($label, $cardW - 44, 17, 'Regular', 2) as $n => $line) {
                self::text($img, $line, $x + 22, $cardY + 108 + $n * 22, 17, 'Regular', '#94a3b8');
            }
        }

        $host = (string) parse_url(Seo::siteUrl(), PHP_URL_HOST);
        self::text($img, Seo::line('og.footer', $locale).'  ·  '.$host, $left, 580, 20, 'Regular', '#94a3b8');

        if ($photo !== null) {
            self::placePhoto($img, $photo, 752, 56, 376, 518, 28);
            imagedestroy($photo);
        }

        ob_start();
        imageinterlace($img, true);
        imagejpeg($img, null, 86);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    /**
     * Egasi yuklagan rasm (to'liq variant), 376×518 ga "cover" kesilgan. Yo'q yoki o'qilmasa — null.
     */
    private static function photo(Vehicle $vehicle): ?GdImage
    {
        $path = VehiclePhoto::pathFor($vehicle, 'full');

        if ($path === null) {
            return null;
        }

        try {
            $disk = Storage::disk(VehiclePhoto::DISK);

            if (! $disk->exists($path)) {
                return null;
            }

            $image = ImageManager::gd()->read((string) $disk->get($path))->cover(376, 518);
            $native = $image->core()->native();

            return $native instanceof GdImage ? $native : null;
        } catch (Throwable $e) {
            Log::warning('OG rasm: mashina rasmi o\'qilmadi', ['vehicle' => $vehicle->public_id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    private static function placePhoto(GdImage $img, GdImage $photo, int $x, int $y, int $w, int $h, int $radius): void
    {
        imagecopy($img, $photo, $x, $y, 0, 0, $w, $h);

        // Yumaloq burchaklar: burchak tashqarisini fon rangi bilan qoplash (fon shu joyda bir xil).
        $bg = self::color($img, self::BG);
        $corners = [[$x, $y, 1, 1], [$x + $w - 1, $y, -1, 1], [$x, $y + $h - 1, 1, -1], [$x + $w - 1, $y + $h - 1, -1, -1]];

        foreach ($corners as [$cx, $cy, $dx, $dy]) {
            for ($i = 0; $i < $radius; $i++) {
                for ($j = 0; $j < $radius; $j++) {
                    $distance = hypot($radius - $i - 0.5, $radius - $j - 0.5);
                    if ($distance > $radius) {
                        imagesetpixel($img, $cx + $dx * $i, $cy + $dy * $j, $bg);
                    } elseif ($distance > $radius - 1) {
                        // Silliq chet (antialias): fon bilan yarim aralashtirish.
                        imagesetpixel($img, $cx + $dx * $i, $cy + $dy * $j, self::color($img, self::BG, 64));
                    }
                }
            }
        }
    }

    private static function roundedRect(GdImage $img, int $x, int $y, int $w, int $h, int $r, string $hex): void
    {
        $c = self::color($img, $hex);
        imagefilledrectangle($img, $x + $r, $y, $x + $w - $r, $y + $h, $c);
        imagefilledrectangle($img, $x, $y + $r, $x + $w, $y + $h - $r, $c);
        imagefilledellipse($img, $x + $r, $y + $r, $r * 2, $r * 2, $c);
        imagefilledellipse($img, $x + $w - $r, $y + $r, $r * 2, $r * 2, $c);
        imagefilledellipse($img, $x + $r, $y + $h - $r, $r * 2, $r * 2, $c);
        imagefilledellipse($img, $x + $w - $r, $y + $h - $r, $r * 2, $r * 2, $c);
    }

    private static function text(GdImage $img, string $text, int $x, int $y, float $size, string $weight, string $hex): void
    {
        imagettftext($img, self::pt($size), 0, $x, $y, self::color($img, $hex), self::font($weight), $text);
    }

    /**
     * Matn kenglikka sig'guncha shriftni kichraytiradi; eng kichigida ham sig'masa — "…" bilan qisqartiradi.
     *
     * @return array{0: string, 1: int}
     */
    private static function fit(string $text, int $maxWidth, int $size, int $minSize, string $weight): array
    {
        while ($size > $minSize && self::width($text, $size, $weight) > $maxWidth) {
            $size -= 2;
        }

        if (self::width($text, $size, $weight) <= $maxWidth) {
            return [$text, $size];
        }

        while (mb_strlen($text) > 1 && self::width($text.'…', $size, $weight) > $maxWidth) {
            $text = mb_substr($text, 0, -1);
        }

        return [rtrim($text).'…', $size];
    }

    /**
     * @return list<string>
     */
    private static function wrap(string $text, int $maxWidth, int $size, string $weight, int $maxLines): array
    {
        $lines = [];
        $current = '';

        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;

            if ($current !== '' && self::width($candidate, $size, $weight) > $maxWidth) {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $candidate;
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return array_slice($lines, 0, $maxLines);
    }

    private static function width(string $text, float $size, string $weight): int
    {
        $box = imagettfbbox(self::pt($size), 0, self::font($weight), $text);

        return $box === false ? 0 : (int) abs($box[2] - $box[0]);
    }

    /** GD o'lchamni punktda oladi (96 dpi): px → pt. */
    private static function pt(float $px): float
    {
        return $px * 0.75;
    }

    private static function font(string $weight): string
    {
        return resource_path('og/Inter-'.$weight.'.ttf');
    }

    private static function mix(GdImage $img, string $from, string $to, float $t): int
    {
        [$a, $b] = [self::rgb($from), self::rgb($to)];
        $c = array_map(static fn (int $x, int $y): int => (int) round($x + ($y - $x) * $t), $a, $b);

        return self::color($img, sprintf('#%02x%02x%02x', ...$c));
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    private static function color(GdImage $img, string $hex, int $alpha = 0): int
    {
        $hex = ltrim($hex, '#');
        $color = imagecolorallocatealpha(
            $img,
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
            $alpha,
        );

        return $color === false ? 0 : $color;
    }
}
