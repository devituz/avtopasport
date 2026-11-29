<?php

declare(strict_types=1);

namespace App\Actions\Vehicles;

use App\Exceptions\DomainException;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\AuditLogger;
use App\Support\SafeUpload;
use App\Support\VehiclePhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Egasi mashina rasmini qo'yadi yoki almashtiradi (VehiclePolicy::manage — joriy egasi).
 * SafeUpload::webp: jpg/png/webp ≤ 10 MB (MIME kontent bo'yicha), EXIF/GPS tozalanadi, yo'nalish to'g'rilanadi,
 * uzun tomoni ≤ 1600 px, WebP q82; qo'shimcha 480 px thumbnail. Eski fayllar tranzaksiyadan keyin o'chiriladi.
 * Rasm mashinaga tegishli — egalik topshirilganda ham qoladi.
 */
final class UpdateVehiclePhoto
{
    public function handle(User $owner, Vehicle $v, UploadedFile $file): Vehicle
    {
        $full = SafeUpload::webp($file, VehiclePhoto::FULL_MAX_SIDE, VehiclePhoto::QUALITY);
        $thumb = SafeUpload::webpFromBytes($full->bytes, VehiclePhoto::THUMB_MAX_SIDE, VehiclePhoto::QUALITY);

        $disk = Storage::disk(VehiclePhoto::DISK);
        $fullPath = VehiclePhoto::fullPath($v, Str::lower((string) Str::ulid()));
        $thumbPath = VehiclePhoto::thumbPathFor($fullPath);

        try {
            [$vehicle, $oldPath] = DB::transaction(static function () use ($owner, $v, $disk, $full, $thumb, $fullPath, $thumbPath): array {
                /** @var Vehicle $vehicle */
                $vehicle = Vehicle::query()->whereKey($v->getKey())->lockForUpdate()->firstOrFail();

                if (Gate::forUser($owner)->denies('manage', $vehicle)) {
                    throw new DomainException(__('Rasmni faqat mashinaning joriy egasi qo‘ya oladi.'));
                }

                $oldPath = $vehicle->photo_path;

                if (! $disk->put($fullPath, $full->bytes) || ! $disk->put($thumbPath, $thumb->bytes)) {
                    throw new DomainException(__('Rasmni saqlab bo‘lmadi.'));
                }

                $vehicle->forceFill(['photo_path' => $fullPath])->save();

                AuditLogger::log('vehicle.photo_updated', $vehicle, [
                    'photo' => $oldPath !== null,
                ], [
                    'photo' => true,
                    'size' => $full->size(),
                    'sha256' => $full->sha256,
                    'replaced' => $oldPath !== null,
                ], $owner);

                return [$vehicle, $oldPath];
            });
        } catch (Throwable $e) {
            $disk->delete([$fullPath, $thumbPath]);

            throw $e;
        }

        if (is_string($oldPath) && $oldPath !== '' && $oldPath !== $fullPath) {
            $disk->delete([$oldPath, VehiclePhoto::thumbPathFor($oldPath)]);
        }

        $v->setRawAttributes($vehicle->getAttributes(), true);

        return $vehicle;
    }
}
