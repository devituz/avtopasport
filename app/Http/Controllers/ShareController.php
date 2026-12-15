<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Sharing\CreateShareLink;
use App\Actions\Sharing\RevokeShareLink;
use App\Http\Requests\StoreShareLinkRequest;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ShareController extends Controller
{
    /**
     * Aktiv havolalar ro'yxati (JSON). Sahifada xuddi shu ro'yxat VehicleShow prop'i orqali keladi.
     */
    public function index(Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('manage', $vehicle);

        return response()->json(['data' => self::activeLinks($vehicle)]);
    }

    public function store(StoreShareLinkRequest $request, Vehicle $vehicle, CreateShareLink $create): RedirectResponse
    {
        Gate::authorize('manage', $vehicle);

        /** @var User $user */
        $user = $request->user();
        $label = $request->validated('label');

        $days = $request->validated('days');
        $result = $create->handle($user, $vehicle, $days !== null ? (int) $days : null, is_string($label) ? $label : null);

        // To'liq URL faqat bir marta ko'rsatiladi (FR-7.2).
        return back()
            ->with('success', __('Havola yaratildi. Uni hozir nusxalab oling — keyin qayta ko\'rsatilmaydi.'))
            ->with('share', [
                'vehicle' => $vehicle->public_id,
                'public_id' => $result['link']->public_id,
                'url' => route('share.public', ['token' => $result['token']]),
                'label' => $result['link']->label,
                'expires_at' => $result['link']->expires_at->toIso8601String(),
            ]);
    }

    public function destroy(Request $request, ShareLink $share, RevokeShareLink $revoke): RedirectResponse
    {
        Gate::authorize('revoke', $share);

        /** @var User $user */
        $user = $request->user();
        $revoke->handle($user, $share);

        return back()->with('success', __('Havola bekor qilindi. Endi u orqali tarixni ko\'rib bo\'lmaydi.'));
    }

    /**
     * @return list<array{public_id: string, label: string|null, expires_at: string, view_count: int, last_viewed_at: string|null, created_at: string|null}>
     */
    public static function activeLinks(Vehicle $vehicle): array
    {
        return ShareLink::query()
            ->where('vehicle_id', $vehicle->getKey())
            ->active()
            ->latest('id')
            ->get()
            ->map(static fn (ShareLink $link): array => [
                'public_id' => $link->public_id,
                'label' => $link->label,
                'expires_at' => (string) self::iso($link->getAttribute('expires_at')),
                'view_count' => (int) $link->view_count,
                'last_viewed_at' => self::iso($link->getAttribute('last_viewed_at')),
                'created_at' => self::iso($link->getAttribute('created_at')),
            ])
            ->values()
            ->all();
    }

    private static function iso(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->toIso8601String() : null;
    }
}
