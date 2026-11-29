@php
    /** @var \Illuminate\Support\Collection<int, \App\Models\ServiceVisit> $visits */
    /** @var \App\Filament\Workshop\Pages\FindVehicle $page */
@endphp
<div class="ap-timeline">
    @foreach ($visits as $visit)
        @php
            $trust = $visit->status === \App\Enums\VisitStatus::Draft ? null : \App\Filament\Workshop\Resources\ServiceVisits\ServiceVisitResource::trustOf($visit);
            $url = $page->visitUrl($visit);
        @endphp
        <div class="ap-visit" wire:key="visit-{{ $visit->public_id }}">
            <div class="ap-visit-head">
                <div>
                    <div class="ap-value">
                        {{ $visit->visit_date->format('d.m.Y') }}
                        ·
                        <span @class(['ap-anomaly' => $visit->odometer_anomaly])>{{ number_format($visit->odometer_km, 0, '.', ' ') }} {{ __('km') }}</span>
                        @if ($visit->odometer_anomaly)
                            <x-filament::badge color="danger" icon="heroicon-o-exclamation-triangle" size="sm">{{ __('Probeg anomaliyasi') }}</x-filament::badge>
                        @endif
                    </div>
                    <div class="ap-label" style="margin-top: .25rem;">
                        {{ $visit->workshop->name }}, {{ $visit->workshop->city }}
                        @if ($visit->workshop->isVerified())
                            · {{ __('tasdiqlangan ustaxona') }}
                        @endif
                    </div>
                </div>
                <div style="display: flex; gap: .375rem; flex-wrap: wrap; align-items: center;">
                    <x-filament::badge :color="$visit->status->color()">{{ $visit->status->label() }}</x-filament::badge>
                    @if ($trust)
                        <x-filament::badge :color="$trust->level->color()" icon="heroicon-o-shield-check">{{ $trust->score }} · {{ $trust->level->label() }}</x-filament::badge>
                    @endif
                    @if ($visit->amends_visit_id)
                        <x-filament::badge color="warning">{{ __('Tuzatish') }}</x-filament::badge>
                    @endif
                    @if ($url)
                        <x-filament::button tag="a" :href="$url" icon="heroicon-o-arrow-top-right-on-square" size="sm" color="gray" outlined style="min-height: 44px; min-width: 6rem;">{{ __('Ochish') }}</x-filament::button>
                    @endif
                </div>
            </div>
            @if ($visit->items->isNotEmpty())
                <div class="ap-chips">
                    @foreach ($visit->items as $item)
                        <x-filament::badge color="gray" size="sm" :tooltip="$item->action->label()">{{ $item->category->label() }}: {{ \Illuminate\Support\Str::limit($item->description, 60) }}</x-filament::badge>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach
</div>
