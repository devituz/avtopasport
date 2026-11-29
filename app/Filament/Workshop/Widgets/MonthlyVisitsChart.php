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

    protected ?string $heading = 'Oylik tashriflar';

    protected ?string $description = "So'nggi 6 oy";

    protected ?string $maxHeight = '260px';

    private const MONTHS = ['yan', 'fev', 'mar', 'apr', 'may', 'iyun', 'iyul', 'avg', 'sen', 'okt', 'noy', 'dek'];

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
            $labels[] = self::MONTHS[$month->month - 1].' '.$month->format('y');
            $data[] = (int) ($counts[$month->format('Y-m')] ?? 0);
        }

        return [
            'datasets' => [
                [
                    'label' => 'Tashriflar',
                    'data' => $data,
                    'borderRadius' => 8,
                ],
            ],
            'labels' => $labels,
        ];
    }
}
