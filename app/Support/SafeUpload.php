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
            throw new DomainException('Fayl yuklanmadi, qaytadan urinib ko\'ring.');
        }

        if ((int) $file->getSize() > self::MAX_BYTES) {
            throw new DomainException('Fayl hajmi 10 MB dan oshmasin.');
        }

        $path = (string) $file->getRealPath();
        $mime = self::detectMime($path);

        if (! isset(self::ALLOWED[$mime])) {
            throw new DomainException('Faqat JPG, PNG, WEBP yoki PDF fayl yuklash mumkin.');
        }

        $bytes = $mime === 'application/pdf' ? self::readPdf($path) : self::reencodeImage($path, $mime);

        if (strlen($bytes) > self::MAX_BYTES) {
            throw new DomainException('Fayl hajmi 10 MB dan oshmasin.');
        }

        return new self($bytes, $mime, self::ALLOWED[$mime], hash('sha256', $bytes));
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
            throw new DomainException('PDF fayl buzilgan.');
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
            throw new DomainException("Rasmni o'qib bo'lmadi. Fayl buzilgan bo'lishi mumkin.");
        }
    }
}
