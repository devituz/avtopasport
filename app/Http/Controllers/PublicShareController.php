<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Sharing\ResolveShareLink;
use App\Models\ReportRequest;
use App\Support\Pricing;
use App\Support\ShareAccess;
use App\Enums\TrustLevel;
use App\Enums\VisitStatus;
use App\Http\Resources\VehiclePublicResource;
use App\Http\Resources\VisitResource;
use App\Models\ServiceVisit;
use App\Models\Vehicle;
use App\Support\Seo;
use App\Support\ShareOgImage;
use App\Support\TrustResult;
use App\Support\TrustScore;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Xaridor sahifasi (/s/{token}) va QR landing (/v/{vehicle}).
 * Biznes mantiq — ResolveShareLink ichida; bu yer faqat ko'rinish ma'lumotini yig'adi.
 */
final class PublicShareController extends Controller
{
    public function show(Request $request, string $token, ResolveShareLink $resolveShareLink): Response
    {
        try {
            $link = $resolveShareLink->handle($token);
        } catch (HttpException $e) {
            if ($e->getStatusCode() !== Response::HTTP_GONE) {
                throw $e; // 404 — standart sahifa
            }

            return $this->private(
                Inertia::render('Public/ShareGone')
                    ->withViewData(['meta' => Seo::sharePrivateFallback(Seo::requestLocale($request))])
                    ->toResponse($request),
                Response::HTTP_GONE,
            );
        }

        /** @var Vehicle $vehicle */
        $vehicle = $link->vehicle()->firstOrFail();

        // Pullik havola: narx > 0 bo'lsa, to'lamagan brauzer avval to'lov oynasini ko'radi.
        if (ShareAccess::locked($link, $request)) {
            return $this->private(Inertia::render('Public/SharePaywall', [
                'vehicle' => ['brand' => $vehicle->brand, 'model' => $vehicle->model, 'year' => $vehicle->year],
                'prices' => Pricing::all(),
                'hours' => Pricing::accessHours(),
                'paymeUrls' => [
                    'person' => Pricing::paymeUrl($link->public_id, Pricing::price(ReportRequest::TYPE_PREMIUM)),
                    'bank' => Pricing::paymeUrl($link->public_id, Pricing::price(ReportRequest::TYPE_BANK)),
                ],
                'clickUrls' => [
                    'person' => Pricing::clickUrl($link->public_id, Pricing::price(ReportRequest::TYPE_PREMIUM)),
                    'bank' => Pricing::clickUrl($link->public_id, Pricing::price(ReportRequest::TYPE_BANK)),
                ],
                'action' => route('share.unlock', ['token' => $token], absolute: false),
            ])->toResponse($request));
        }

        [$visits, $summary] = self::report($vehicle);

        return $this->private(
            Inertia::render('Public/Share', [
                'vehicle' => (new VehiclePublicResource($vehicle))->resolve($request),
                'visits' => VisitResource::listFor($visits, VisitResource::VARIANT_PUBLIC, $request),
                'summary' => $summary,
                'chart' => $visits
                    ->sortBy([['visit_date', 'asc'], ['id', 'asc']])
                    ->map(static fn (ServiceVisit $v): array => [
                        'date' => $v->visit_date->toDateString(),
                        'km' => $v->odometer_km,
                        'anomaly' => (bool) $v->odometer_anomaly,
                    ])
                    ->values()
                    ->all(),
                'share' => [
                    'expires_at' => $link->expires_at->toIso8601String(),
                ],
                'generated_at' => now()->toIso8601String(),
            ])->withViewData(['meta' => self::shareMeta($request, $token, $vehicle, $summary)])->toResponse($request),
        );
    }

    /**
     * Xaridorga ko'rinadigan tashriflar (tasdiqlangan + nizoli) va umumiy xulosa — sahifa va OG rasm uchun bitta manba.
     *
     * @return array{0: \Illuminate\Database\Eloquent\Collection<int, ServiceVisit>, 1: array<string, mixed>}
     */
    public static function report(Vehicle $vehicle): array
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, ServiceVisit> $visits */
        $visits = $vehicle->visits()
            ->whereIn('status', [VisitStatus::Confirmed->value, VisitStatus::Disputed->value])
            ->with(VisitResource::RELATIONS)
            ->orderByDesc('visit_date')
            ->orderByDesc('id')
            ->get();

        /** @var Collection<int, TrustResult> $trust */
        $trust = $visits->mapWithKeys(static fn (ServiceVisit $v): array => [$v->id => TrustScore::for($v)]);

        return [$visits, self::summary($visits, $trust)];
    }

    /**
     * Havola oldindan ko'rinishi (Telegram, WhatsApp…) uchun qisqa raqamlar. Shaxsiy ma'lumot yo'q.
     *
     * @param  array<string, mixed>  $summary
     * @return array{visits_count: int, last_km: int|null, warnings: int, trust_level: string|null}
     */
    public static function previewStats(array $summary): array
    {
        $lastKm = $summary['last_km'] ?? null;
        $level = data_get($summary, 'trust.level');

        return [
            'visits_count' => (int) ($summary['visits_count'] ?? 0),
            'last_km' => is_numeric($lastKm) ? (int) $lastKm : null,
            'warnings' => (int) ($summary['anomalies'] ?? 0)
                + (int) ($summary['open_disputes'] ?? 0)
                + (int) ($summary['blocked_workshop_visits'] ?? 0),
            'trust_level' => is_string($level) ? $level : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private static function shareMeta(Request $request, string $token, Vehicle $vehicle, array $summary): array
    {
        $locale = Seo::requestLocale($request);
        $stats = self::previewStats($summary);
        $query = ['v' => substr(ShareOgImage::cacheKey($vehicle, $stats, $locale), 0, 10)];

        if ($locale !== Seo::DEFAULT_LOCALE) {
            $query['lang'] = $locale;
        }

        $imageUrl = Route::has('share.og')
            ? Seo::absolute(route('share.og', ['token' => $token, ...$query], absolute: false))
            : Seo::staticImage($locale)['url'];

        return Seo::share(
            ['brand' => $vehicle->brand, 'model' => $vehicle->model, 'year' => $vehicle->year],
            $stats,
            $locale,
            $imageUrl,
        );
    }

    /**
     * QR stiker landing: QR o'zi tarixni ochmaydi (FR-2.6) — faqat marka/model va yo'riqnoma.
     */
    public function qr(Request $request, Vehicle $vehicle): Response
    {
        $user = $request->user();
        $ownerUrl = null;

        if ($user !== null && Gate::forUser($user)->allows('manage', $vehicle) && Route::has('vehicles.show')) {
            $ownerUrl = route('vehicles.show', ['vehicle' => $vehicle->public_id], absolute: false);
        }

        return $this->private(
            Inertia::render('Public/VehicleQr', [
                'vehicle' => [
                    'public_id' => $vehicle->public_id,
                    'brand' => $vehicle->brand,
                    'model' => $vehicle->model,
                    'year' => $vehicle->year,
                ],
                'owner_url' => $ownerUrl,
            ])->toResponse($request),
        );
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, ServiceVisit>  $visits
     * @param  Collection<int, TrustResult>  $trust
     * @return array<string, mixed>
     */
    private static function summary(\Illuminate\Database\Eloquent\Collection $visits, Collection $trust): array
    {
        $latest = $visits->first();
        $first = $visits->last();

        $anomalies = $visits->filter(static fn (ServiceVisit $v): bool => (bool) $v->odometer_anomaly)->count();
        $openDisputes = $trust->filter(static fn (TrustResult $t): bool => in_array('open_dispute', $t->flags, true))->count();
        $blocked = $trust->filter(static fn (TrustResult $t): bool => in_array('workshop_blocked', $t->flags, true))->count();
        $late = $visits->filter(static fn (ServiceVisit $v): bool => (bool) $v->entered_late)->count();
        $corrected = $trust->filter(static fn (TrustResult $t): bool => in_array('corrected', $t->flags, true))->count();

        $levels = [
            TrustLevel::High->value => 0,
            TrustLevel::Medium->value => 0,
            TrustLevel::Low->value => 0,
        ];

        foreach ($trust as $result) {
            $levels[$result->level->value]++;
        }

        $average = $trust->isEmpty() ? 0 : (int) round($trust->avg(static fn (TrustResult $t): int => $t->score));
        $overall = $trust->isEmpty()
            ? null
            : TrustScore::levelFor($average, $anomalies > 0 || $openDisputes > 0 || $blocked > 0);

        $verifiedWorkshopVisits = $trust->reject(
            static fn (TrustResult $t): bool => in_array('workshop_unverified', $t->flags, true),
        )->count();

        return [
            'visits_count' => $visits->count(),
            'workshops_count' => $visits->pluck('workshop_id')->unique()->count(),
            'verified_workshop_visits' => $verifiedWorkshopVisits,
            'first_visit_date' => $first?->visit_date->toDateString(),
            'last_visit_date' => $latest?->visit_date->toDateString(),
            'last_km' => $latest?->odometer_km,
            'max_km' => $visits->isEmpty() ? null : (int) $visits->max('odometer_km'),
            'anomalies' => $anomalies,
            'open_disputes' => $openDisputes,
            'blocked_workshop_visits' => $blocked,
            'late_entries' => $late,
            'corrected' => $corrected,
            'trust' => [
                'average' => $trust->isEmpty() ? null : $average,
                'level' => $overall?->value,
                'level_label' => $overall?->label(),
                'counts' => $levels,
            ],
        ];
    }

    /**
     * Ommaviy sahifa: indekslanmasin, keshlanmasin, token Referer orqali tashqariga chiqmasin.
     */
    private function private(Response $response, ?int $status = null): Response
    {
        if ($status !== null) {
            $response->setStatusCode($status);
        }

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
