<?php

declare(strict_types=1);

namespace App\Filament\Admin\Widgets;

use App\Enums\VisitStatus;
use App\Enums\WorkshopStatus;
use App\Filament\Admin\Resources\Disputes\DisputeResource;
use App\Filament\Admin\Resources\Ownerships\OwnershipResource;
use App\Filament\Admin\Resources\ServiceVisits\ServiceVisitResource;
use App\Filament\Admin\Resources\Vehicles\VehicleResource;
use App\Filament\Admin\Resources\Workshops\WorkshopResource;
use App\Models\ServiceVisit;
use App\Models\Vehicle;
use App\Models\Workshop;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

final class StatsOverview extends StatsOverviewWidget
{
    private const TREND_DAYS = 14;

    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '60s';

    protected function getHeading(): string
    {
        return __('Umumiy ko‘rinish');
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $vehicles = Vehicle::query()->count();
        $confirmed = ServiceVisit::query()->where('status', VisitStatus::Confirmed->value)->count();
        $anomalies = ServiceVisit::query()->where('odometer_anomaly', true)->count();
        $pendingWorkshops = Workshop::query()->where('status', WorkshopStatus::Pending->value)->count();
        $verifiedWorkshops = Workshop::query()->where('status', WorkshopStatus::Verified->value)->count();
        $pendingOwnerships = OwnershipResource::pendingQuery()->count();
        $openDisputes = DisputeResource::openQuery()->count();

        $visitTrend = $this->dailyCounts(ServiceVisit::query());
        $vehicleTrend = $this->dailyCounts(Vehicle::query());

        return [
            Stat::make(__('Mashinalar'), $this->format($vehicles))
                ->description(__('So‘nggi :days kunda +:count', ['days' => self::TREND_DAYS, 'count' => array_sum($vehicleTrend)]))
                ->descriptionIcon(Heroicon::OutlinedArrowTrendingUp)
                ->chart(array_map(floatval(...), $vehicleTrend))
                ->color('primary')
                ->icon(Heroicon::OutlinedTruck)
                ->url(VehicleResource::getUrl()),
            Stat::make(__('Tasdiqlangan tashriflar'), $this->format($confirmed))
                ->description(__('So‘nggi :days kunda +:count yozuv', ['days' => self::TREND_DAYS, 'count' => array_sum($visitTrend)]))
                ->descriptionIcon(Heroicon::OutlinedArrowTrendingUp)
                ->chart(array_map(floatval(...), $visitTrend))
                ->color('success')
                ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                ->url(ServiceVisitResource::getUrl()),
            Stat::make(__('Ustaxonalar'), $this->format($verifiedWorkshops))
                ->description($pendingWorkshops > 0 ? __(':count ta tasdiq kutmoqda', ['count' => $pendingWorkshops]) : __('Hammasi ko‘rib chiqilgan'))
                ->descriptionIcon($pendingWorkshops > 0 ? Heroicon::OutlinedClock : Heroicon::OutlinedCheckBadge)
                ->color($pendingWorkshops > 0 ? 'warning' : 'success')
                ->icon(Heroicon::OutlinedWrenchScrewdriver)
                ->url(WorkshopResource::getUrl()),
            Stat::make(__('Egalik da‘volari'), $this->format($pendingOwnerships))
                ->description($pendingOwnerships > 0 ? __('Tasdiq kutmoqda') : __('Navbat bo‘sh'))
                ->descriptionIcon(Heroicon::OutlinedIdentification)
                ->color($pendingOwnerships > 0 ? 'warning' : 'gray')
                ->icon(Heroicon::OutlinedIdentification)
                ->url(OwnershipResource::getUrl()),
            Stat::make(__('Ochiq nizolar'), $this->format($openDisputes))
                ->description($openDisputes > 0 ? __('Moderator qarori kerak') : __('Ochiq nizo yo‘q'))
                ->descriptionIcon(Heroicon::OutlinedScale)
                ->color($openDisputes > 0 ? 'danger' : 'success')
                ->icon(Heroicon::OutlinedScale)
                ->url(DisputeResource::getUrl()),
            Stat::make(__('Probeg anomaliyalari'), $this->format($anomalies))
                ->description(__('Kamaygan probeg bilan yozuvlar'))
                ->descriptionIcon(Heroicon::OutlinedExclamationTriangle)
                ->color($anomalies > 0 ? 'danger' : 'gray')
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->url(ServiceVisitResource::getUrl(parameters: [
                    'filters' => ['odometer_anomaly' => ['value' => '1']],
                ])),
        ];
    }

    /**
     * So'nggi N kun bo'yicha kunlik yaratilgan yozuvlar soni (DB'dan mustaqil, PHP'da guruhlanadi).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return list<int>
     */
    private function dailyCounts(Builder $query): array
    {
        $start = Carbon::today()->subDays(self::TREND_DAYS - 1);

        $byDay = $query
            ->where('created_at', '>=', $start)
            ->pluck('created_at')
            ->countBy(fn ($date): string => Carbon::parse($date)->toDateString());

        $series = [];

        for ($i = 0; $i < self::TREND_DAYS; $i++) {
            $series[] = (int) ($byDay[$start->copy()->addDays($i)->toDateString()] ?? 0);
        }

        return $series;
    }

    private function format(int $value): string
    {
        return number_format($value, 0, '.', ' ');
    }
}
