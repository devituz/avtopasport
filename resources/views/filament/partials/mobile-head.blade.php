{{-- Ikkala panel: mobil (qo'lqopli usta) uchun katta maydonlar, iOS zoom'siz 16px shrift, PWA meta. --}}
<meta name="theme-color" content="#059669">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
@if ($manifest ?? null)
    <link rel="manifest" href="{{ $manifest }}">
@endif
<style>
    @media (max-width: 767px) {
        /* iOS Safari 16px dan kichik input'da sahifani kattalashtiradi. */
        .fi-body input:not([type='checkbox']):not([type='radio']),
        .fi-body select,
        .fi-body textarea,
        .fi-input,
        .fi-select-input {
            font-size: 16px !important;
        }

        .fi-input-wrp,
        .fi-btn,
        .fi-select-input,
        .fi-fo-date-time-picker-trigger,
        .fi-fo-select-native {
            min-height: 44px;
        }

        .fi-input-wrp .fi-input,
        .fi-input-wrp .fi-select-input {
            min-height: 42px;
        }

        .fi-topbar-open-sidebar-btn,
        .fi-topbar-close-sidebar-btn,
        .fi-user-menu-trigger,
        .fi-user-avatar {
            min-width: 44px;
            min-height: 44px;
        }

        .fi-sidebar-item > a,
        .fi-sidebar-item > button {
            min-height: 48px;
        }

        .fi-dropdown-list-item {
            min-height: 44px;
        }

        /* Tashrif wizard'i: "Keyingi"/"Yuborish" tugmalari doim ko'rinsin. */
        .fi-sc-wizard-footer {
            position: sticky;
            bottom: 0;
            z-index: 20;
            padding: 0.75rem 1rem calc(0.75rem + env(safe-area-inset-bottom));
            background: rgb(255 255 255 / 0.96);
            border-top: 1px solid rgb(226 232 240);
            backdrop-filter: blur(6px);
        }

        .dark .fi-sc-wizard-footer {
            background: rgb(15 23 42 / 0.96);
            border-top-color: rgb(51 65 85);
        }

        .fi-sc-wizard-footer .fi-btn {
            flex: 1 1 auto;
        }
    }
</style>
