<?php

declare(strict_types=1);

namespace App\Actions\Evidence;

use App\Enums\EvidenceType;
use App\Enums\VisitStatus;
use App\Exceptions\DomainException;
use App\Models\ServiceEvidence;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Dalil yuklash (FR-5.8): jpg/png/webp/pdf, ≤ 10 MB, tashrifga ≤ 10 ta.
 * MIME kontent bo'yicha aniqlanadi, rasm qayta kodlanadi (EXIF yo'qoladi), PDF o'zgarmaydi. SHA-256 saqlangan baytlardan.
 */
final class StoreEvidence
{
    public const DISK = 'evidence';

    public const MAX_BYTES = 10 * 1024 * 1024;

    public const MAX_PER_VISIT = 10;

    /** @var array<string, string> mime => kengaytma */
    private const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function handle(User $u, ServiceVisit $visit, UploadedFile $file, EvidenceType $type): ServiceEvidence
    {
        if (! $file->isValid()) {
            throw new DomainException('Fayl yuklanmadi, qaytadan urinib ko\'ring.');
        }

        if ((int) $file->getSize() > self::MAX_BYTES) {
            throw new DomainException('Fayl hajmi 10 MB dan oshmasin.');
        }

        $path = (string) $file->getRealPath();
        $mime = $this->detectMime($path);

        if (! isset(self::ALLOWED[$mime])) {
            throw new DomainException('Faqat JPG, PNG, WEBP yoki PDF fayl yuklash mumkin.');
        }

        if ($type === EvidenceType::Photo && $mime === 'application/pdf') {
            throw new DomainException('Surat turi uchun rasm fayl yuklang.');
        }

        $bytes = $mime === 'application/pdf' ? $this->readPdf($path) : $this->reencodeImage($path, $mime);

        if (strlen($bytes) > self::MAX_BYTES) {
            throw new DomainException('Fayl hajmi 10 MB dan oshmasin.');
        }

        $sha256 = hash('sha256', $bytes);
        $storedPath = sprintf('visits/%s/%s.%s', $visit->public_id, Str::lower((string) Str::ulid()), self::ALLOWED[$mime]);
        $disk = Storage::disk(self::DISK);

        try {
            return DB::transaction(static function () use ($u, $visit, $file, $type, $mime, $bytes, $sha256, $storedPath, $disk): ServiceEvidence {
                /** @var ServiceVisit $locked */
                $locked = ServiceVisit::query()->whereKey($visit->getKey())->lockForUpdate()->firstOrFail();

                if (! in_array($locked->status, [VisitStatus::Draft, VisitStatus::Submitted], true)) {
                    throw new DomainException("Tasdiqlangan tashrifga dalil qo'shib bo'lmaydi.");
                }

                if ($locked->evidence()->count() >= self::MAX_PER_VISIT) {
                    throw new DomainException('Bitta tashrifga 10 tadan ortiq fayl yuklab bo\'lmaydi.');
                }

                if (! $disk->put($storedPath, $bytes)) {
                    throw new DomainException('Faylni saqlab bo\'lmadi.');
                }

                $evidence = ServiceEvidence::query()->create([
                    'service_visit_id' => $locked->getKey(),
                    'type' => $type,
                    'disk' => self::DISK,
                    'path' => $storedPath,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime' => $mime,
                    'size' => strlen($bytes),
                    'sha256' => $sha256,
                    'uploaded_by_user_id' => $u->getKey(),
                ]);

                AuditLogger::log('evidence.uploaded', $evidence, null, [
                    'service_visit_id' => $locked->getKey(),
                    'type' => $type,
                    'mime' => $mime,
                    'size' => strlen($bytes),
                    'sha256' => $sha256,
                ], $u);

                return $evidence;
            });
        } catch (Throwable $e) {
            $disk->delete($storedPath);

            throw $e;
        }
    }

    private function detectMime(string $path): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($path);

        return $mime === 'image/jpg' ? 'image/jpeg' : $mime;
    }

    private function readPdf(string $path): string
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
    private function reencodeImage(string $path, string $mime): string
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
