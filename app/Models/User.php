<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PlatformRole;
use App\Enums\WorkshopRole;
use App\Models\Concerns\HasPublicId;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string $phone
 * @property PlatformRole $platform_role
 * @property string|null $locale
 */
final class User extends Authenticatable implements FilamentUser, HasLocalePreference, HasTenants
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasPublicId;
    use Notifiable;

    /** Interfeysning standart tili (kontrakt: uz). */
    public const DEFAULT_LOCALE = 'uz';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'phone',
        'phone_verified_at',
        'email',
        'password',
        'platform_role',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'platform_role' => 'user',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'platform_role' => PlatformRole::class,
        ];
    }

    /** @return HasMany<Ownership, $this> */
    public function ownerships(): HasMany
    {
        return $this->hasMany(Ownership::class);
    }

    /** @return HasMany<WorkshopMember, $this> */
    public function workshopMemberships(): HasMany
    {
        return $this->hasMany(WorkshopMember::class);
    }

    /** @return BelongsToMany<Workshop, $this> */
    public function workshops(): BelongsToMany
    {
        return $this->belongsToMany(Workshop::class, 'workshop_members')
            ->withPivot(['id', 'role', 'active', 'joined_at'])
            ->withTimestamps();
    }

    public function isSuperAdmin(): bool
    {
        return $this->platform_role === PlatformRole::SuperAdmin;
    }

    /**
     * Moderator yoki super admin.
     */
    public function isModerator(): bool
    {
        return in_array($this->platform_role, [PlatformRole::Moderator, PlatformRole::SuperAdmin], true);
    }

    /**
     * Foydalanuvchining ustaxonadagi aktiv roli (aktiv a'zolik bo'lmasa — null).
     */
    public function roleIn(Workshop $workshop): ?WorkshopRole
    {
        /** @var WorkshopMember|null $membership */
        $membership = $this->workshopMemberships()
            ->where('workshop_id', $workshop->getKey())
            ->where('active', true)
            ->first();

        return $membership?->role;
    }

    public function hasActiveWorkshopMembership(): bool
    {
        return $this->workshopMemberships()->where('active', true)->exists();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => $this->isModerator(),
            // FR-4.1: ustaxonasi yo'q foydalanuvchi ham /workshop/new (RegisterWorkshop) ga yetishi kerak.
            // Tenant'ga kirish canAccessTenant/getTenants bilan, amallar esa policy'lar bilan cheklanadi.
            'workshop' => true,
            default => false,
        };
    }

    /**
     * @return Collection<int, Workshop>
     */
    public function getTenants(Panel $panel): Collection
    {
        return $this->workshops()
            ->wherePivot('active', true)
            ->orderBy('workshops.name')
            ->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        if (! $tenant instanceof Workshop) {
            return false;
        }

        return $this->workshopMemberships()
            ->where('workshop_id', $tenant->getKey())
            ->where('active', true)
            ->exists();
    }

    /**
     * Bildirishnoma va boshqa oluvchiga yo'naltirilgan matnlar tili (Laravel NotificationSender shuni o'qiydi).
     */
    public function preferredLocale(): string
    {
        $locale = $this->locale;
        $supported = (array) config('app.locales', ['uz', 'ru']);

        // Tanlanmagan bo'lsa — standart til (uz). `app.locale` emas: App::setLocale() uni joriy so'rov tiliga o'zgartiradi.
        return is_string($locale) && in_array($locale, $supported, true) ? $locale : self::DEFAULT_LOCALE;
    }

    /**
     * `users.locale` qisman tanlangan (`select(...)`) yoki hali bazadan qayta o'qilmagan modelda ham xavfsiz o'qilsin:
     * `Model::shouldBeStrict` aks holda MissingAttributeException beradi (Livewire global qidiruv, factory'dan yaratilgan user).
     *
     * @return Attribute<string|null, string|null>
     */
    protected function locale(): Attribute
    {
        return Attribute::get(static fn (mixed $value): ?string => is_string($value) ? $value : null);
    }
}
