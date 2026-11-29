import { router } from '@inertiajs/react';
import type { MouseEvent } from 'react';
import { route } from '@/lib/route';
import { useLocale, useT, type Locale } from '@/lib/i18n';
import { cn } from './cn';

const LABELS: Record<Locale, { short: string; name: string }> = {
    uz: { short: 'UZ', name: 'O‘zbekcha' },
    ru: { short: 'RU', name: 'Русский' },
};

/**
 * Ixcham "UZ | RU" segmentli almashtirgich. Har biri oddiy `<a href hreflang>` (SEO, JS'siz ham ishlaydi),
 * JS'da esa `POST /locale` — tanlov cookie'ga va kirgan foydalanuvchi profiliga yoziladi.
 */
export function LocaleSwitcher({ className }: { className?: string }) {
    const { locale, locales, localeUrls } = useLocale();
    const { t } = useT();

    const select = (event: MouseEvent<HTMLAnchorElement>, next: Locale) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) return;
        event.preventDefault();
        if (next === locale) return;
        router.post(route('locale.update'), { locale: next }, { preserveScroll: true });
    };

    return (
        <nav
            aria-label={t('Interfeys tili')}
            className={cn('inline-flex h-11 shrink-0 items-center rounded-xl p-1 ring-1 ring-slate-200 dark:ring-slate-800', className)}
        >
            {locales.map((code) => {
                const active = code === locale;
                return (
                    <a
                        key={code}
                        href={localeUrls[code] ?? `?lang=${code}`}
                        hrefLang={code}
                        lang={code}
                        onClick={(event) => select(event, code)}
                        aria-current={active ? 'true' : undefined}
                        aria-label={LABELS[code].name}
                        title={LABELS[code].name}
                        className={cn(
                            'grid h-9 min-w-10 place-items-center rounded-lg px-2 text-xs font-semibold tracking-wide transition-colors focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none',
                            active
                                ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900'
                                : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800',
                        )}
                    >
                        {LABELS[code].short}
                    </a>
                );
            })}
        </nav>
    );
}

export default LocaleSwitcher;
