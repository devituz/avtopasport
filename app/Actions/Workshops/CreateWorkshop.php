<?php

declare(strict_types=1);

namespace App\Actions\Workshops;

use App\Enums\WorkshopRole;
use App\Enums\WorkshopStatus;
use App\Exceptions\DomainException;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopMember;
use App\Support\AuditLogger;
use App\Support\PhoneNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Ustaxona yaratish (FR-4.1): holati `pending`, yaratuvchi `admin`.
 */
final class CreateWorkshop
{
    /**
     * @param  array{name: string, stir: string, address: string, city: string, phone: string, lat?: float|string|null, lng?: float|string|null}  $data
     */
    public function handle(User $creator, array $data): Workshop
    {
        $name = trim((string) ($data['name'] ?? ''));
        $stir = (string) preg_replace('/\D+/', '', (string) ($data['stir'] ?? ''));

        if ($name === '') {
            throw new DomainException(__('Ustaxona nomini kiriting.'));
        }

        if (strlen($stir) !== 9) {
            throw new DomainException(__("STIR 9 ta raqamdan iborat bo'lishi kerak."));
        }

        foreach (['address' => __('Manzil'), 'city' => __('Shahar')] as $field => $label) {
            if (trim((string) ($data[$field] ?? '')) === '') {
                throw new DomainException(__(':field kiritilishi shart.', ['field' => $label]));
            }
        }

        try {
            $phone = PhoneNormalizer::normalize((string) ($data['phone'] ?? ''));
        } catch (InvalidArgumentException $e) {
            throw new DomainException($e->getMessage());
        }

        try {
            return DB::transaction(function () use ($creator, $data, $name, $stir, $phone): Workshop {
                if (Workshop::query()->where('stir', $stir)->exists()) {
                    throw new DomainException(__("Bu STIR bilan ustaxona allaqachon ro'yxatdan o'tgan."));
                }

                $workshop = Workshop::query()->create([
                    'name' => $name,
                    'slug' => $this->uniqueSlug($name),
                    'stir' => $stir,
                    'address' => trim((string) $data['address']),
                    'city' => trim((string) $data['city']),
                    'phone' => $phone,
                    'lat' => $data['lat'] ?? null,
                    'lng' => $data['lng'] ?? null,
                    'status' => WorkshopStatus::Pending,
                ]);

                $member = WorkshopMember::query()->create([
                    'workshop_id' => $workshop->getKey(),
                    'user_id' => $creator->getKey(),
                    'invited_phone' => $creator->phone,
                    'role' => WorkshopRole::Admin,
                    'active' => true,
                    'invited_by' => $creator->getKey(),
                    'joined_at' => now(),
                ]);

                AuditLogger::log('workshop.created', $workshop, null, [
                    'name' => $workshop->name,
                    'stir' => $stir,
                    'status' => $workshop->status,
                ], $creator);

                AuditLogger::log('workshop.member_added', $member, null, [
                    'workshop_id' => $workshop->getKey(),
                    'user_id' => $creator->getKey(),
                    'role' => WorkshopRole::Admin,
                ], $creator);

                return $workshop;
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainException(__("Bu STIR yoki nom bilan ustaxona allaqachon ro'yxatdan o'tgan."));
        }
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'ustaxona';
        }

        $slug = $base;
        $i = 2;

        while (Workshop::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
