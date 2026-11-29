<?php

declare(strict_types=1);

namespace App\Actions\Ownership;

use App\Enums\OwnershipStatus;
use App\Exceptions\DomainException;
use App\Models\Ownership;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\SafeUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Egasi texpasport suratini yuklaydi (FR-3.3) — moderator shu hujjat asosida egalikni tasdiqlaydi.
 * Faqat `pending_verification` holatida; qayta yuklansa eski fayl almashtiriladi.
 * Fayl SafeUpload orqali tayyorlanadi (MIME kontent bo'yicha, rasm qayta kodlanadi — EXIF yo'qoladi).
 */
final class UploadOwnershipDocument
{
    public const DISK = 'evidence';

    public const DIRECTORY = 'ownership';

    public function handle(User $owner, Ownership $o, UploadedFile $file): Ownership
    {
        $upload = SafeUpload::from($file);
        $disk = Storage::disk(self::DISK);
        $storedPath = sprintf('%s/%d-%s.%s', self::DIRECTORY, $o->getKey(), Str::lower((string) Str::ulid()), $upload->extension);

        try {
            [$ownership, $oldPath] = DB::transaction(static function () use ($owner, $o, $upload, $disk, $storedPath): array {
                /** @var Ownership $ownership */
                $ownership = Ownership::query()->whereKey($o->getKey())->lockForUpdate()->firstOrFail();

                if ((int) $ownership->user_id !== (int) $owner->getKey()) {
                    throw new DomainException(__('Hujjatni faqat mashina egasi yuklay oladi.'));
                }

                if ($ownership->status !== OwnershipStatus::PendingVerification || $ownership->ended_at !== null) {
                    throw new DomainException($ownership->status === OwnershipStatus::Active
                        ? __('Egalik allaqachon tasdiqlangan — hujjat yuklash shart emas.')
                        : __('Hujjatni faqat tasdiq kutilayotgan egalik uchun yuklash mumkin.'));
                }

                $oldPath = $ownership->verification_doc_path;

                if (! $disk->put($storedPath, $upload->bytes)) {
                    throw new DomainException(__('Faylni saqlab bo\'lmadi.'));
                }

                $ownership->update(['verification_doc_path' => $storedPath]);

                AuditLogger::log('ownership.document_uploaded', $ownership, null, [
                    'vehicle_id' => $ownership->vehicle_id,
                    'mime' => $upload->mime,
                    'size' => $upload->size(),
                    'sha256' => $upload->sha256,
                    'replaced' => $oldPath !== null,
                ], $owner);

                return [$ownership, $oldPath];
            });
        } catch (Throwable $e) {
            $disk->delete($storedPath);

            throw $e;
        }

        if (is_string($oldPath) && $oldPath !== '' && $oldPath !== $storedPath) {
            $disk->delete($oldPath);
        }

        $o->setRawAttributes($ownership->getAttributes(), true);

        return $ownership;
    }
}
