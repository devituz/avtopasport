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
use App\Support\SafeUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Dalil yuklash (FR-5.8): jpg/png/webp/pdf, ≤ 10 MB, tashrifga ≤ 10 ta.
 * MIME kontent bo'yicha aniqlanadi, rasm qayta kodlanadi (EXIF yo'qoladi), PDF o'zgarmaydi. SHA-256 saqlangan baytlardan.
 */
final class StoreEvidence
{
    public const DISK = 'evidence';

    public const MAX_BYTES = SafeUpload::MAX_BYTES;

    public const MAX_PER_VISIT = 10;

    public function handle(User $u, ServiceVisit $visit, UploadedFile $file, EvidenceType $type): ServiceEvidence
    {
        $upload = SafeUpload::from($file);
        $mime = $upload->mime;

        if ($type === EvidenceType::Photo && $upload->isPdf()) {
            throw new DomainException(__('Surat turi uchun rasm fayl yuklang.'));
        }

        $bytes = $upload->bytes;
        $sha256 = $upload->sha256;
        $storedPath = sprintf('visits/%s/%s.%s', $visit->public_id, Str::lower((string) Str::ulid()), $upload->extension);
        $disk = Storage::disk(self::DISK);

        try {
            return DB::transaction(static function () use ($u, $visit, $file, $type, $mime, $bytes, $sha256, $storedPath, $disk): ServiceEvidence {
                /** @var ServiceVisit $locked */
                $locked = ServiceVisit::query()->whereKey($visit->getKey())->lockForUpdate()->firstOrFail();

                if (! in_array($locked->status, [VisitStatus::Draft, VisitStatus::Submitted], true)) {
                    throw new DomainException(__("Tasdiqlangan tashrifga dalil qo'shib bo'lmaydi."));
                }

                if ($locked->evidence()->count() >= self::MAX_PER_VISIT) {
                    throw new DomainException(__('Bitta tashrifga 10 tadan ortiq fayl yuklab bo\'lmaydi.'));
                }

                if (! $disk->put($storedPath, $bytes)) {
                    throw new DomainException(__('Faylni saqlab bo\'lmadi.'));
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
}
