<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\TransferStatus;
use App\Models\OwnershipTransfer;
use App\Models\User;
use App\Models\Workshop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    /**
     * @var string
     */
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user === null ? null : static fn (): array => self::userPayload($user),
            ],
            'flash' => static fn (): array => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'share' => $request->session()->get('share'),
                'grant' => $request->session()->get('grant'),
            ],
            'pendingTransfers' => static fn (): int => $user === null ? 0 : self::pendingTransfersCount($user),
            'notifications' => static fn (): array => $user === null
                ? ['unread' => 0, 'items' => []]
                : self::notificationsPayload($user),
            'locale' => static fn (): string => app()->getLocale(),
            'locales' => static fn (): array => SetLocale::supported(),
            'translations' => static fn (): array => self::translations(app()->getLocale()),
            'localeUrls' => static fn (): array => self::localeUrls($request),
        ];
    }

    /**
     * @return array{public_id: string, name: string, phone: string, platform_role: string, workshops: list<array{slug: string, name: string, role: string}>}
     */
    private static function userPayload(User $user): array
    {
        $workshops = $user->workshops()
            ->wherePivot('active', true)
            ->orderBy('workshops.name')
            ->get(['workshops.id', 'workshops.slug', 'workshops.name'])
            ->map(static function (Workshop $workshop): array {
                /** @var object{role: mixed} $pivot */
                $pivot = $workshop->getRelation('pivot');
                $role = $pivot->role;

                return [
                    'slug' => (string) $workshop->slug,
                    'name' => (string) $workshop->name,
                    'role' => $role instanceof \BackedEnum ? (string) $role->value : (string) $role,
                ];
            })
            ->values()
            ->all();

        return [
            'public_id' => $user->public_id,
            'name' => $user->name,
            'phone' => $user->phone,
            'platform_role' => $user->platform_role->value,
            'workshops' => $workshops,
        ];
    }

    /**
     * FR-11: navbar qo'ng'irog'i — o'qilmaganlar soni va oxirgi 10 ta bildirishnoma.
     * Filament formatidagi (`title`/`body`/`actions[].url`) ham, eski oddiy massiv (`message`) yozuvlar ham o'qiladi.
     *
     * @return array{unread: int, items: list<array{id: string, title: string, body: string, url: string|null, color: string|null, created_at: string|null, read_at: string|null}>}
     */
    private static function notificationsPayload(User $user): array
    {
        $items = $user->notifications()
            ->latest()
            ->limit(10)
            ->get()
            ->map(static function (DatabaseNotification $notification): array {
                /** @var array<string, mixed> $data */
                $data = $notification->data;
                $url = $data['url'] ?? data_get($data, 'actions.0.url');

                return [
                    'id' => (string) $notification->getKey(),
                    'title' => (string) ($data['title'] ?? __('Bildirishnoma')),
                    'body' => (string) ($data['body'] ?? $data['message'] ?? ''),
                    'url' => is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $url : null,
                    'color' => isset($data['iconColor']) ? (string) $data['iconColor'] : null,
                    'created_at' => $notification->created_at?->toIso8601String(),
                    'read_at' => $notification->read_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();

        return [
            'unread' => $user->unreadNotifications()->count(),
            'items' => $items,
        ];
    }

    /**
     * Joriy tilning JSON lug'ati (`lang/{locale}.json`). Kalit — o'zbekcha matnning o'zi, shuning uchun `uz` deyarli bo'sh.
     *
     * @return array<string, string>
     */
    public static function translations(string $locale): array
    {
        /** @var array<string, array<string, string>> $cache */
        static $cache = [];

        if (! isset($cache[$locale])) {
            $path = lang_path($locale.'.json');
            $decoded = is_file($path) ? json_decode((string) file_get_contents($path), true) : [];
            $cache[$locale] = is_array($decoded) ? array_filter($decoded, 'is_string') : [];
        }

        return $cache[$locale];
    }

    /**
     * Joriy sahifaning til almashtirish havolalari: landing'da `/` va `/ru`, qolganida `?lang=`.
     *
     * @return array<string, string>
     */
    public static function localeUrls(Request $request): array
    {
        $urls = [];

        foreach (SetLocale::supported() as $locale) {
            if ($request->is('/') || $request->is('ru')) {
                $urls[$locale] = $locale === 'ru' ? '/ru' : '/';

                continue;
            }

            $query = $request->query();
            $query['lang'] = $locale;
            $urls[$locale] = '/'.ltrim($request->path(), '/').'?'.http_build_query($query);
        }

        return $urls;
    }

    private static function pendingTransfersCount(User $user): int
    {
        return OwnershipTransfer::query()
            ->where('status', TransferStatus::Initiated->value)
            ->where('expires_at', '>', now())
            ->where(static function (Builder $query) use ($user): void {
                $query->where('to_user_id', $user->getKey());

                // to_user_id'siz taklif faqat tasdiqlangan telefon egasiga (OwnershipTransfer::recipientIsTrusted).
                if ($user->phone_verified_at !== null) {
                    $query->orWhere('to_phone', $user->phone);
                }
            })
            ->count();
    }
}
