{{-- Ikkala panel: mobil (qo'lqopli usta) uchun katta maydonlar, iOS zoom'siz 16px shrift, PWA meta. --}}
<meta name="theme-color" content="#059669">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
@if ($manifest ?? null)
    <link rel="manifest" href="{{ $manifest }}">
@endif
<script>
    // Sekin internetda sahifa ko'rinadi, Livewire esa keyinroq yuklanadi. Shu oraliqda yozilgan matn (telefon, parol)
    // Livewire ishga tushganda bo'sh holat bilan almashib o'chib ketardi. Yozilganini faqat XOTIRADA (hech qayerga
    // saqlanmaydi) ushlab turamiz va Livewire tayyor bo'lgach maydonga qaytaramiz.
    (() => {
        const typed = new Map();
        let ready = false;
        const remember = (e) => {
            const el = e.target;
            if (ready || !(el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement) || !el.id) return;
            if (['checkbox', 'radio', 'file', 'hidden'].includes(el.type)) return;
            typed.set(el.id, el.value);
        };
        document.addEventListener('input', remember, true);
        document.addEventListener('livewire:initialized', () => {
            ready = true;
            document.removeEventListener('input', remember, true);
            requestAnimationFrame(() => setTimeout(() => {
                typed.forEach((value, id) => {
                    const el = document.getElementById(id);
                    if (!el || el.value === value || value === '') return;
                    el.value = value;
                    el.dispatchEvent(new Event('input', { bubbles: true }));
                });
                typed.clear();
            }, 0));
        });
    })();
</script>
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
