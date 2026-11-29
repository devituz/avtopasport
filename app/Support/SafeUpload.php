<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\DomainException;
use Illuminate\Http\UploadedFile;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Foydalanuvchi yuklagan faylni saqlashga tayyorlaydi (dalil, texpasport):
 * jpg/png/webp/pdf, ≤ 10 MB, MIME kontent bo'yicha aniqlanadi, rasm qayta kodlanadi
 * (EXIF/GPS yo'qoladi, yo'nalish qo'llanadi), PDF o'zgarmaydi.
 */
final readonly class SafeUpload
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** `webp()` uchun: GD rasmni xotirada ochadi (~4 bayt/piksel), 256 MB memory_limit ichida qolsin. */
    public const MAX_PIXELS = 40_000_000;

    /** @var array<string, string> mime => kengaytma */
    public const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    private function __construct(
        public string $bytes,
        public string $mime,
        public string $extension,
        public string $sha256,
    ) {}

    public static function from(UploadedFile $file): self
    {
        if (! $file->isValid()) {
            throw new DomainException(__('Fayl yuklanmadi, qaytadan urinib ko\'ring.'));
        }

        if ((int) $file->getSize() > self::MAX_BYTES) {
            throw new DomainException(__('Fayl hajmi 10 MB dan oshmasin.'));
        }

        $path = (string) $file->getRealPath();
        $mime = self::detectMime($path);

        if (! isset(self::ALLOWED[$mime])) {
            throw new DomainException(__('Faqat JPG, PNG, WEBP yoki PDF fayl yuklash mumkin.'));
        }

        $bytes = $mime === 'application/pdf' ? self::readPdf($path) : self::reencodeImage($path, $mime);

        if (strlen($bytes) > self::MAX_BYTES) {
            throw new DomainException(__('Fayl hajmi 10 MB dan oshmasin.'));
        }

        return new self($bytes, $mime, self::ALLOWED[$mime], hash('sha256', $bytes));
    }

    /**
     * Faqat rasm (jpg/png/webp, ≤ 10 MB, MIME kontent bo'yicha) → WebP: yo'nalish qo'llanadi, EXIF/GPS yo'qoladi,
     * uzun tomoni `$maxSide` dan oshsa kichraytiriladi (kattalashtirilmaydi). Mashina rasmi shuni ishlatadi.
     */
    public static function webp(UploadedFile $file, int $maxSide, int $quality = 82): self
    {
        if (! $file->isValid()) {
            throw new DomainException(__('Fayl yuklanmadi, qaytadan urinib ko\'ring.'));
        }

        if ((int) $file->getSize() > self::MAX_BYTES) {
            throw new DomainException(__('Fayl hajmi 10 MB dan oshmasin.'));
        }

        $path = (string) $file->getRealPath();
        $mime = self::detectMime($path);

        if (! isset(self::ALLOWED[$mime]) || $mime === 'application/pdf') {
            throw new DomainException(__('Faqat rasm yuklash mumkin: JPG, PNG yoki WEBP.'));
        }

        // Dekompressiya bombasiga qarshi: piksellar soni xotiraga sig'masa, dekodlashga ham urinmaymiz.
        $size = @getimagesize($path);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw new DomainException(__("Rasmni o'qib bo'lmadi. Fayl buzilgan bo'lishi mumkin."));
        }

        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            throw new DomainException(__('Rasm o‘lchami juda katta (40 megapikseldan oshmasin).'));
        }

        return self::toWebp((string) file_get_contents($path), $maxSide, $quality);
    }

    /**
     * Rasm baytlaridan (masalan, `webp()` natijasidan) kichikroq WebP nusxa — thumbnail uchun.
     */
    public static function webpFromBytes(string $bytes, int $maxSide, int $quality = 82): self
    {
        return self::toWebp($bytes, $maxSide, $quality);
    }

    private static function toWebp(string $bytes, int $maxSide, int $quality): self
    {
        try {
            $image = ImageManager::gd(autoOrientation: true, strip: true)->read($bytes);
            $image->scaleDown(width: $maxSide, height: $maxSide);
            $out = (string) $image->toWebp(quality: $quality, strip: true);
        } catch (Throwable) {
            throw new DomainException(__("Rasmni o'qib bo'lmadi. Fayl buzilgan bo'lishi mumkin."));
        }

        return new self($out, 'image/webp', 'webp', hash('sha256', $out));
    }

    public function isPdf(): bool
    {
        return $this->mime === 'application/pdf';
    }

    public function size(): int
    {
        return strlen($this->bytes);
    }

    private static function detectMime(string $path): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($path);

        return $mime === 'image/jpg' ? 'image/jpeg' : $mime;
    }

    private static function readPdf(string $path): string
    {
        $bytes = (string) file_get_contents($path);

        if (! str_starts_with($bytes, '%PDF-')) {
            throw new DomainException(__('PDF fayl buzilgan.'));
        }

        return $bytes;
    }

    /**
     * Rasmni GD orqali qayta kodlaydi: metama'lumot (EXIF, GPS) saqlanmaydi, yo'nalish (orientation) qo'llanadi.
     */
    private static function reencodeImage(string $path, string $mime): string
    {
        try {
            $manager = ImageManager::gd(autoOrientation: true, strip: true);
            $image = $manager->read($path);

            return (string) match ($mime) {
                'image/png' => $image->toPng(),
                'image/webp' => $image->toWebp(quality: 85),
                default => $image->toJpeg(quality: 85),
            };
        } catch (Throwable) {
            throw new DomainException(__("Rasmni o'qib bo'lmadi. Fayl buzilgan bo'lishi mumkin."));
        }
    }
}
