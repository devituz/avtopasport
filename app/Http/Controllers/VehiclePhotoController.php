<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Support\VehiclePhoto;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mashina rasmini beradi — faqat imzolangan vaqtinchalik URL bilan (VehiclePhoto::urls).
 * URL'larni server ko'rish huquqi bor sahifalarda yasaydi: garaj (egasi), ustaxona paneli (ruxsatli usta),
 * admin panel (moderator), xaridor havolasi. Imzo yo'q / eskirgan → 403; rasm almashgan (eski `v`) → 404.
 */
final class VehiclePhotoController extends Controller
{
    public function show(Request $request, Vehicle $vehicle, string $variant): Response
    {
        if (! $request->hasValidSignature()) {
            abort(Response::HTTP_FORBIDDEN, __('Rasm havolasining muddati tugagan. Sahifani yangilang.'));
        }

        $path = VehiclePhoto::pathFor($vehicle, $variant);

        if ($path === null || (string) $request->query('v') !== VehiclePhoto::version($vehicle)) {
            abort(Response::HTTP_NOT_FOUND, __('Rasm topilmadi.'));
        }

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk(VehiclePhoto::DISK);

        if (! $disk->exists($path)) {
            abort(Response::HTTP_NOT_FOUND, __('Rasm topilmadi.'));
        }

        $response = $disk->response($path, 'mashina-'.strtolower($vehicle->public_id).'-'.$variant.'.webp', [
            'Content-Type' => 'image/webp',
        ], 'inline');

        $response->headers->set('Cache-Control', 'private, max-age=3600');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
