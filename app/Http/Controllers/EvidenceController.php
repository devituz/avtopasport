<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ServiceEvidence;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dalil faylini beradi. Kirish ikki yo'l bilan:
 *  1) imzolangan vaqtinchalik URL (xaridor sahifasi — VisitResource public varianti);
 *  2) tizimga kirgan foydalanuvchi + ServiceEvidencePolicy::view.
 * S3 diskda — 10 daqiqalik temporaryUrl'ga redirect; lokal diskda — fayl shu yerdan stream qilinadi.
 */
final class EvidenceController extends Controller
{
    private const TEMPORARY_URL_MINUTES = 10;

    public function show(Request $request, ServiceEvidence $evidence): Response
    {
        $signed = $request->hasValidSignature();

        if (! $signed) {
            if ($request->user() === null) {
                abort(Response::HTTP_FORBIDDEN, __('Faylni ko‘rish uchun tizimga kiring yoki havolani yangilang.'));
            }

            Gate::authorize('view', $evidence);
        }

        $diskName = (string) $evidence->disk ?: 'evidence';
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($diskName);

        if (! $disk->exists($evidence->path)) {
            abort(Response::HTTP_NOT_FOUND, __('Fayl topilmadi.'));
        }

        $filename = $this->downloadName($evidence, $signed);

        if (config("filesystems.disks.{$diskName}.driver") !== 'local' && $disk->providesTemporaryUrls()) {
            $url = $disk->temporaryUrl($evidence->path, now()->addMinutes(self::TEMPORARY_URL_MINUTES), [
                'ResponseContentType' => $evidence->mime,
                'ResponseContentDisposition' => 'inline; filename="'.$filename.'"',
                'ResponseCacheControl' => 'private, no-store',
            ]);

            return $this->secure(redirect()->away($url));
        }

        return $this->secure($this->stream($disk, $evidence, $filename));
    }

    private function stream(Filesystem $disk, ServiceEvidence $evidence, string $filename): Response
    {
        /** @var FilesystemAdapter $disk */
        return $disk->response($evidence->path, $filename, [
            'Content-Type' => $evidence->mime,
        ], 'inline');
    }

    /**
     * Xaridorga asl fayl nomi berilmaydi (shaxsiy ma'lumot bo'lishi mumkin).
     */
    private function downloadName(ServiceEvidence $evidence, bool $public): string
    {
        $ext = strtolower(pathinfo($evidence->path, PATHINFO_EXTENSION));

        if ($public || (string) $evidence->original_name === '') {
            return 'dalil-'.strtolower((string) $evidence->public_id).($ext !== '' ? '.'.$ext : '');
        }

        return (string) preg_replace('/[^\pL\pN._ -]+/u', '_', $evidence->original_name);
    }

    private function secure(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
