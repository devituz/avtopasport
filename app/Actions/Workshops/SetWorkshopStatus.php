<?php

declare(strict_types=1);

namespace App\Actions\Workshops;

use App\Enums\WorkshopRole;
use App\Enums\WorkshopStatus;
use App\Models\User;
use App\Models\Workshop;
use App\Notifications\WorkshopVerified;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Super admin ustaxona holatini o'zgartiradi (pending/verified/suspended/blocked).
 */
final class SetWorkshopStatus
{
    public function handle(User $admin, Workshop $w, WorkshopStatus $status): Workshop
    {
        return DB::transaction(static function () use ($admin, $w, $status): Workshop {
            /** @var Workshop $workshop */
            $workshop = Workshop::query()->whereKey($w->getKey())->lockForUpdate()->firstOrFail();
            $old = $workshop->status;

            if ($old === $status) {
                return $workshop;
            }

            $changes = ['status' => $status];

            if ($status === WorkshopStatus::Verified) {
                $changes['verified_at'] = now();
                $changes['verified_by'] = $admin->getKey();
            }

            $workshop->update($changes);

            AuditLogger::log('workshop.status_changed', $workshop, ['status' => $old], ['status' => $status], $admin);

            if ($status === WorkshopStatus::Verified) {
                $admins = $workshop->users()
                    ->wherePivot('active', true)
                    ->wherePivot('role', WorkshopRole::Admin->value)
                    ->get();

                Notification::send($admins, new WorkshopVerified($workshop));
            }

            $w->setRawAttributes($workshop->getAttributes(), true);

            return $workshop;
        });
    }
}
