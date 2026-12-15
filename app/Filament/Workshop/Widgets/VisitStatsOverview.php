<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Widgets;

use App\Enums\DisputeStatus;
use App\Enums\VisitStatus;
use App\Filament\Workshop\Resources\Disputes\DisputeResource;
use App\Filament\Workshop\Resources\ServiceVisits\ServiceVisitResource;
use App\Models\Dispute;
use App\Models\ServiceVisit;
use App\Models\Workshop;
use App\Models\WorkshopContactClick;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;

/**
 * Ustaxona dashboard: bugungi va oylik tashriflar, tasdiq kutayotganlar, ochiq nizolar (TZ FR-11).
 */
final class VisitStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '30s';

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        /** @var Workshop|null $workshop */
        $workshop = Filament::getTenant();

        if ($workshop === null) {
            return [];
        }

        $visits = static fn () => ServiceVisit::query()->where('workshop_id', $workshop->getKey());

        $today = $visits()->whereDate('visit_date', today())->count();
        $month = $visits()->whereBetween('visit_date', [now()->startOfMonth()->toDateString(), today()->toDateString()])->count();
        $pending = $visits()->where('status', VisitStatus::Submitted->value)->count();
        $drafts = $visits()->where('status', VisitStatus::Draft->value)->count();
        $disputes = Dispute::query()
            ->whereIn('status', [DisputeStatus::Open->value, DisputeStatus::WorkshopResponded->value])
            ->whereHas('visit', static fn ($q) => $q->where('workshop_id', $workshop->getKey()))
            ->count();

        $trend = $this->dailyTrend($workshop);

        // «Burilish» (T027): tarixdan servisga qo'ng'iroq / xarita bosilishi — «yozuv mijoz olib keladi» o'lchovi.
        $clicks = WorkshopContactClick::query()
            ->where('workshop_id', $workshop->getKey())
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('channel, count(*) as total')
            ->groupBy('channel')
            ->pluck('total', 'channel');
        $calls = (int) ($clicks['call'] ?? 0);
        $maps = (int) ($clicks['map'] ?? 0);

        return [
            Stat::make(__('Saytdan kelgan mijozlar'), (string) ($calls + $maps))
                ->description(__('Oxirgi 30 kun: :calls ta qo‘ng‘iroq, :maps ta xarita', ['calls' => $calls, 'maps' => $maps]))
                ->descriptionIcon('heroicon-o-phone-arrow-down-left')
                ->color($calls + $maps > 0 ? 'success' : 'gray')
                ->icon('heroicon-o-megaphone')
                ->extraAttributes(['title' => __('Har bir yozuvingiz — bepul reklama')]),
            Stat::make(__('Bugungi tashriflar'), number_format($today, 0, '.', ' '))
                ->description(__('Shu oyda: :count', ['count' => number_format($month, 0, '.', ' ')]))
                ->descriptionIcon('heroicon-o-calendar-days')
                ->chart($trend)
                ->color('success')
                ->icon('heroicon-o-wrench-screwdriver'),
            Stat::make(__('Tasdiq kutayotganlar'), (string) $pending)
                ->description(__('Qoralamalar: :count', ['count' => $drafts]))
                ->descriptionIcon('heroicon-o-clock')
                ->color($pending > 0 ? 'warning' : 'gray')
                ->icon('heroicon-o-inbox-stack')
                ->url(ServiceVisitResource::getUrl('index', ['filters' => ['status' => ['value' => VisitStatus::Submitted->value]]])),
            Stat::make(__('Ochiq nizolar'), (string) $disputes)
                ->description($disputes > 0 ? __('Javob yozing') : __("Nizo yo'q"))
                ->descriptionIcon($disputes > 0 ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
                ->color($disputes > 0 ? 'danger' : 'success')
                ->icon('heroicon-o-scale')
                ->url(DisputeResource::getUrl('index')),
        ];
    }

    /**
     * So'nggi 14 kundagi kunlik tashriflar soni (sparkline uchun).
     *
     * @return list<float>
     */
    private function dailyTrend(Workshop $workshop): array
    {
        $from = today()->subDays(13);

        /** @var array<string, int> $counts */
        $counts = ServiceVisit::query()
            ->where('workshop_id', $workshop->getKey())
            ->where('visit_date', '>=', $from->toDateString())
            ->get(['visit_date'])
            ->countBy(static fn (ServiceVisit $v): string => $v->visit_date->toDateString())
            ->all();

        $series = [];
        for ($day = $from->copy(); $day->lte(today()); $day = $day->copy()->addDay()) {
            /** @var Carbon $day */
            $series[] = (float) ($counts[$day->toDateString()] ?? 0);
        }

        return $series;
    }
}
