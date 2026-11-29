@php
    $tenant = \Filament\Facades\Filament::getTenant();
    $status = $tenant instanceof \App\Models\Workshop ? $tenant->status : null;

    $banner = match ($status) {
        \App\Enums\WorkshopStatus::Pending => [
            'color' => 'warning',
            'icon' => 'heroicon-o-clock',
            'title' => __('Ustaxona tekshiruvda — tasdiq kutilmoqda'),
            'body' => __("Moderator ustaxonangizni tekshirmoqda. Ishlashda davom etishingiz mumkin, lekin hozircha yozuvlaringiz ishonch balida «tasdiqlanmagan ustaxona» belgisi bilan chiqadi, egasiz mashinalar tarixi esa faqat tasdiqlangan ustaxonalarga ochiq."),
        ],
        \App\Enums\WorkshopStatus::Suspended => [
            'color' => 'gray',
            'icon' => 'heroicon-o-pause-circle',
            'title' => __("Ustaxona faoliyati to'xtatilgan"),
            'body' => __("Yangi tashrif va pasport yaratib bo'lmaydi. Oldingi yozuvlar ko'rinishda qoladi. Sababini bilish uchun moderatorga murojaat qiling."),
        ],
        \App\Enums\WorkshopStatus::Blocked => [
            'color' => 'danger',
            'icon' => 'heroicon-o-no-symbol',
            'title' => __('Ustaxona bloklangan'),
            'body' => __("Yangi tashrif va pasport yaratib bo'lmaydi. Oldingi yozuvlaringiz ogohlantirish belgisi bilan ko'rinadi. Batafsil ma'lumot uchun moderatorga murojaat qiling."),
        ],
        default => null,
    };
@endphp

@if ($banner)
    <div
        role="status"
        class="ap-status-banner"
        data-status="{{ $status->value }}"
        style="margin-bottom: 1rem; display: flex; gap: .75rem; align-items: flex-start; padding: .875rem 1rem; border-radius: 1rem;
            background: color-mix(in oklab, var(--{{ $banner['color'] }}-500) 12%, transparent);
            box-shadow: inset 0 0 0 1px color-mix(in oklab, var(--{{ $banner['color'] }}-500) 35%, transparent);"
    >
        <x-filament::icon :icon="$banner['icon']" style="width: 1.5rem; height: 1.5rem; flex: none; color: var(--{{ $banner['color'] }}-600);" />
        <div style="min-width: 0;">
            <div style="font-weight: 600;">{{ $banner['title'] }}</div>
            <div style="font-size: .875rem; opacity: .85; margin-top: .125rem;">{{ $banner['body'] }}</div>
        </div>
    </div>
@endif
