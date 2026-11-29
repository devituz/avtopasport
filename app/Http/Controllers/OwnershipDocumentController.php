<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Ownership\UploadOwnershipDocument;
use App\Models\Ownership;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Texpasport hujjatini moderatorga beradi (OwnershipPolicy::viewDocument).
 * S3 diskda — 10 daqiqalik temporaryUrl'ga redirect; lokal diskda — shu yerdan stream.
 */
final class OwnershipDocumentController extends Controller
{
    private const TEMPORARY_URL_MINUTES = 10;

    private const MIME = [
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'pdf' => 'application/pdf',
    ];

    public function show(Ownership $ownership): Response
    {
        Gate::authorize('viewDocument', $ownership);

        $path = (string) $ownership->verification_doc_path;
        $diskName = UploadOwnershipDocument::DISK;
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($diskName);

        if ($path === '' || ! $disk->exists($path)) {
            abort(Response::HTTP_NOT_FOUND, __('Hujjat topilmadi.'));
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = self::MIME[$ext] ?? 'application/octet-stream';
        $filename = sprintf('texpasport-%d.%s', $ownership->getKey(), $ext);

        if (config("filesystems.disks.{$diskName}.driver") !== 'local' && $disk->providesTemporaryUrls()) {
            $url = $disk->temporaryUrl($path, now()->addMinutes(self::TEMPORARY_URL_MINUTES), [
                'ResponseContentType' => $mime,
                'ResponseContentDisposition' => 'inline; filename="'.$filename.'"',
                'ResponseCacheControl' => 'private, no-store',
            ]);

            return $this->secure(redirect()->away($url));
        }

        return $this->secure($disk->response($path, $filename, ['Content-Type' => $mime], 'inline'));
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
