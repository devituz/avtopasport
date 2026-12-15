<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\WorkshopStatus;
use App\Models\Workshop;
use App\Models\WorkshopContactClick;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Tarix sahifasida «Qo'ng'iroq qilish» / «Xaritada» bosilganini qayd etadi (204, javobsiz).
 * Havolaning o'zi (tel: / xarita) brauzerda ochiladi — bu faqat hisoblagich.
 */
final class WorkshopContactController extends Controller
{
    public function store(Request $request, Workshop $workshop): Response
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(WorkshopContactClick::CHANNELS)],
            'source' => ['required', Rule::in(WorkshopContactClick::SOURCES)],
        ]);

        if ($workshop->status === WorkshopStatus::Blocked) {
            return response()->noContent();
        }

        // IP saqlanmaydi: kunlik tuzli hash — faqat takroriy bosishni ajratish uchun.
        $hash = hash('sha256', implode('|', [(string) $request->ip(), (string) $request->userAgent(), now()->toDateString(), (string) config('app.key')]));

        $duplicate = WorkshopContactClick::query()
            ->where('workshop_id', $workshop->getKey())
            ->where('channel', $data['channel'])
            ->where('visitor_hash', $hash)
            ->where('created_at', '>=', now()->subMinutes(WorkshopContactClick::DEDUP_MINUTES))
            ->exists();

        if (! $duplicate) {
            WorkshopContactClick::query()->create([
                'workshop_id' => $workshop->getKey(),
                'channel' => $data['channel'],
                'source' => $data['source'],
                'visitor_hash' => $hash,
            ]);
        }

        return response()->noContent();
    }
}
