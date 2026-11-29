<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Widgets;

use App\Models\ServiceVisit;
use App\Models\Workshop;
use Filament\Facades\Filament;
use Filament\Widgets\ChartWidget;

/**
 * So'nggi 6 oydagi tashriflar soni.
 */
final class MonthlyVisitsChart extends ChartWidget
{
    protected static ?int $sort = 2;

    public function getHeading(): string
    {
        return __('Oylik tashriflar');
    }

    public function getDescription(): string
    {
        return __("So'nggi 6 oy");
    }

    protected ?string $maxHeight = '260px';

    private static function month(int $month): string
    {
        return match ($month) {
            1 => __('yan'),
            2 => __('fev'),
            3 => __('mar'),
            4 => __('apr'),
            5 => __('may'),
            6 => __('iyun'),
            7 => __('iyul'),
            8 => __('avg'),
            9 => __('sen'),
            10 => __('okt'),
            11 => __('noy'),
            default => __('dek'),
        };
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * Tashriflar soni butun son: o'q "0.2, 0.4…" kabi kasr belgilar ko'rsatmasin (yangi, bo'sh ustaxonada ayniqsa).
     *
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'suggestedMax' => 5,
                    'ticks' => ['precision' => 0],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        /** @var Workshop|null $workshop */
        $workshop = Filament::getTenant();

        $start = now()->startOfMonth()->subMonths(5);

        $counts = $workshop === null ? collect() : ServiceVisit::query()
            ->where('workshop_id', $workshop->getKey())
            ->where('visit_date', '>=', $start->toDateString())
            ->get(['visit_date'])
            ->countBy(static fn (ServiceVisit $v): string => $v->visit_date->format('Y-m'));

        $labels = [];
        $data = [];

        for ($i = 0; $i < 6; $i++) {
            $month = $start->copy()->addMonths($i);
            $labels[] = self::month($month->month).' '.$month->format('y');
            $data[] = (int) ($counts[$month->format('Y-m')] ?? 0);
        }

        return [
            'datasets' => [
                [
                    'label' => __('Tashriflar'),
                    'data' => $data,
                    'borderRadius' => 8,
                ],
            ],
            'labels' => $labels,
        ];
    }
}
