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
                    'title' => (string) ($data['title'] ?? 'Bildirishnoma'),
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
