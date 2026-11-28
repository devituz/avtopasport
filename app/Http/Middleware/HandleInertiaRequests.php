<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\TransferStatus;
use App\Models\OwnershipTransfer;
use App\Models\User;
use App\Models\Workshop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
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
