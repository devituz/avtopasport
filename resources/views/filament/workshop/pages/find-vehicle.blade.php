@php
    /** @var \App\Filament\Workshop\Pages\FindVehicle $this */
    $vehicle = $this->vehicle;
    $canHistory = $this->canViewHistory;
@endphp

<x-filament-panels::page>
    @assets
        <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js" integrity="sha384-c9d8RFSL+u3exBOJ4Yp3HUJXS4znl9f+z66d1y54ig+ea249SpqR+w1wyvXz/lk+" crossorigin="anonymous" defer></script>
        <style>
            .ap-find-row { display: flex; gap: .75rem; flex-wrap: wrap; align-items: stretch; }
            .ap-find-row > .ap-grow { flex: 1 1 16rem; min-width: 0; }
            .ap-find-input input { font-size: 1.125rem; letter-spacing: .06em; text-transform: uppercase; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; min-height: 3rem; }
            /* Yo'riqnoma matni oddiy shriftda — mono + katta harf telefonda kesilib qolardi. */
            .ap-find-input input::placeholder { text-transform: none; letter-spacing: normal; font-family: var(--font-family, ui-sans-serif), system-ui, sans-serif; font-size: 1rem; }
            .ap-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; letter-spacing: .06em; }
            .ap-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr)); }
            .ap-label { font-size: .75rem; opacity: .65; margin-bottom: .125rem; }
            .ap-value { font-weight: 600; font-variant-numeric: tabular-nums; }
            .ap-actions { display: flex; gap: .75rem; flex-wrap: wrap; margin-top: 1.25rem; }
            .ap-actions > * { flex: 1 1 12rem; }
            .ap-timeline { display: flex; flex-direction: column; gap: .75rem; }
            .ap-visit { border-radius: 1rem; padding: 1rem; box-shadow: 0 0 0 1px rgba(100, 116, 139, .25); }
            .ap-visit-head { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; justify-content: space-between; }
            .ap-chips { display: flex; flex-wrap: wrap; gap: .375rem; margin-top: .5rem; }
            .ap-anomaly { color: rgb(225, 29, 72); }
            .ap-scanner { position: fixed; inset: 0; z-index: 60; background: #000; display: flex; flex-direction: column; padding: env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left); }
            .ap-scanner-bar { display: flex; justify-content: space-between; align-items: center; padding: 1rem; color: #fff; }
            .ap-scanner-view { flex: 1; display: flex; align-items: center; justify-content: center; overflow: hidden; }
            .ap-scanner-view #ap-qr-reader { width: 100%; max-width: 32rem; }
            .ap-scanner-error { color: #fecdd3; text-align: center; padding: 1rem; }
            .ap-close { min-width: 44px; min-height: 44px; border-radius: 9999px; background: rgba(255,255,255,.15); color: #fff; font-size: 1rem; padding: 0 1rem; }
        </style>
    @endassets

    <div
        x-data="{
            open: false,
            error: null,
            scanner: null,
            async start() {
                this.error = null;
                this.open = true;
                await this.$nextTick();
                if (! window.Html5Qrcode) {
                    this.error = @js(__("Skaner yuklanmadi. Internetni tekshirib, qayta urinib ko'ring yoki VIN ni qo'lda kiriting."));
                    return;
                }
                try {
                    this.scanner = new window.Html5Qrcode('ap-qr-reader');
                    await this.scanner.start(
                        { facingMode: 'environment' },
                        { fps: 10, qrbox: (w, h) => { const s = Math.floor(Math.min(w, h) * 0.7); return { width: s, height: s }; } },
                        (text) => { this.stop(); $wire.scanned(text); },
                        () => {},
                    );
                } catch (e) {
                    this.error = @js(__('Kameraga ruxsat berilmadi yoki kamera topilmadi. Brauzer sozlamalarida kameraga ruxsat bering.'));
                }
            },
            async stop() {
                const s = this.scanner;
                this.scanner = null;
                if (s) {
                    try { if (s.isScanning) { await s.stop(); } s.clear(); } catch (e) {}
                }
                this.open = false;
            },
        }"
        x-on:keydown.escape.window="if (open) stop()"
        x-on:livewire:navigating.window="stop()"
    >
        <x-filament::section>
            <form wire:submit="search" class="ap-find-row">
                <div class="ap-grow ap-find-input">
                    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                        <x-filament::input
                            type="search"
                            wire:model="q"
                            inputmode="text"
                            autocomplete="off"
                            autocapitalize="characters"
                            spellcheck="false"
                            maxlength="255"
                            placeholder="{{ __('VIN yoki davlat raqami') }}"
                            aria-label="{{ __('VIN yoki davlat raqami') }}"
                            autofocus
                        />
                    </x-filament::input.wrapper>
                </div>
                <x-filament::button type="submit" size="xl" icon="heroicon-o-magnifying-glass" wire:target="search" wire:loading.attr="disabled">
                    {{ __('Qidirish') }}
                </x-filament::button>
                <x-filament::button type="button" size="xl" color="gray" icon="heroicon-o-qr-code" x-on:click="start()">
                    {{ __('QR skanerlash') }}
                </x-filament::button>
            </form>
            <p style="margin-top: .75rem; font-size: .875rem; opacity: .7;">
                {{ __('VIN (17 belgi), joriy yoki eski davlat raqami yoki mashinadagi AvtoPasport QR stikerini skanerlang.') }}
            </p>
        </x-filament::section>

        <div wire:loading.flex wire:target="search,scanned" style="justify-content: center; padding: 1.5rem;">
            <x-filament::loading-indicator style="width: 2rem; height: 2rem;" />
        </div>

        <div wire:loading.remove wire:target="search,scanned" style="margin-top: 1.5rem; display: flex; flex-direction: column; gap: 1.5rem;">
            @if ($vehicle)
                <x-filament::section icon="heroicon-o-truck" icon-color="primary">
                    <x-slot name="heading">{{ $vehicle->brand }} {{ $vehicle->model }}, {{ $vehicle->year }}</x-slot>
                    <x-slot name="description"><span class="ap-mono">{{ $vehicle->vin }}</span></x-slot>
                    <x-slot name="afterHeader">
                        <x-filament::badge :color="$vehicle->status->color()">{{ $vehicle->status->label() }}</x-filament::badge>
                    </x-slot>

                    {{-- Mashina rasmi: faqat tarixga ruxsat bo'lsa (imzolangan URL). --}}
                    @php $photo = $canHistory ? \App\Support\VehiclePhoto::urls($vehicle) : null; @endphp
                    @if ($photo)
                        <a href="{{ $photo['full'] }}" target="_blank" rel="noopener noreferrer" style="display: block; margin-bottom: 1rem; max-width: 20rem;">
                            <img src="{{ $photo['thumb'] }}" alt="{{ __(':vehicle rasmi', ['vehicle' => $vehicle->brand.' '.$vehicle->model.' '.$vehicle->year]) }}"
                                style="display: block; width: 100%; aspect-ratio: 4 / 3; object-fit: cover; border-radius: .75rem;">
                        </a>
                    @endif

                    <div class="ap-grid">
                        <div>
                            <div class="ap-label">{{ __('Davlat raqami') }}</div>
                            <div class="ap-value ap-mono">{{ $this->plate() ?? '—' }}</div>
                        </div>
                        <div>
                            <div class="ap-label">{{ __('Rang') }}</div>
                            <div class="ap-value">{{ $vehicle->color }}</div>
                        </div>
                        @if ($vehicle->engine)
                            <div>
                                <div class="ap-label">{{ __('Dvigatel') }}</div>
                                <div class="ap-value">{{ $vehicle->engine }}</div>
                            </div>
                        @endif
                        @php $lastKm = $this->lastKm(); @endphp
                        @if ($canHistory || $lastKm !== null)
                            <div>
                                <div class="ap-label">{{ $canHistory ? __('Oxirgi tasdiqlangan probeg') : __('Oxirgi probeg (bizdagi yozuvlar)') }}</div>
                                <div class="ap-value">{{ $lastKm !== null ? number_format($lastKm, 0, '.', ' ').' '.__('km') : '—' }}</div>
                            </div>
                        @endif
                    </div>

                    <div class="ap-actions">
                        @if ($this->canOpenVisit())
                            <x-filament::button tag="a" :href="$this->openVisitUrl()" size="xl" icon="heroicon-o-plus">
                                {{ __('Tashrif ochish') }}
                            </x-filament::button>
                        @endif
                        @unless ($canHistory)
                            <x-filament::button tag="a" :href="$this->redeemUrl()" size="xl" color="gray" icon="heroicon-o-key">
                                {{ __('Ruxsat kodini kiritish') }}
                            </x-filament::button>
                        @endunless
                    </div>
                </x-filament::section>

                @if ($canHistory)
                    <x-filament::section icon="heroicon-o-clock" :heading="__('Xizmat tarixi')" :description="$this->history->isEmpty() ? null : __(':count ta yozuv', ['count' => $this->history->count()])">
                        @if ($this->history->isEmpty())
                            <x-filament::empty-state icon="heroicon-o-clipboard-document-list" :contained="false" :heading="__('Hali tashrif yo\'q')" :description="__('Bu mashina uchun tasdiqlangan xizmat yozuvi hali yo\'q.')" />
                        @else
                            @include('filament.workshop.partials.visit-timeline', ['visits' => $this->history, 'page' => $this])
                        @endif
                    </x-filament::section>
                @else
                    <x-filament::section icon="heroicon-o-lock-closed" icon-color="warning" :heading="__('Tarix yopiq')">
                        <p style="font-size: .875rem; opacity: .8;">
                            {{ __("Boshqa ustaxonalardagi tarixni ko'rish uchun egasidan 6 xonali ruxsat kodini so'rang. Kod bilan ustaxonangizga 24 soatlik ruxsat beriladi.") }}
                            {{ __('Tashrifni ruxsatsiz ham ochishingiz mumkin.') }}
                        </p>
                    </x-filament::section>

                    @if ($this->ownHistory->isNotEmpty())
                        <x-filament::section icon="heroicon-o-building-storefront" :heading="__('Bizning yozuvlar')" :description="__(':count ta yozuv · faqat shu ustaxonada kiritilgan tashriflar', ['count' => $this->ownHistory->count()])">
                            @include('filament.workshop.partials.visit-timeline', ['visits' => $this->ownHistory, 'page' => $this])
                        </x-filament::section>
                    @endif
                @endif
            @elseif ($searched)
                <x-filament::section>
                    <x-filament::empty-state icon="heroicon-o-magnifying-glass" :contained="false" :heading="__('Mashina topilmadi')">
                        <x-slot name="description">
                            {{ __("«:query» bo'yicha pasport yo'q. VIN to'g'riligini tekshiring yoki yangi pasport yarating.", ['query' => $q]) }}
                        </x-slot>
                        <x-slot name="footer">
                            {{ $this->createVehicleAction }}
                        </x-slot>
                    </x-filament::empty-state>
                </x-filament::section>
            @else
                <x-filament::section>
                    <x-filament::empty-state icon="heroicon-o-qr-code" :contained="false" :heading="__('Mashinani toping')" :description="__('VIN yoki raqamni kiriting yoki QR stikerni skanerlang — natija shu yerda chiqadi.')" />
                </x-filament::section>
            @endif
        </div>

        <template x-teleport="body">
            <div x-show="open" x-cloak class="ap-scanner" role="dialog" aria-modal="true" aria-label="{{ __('QR skaner') }}">
                <div class="ap-scanner-bar">
                    <strong>{{ __('QR stikerni ramkaga tuting') }}</strong>
                    <button type="button" class="ap-close" x-on:click="stop()">{{ __('Yopish') }}</button>
                </div>
                <div class="ap-scanner-view">
                    <div id="ap-qr-reader" wire:ignore></div>
                </div>
                <p class="ap-scanner-error" x-show="error" x-text="error"></p>
            </div>
        </template>
    </div>
</x-filament-panels::page>
