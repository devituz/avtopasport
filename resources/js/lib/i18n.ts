// Ikki tilli interfeys (uz — standart, ru). Laravel JSON uslubi: kalit — o'zbekcha matnning o'zi,
// `lang/ru.json` — ruscha tarjima (backend `translations` shared prop orqali faqat joriy tilni beradi).
// Kutubxonasiz: t(kalit), t(kalit, { name }) — `:name` o'rinbosar, tChoice(kalit, n) — ko'plik shakli.
import { usePage } from '@inertiajs/react';

export type Locale = 'uz' | 'ru';
export type Replacements = Record<string, string | number>;

interface I18nProps {
    locale?: Locale;
    translations?: Record<string, string>;
    localeUrls?: Partial<Record<Locale, string>>;
}

let currentLocale: Locale = 'uz';
let currentTranslations: Record<string, string> = {};

/** app.tsx: boshlang'ich sahifa va har navigatsiyadan keyin chaqiriladi (komponentdan tashqaridagi t() uchun). */
export function setI18n(locale: unknown, translations: unknown): void {
    currentLocale = locale === 'ru' ? 'ru' : 'uz';
    currentTranslations = translations && typeof translations === 'object' ? (translations as Record<string, string>) : {};
    if (typeof document !== 'undefined') document.documentElement.lang = currentLocale;
}

export function getLocale(): Locale {
    return currentLocale;
}

/** BCP 47 teg: Intl formatlovchilari uchun. */
export function intlLocale(locale: Locale = currentLocale): string {
    return locale === 'ru' ? 'ru-RU' : 'uz-Latn-UZ';
}

function replace(text: string, replacements?: Replacements): string {
    if (!replacements) return text;
    // Uzunroq nomlar avval: `:count` va `:counter` to'qnashmasin.
    return Object.keys(replacements)
        .sort((a, b) => b.length - a.length)
        .reduce((acc, name) => acc.split(`:${name}`).join(String(replacements[name])), text);
}

function translate(dict: Record<string, string>, key: string, replacements?: Replacements): string {
    const value = dict[key];
    return replace(typeof value === 'string' && value !== '' ? value : key, replacements);
}

/**
 * Kalitni belgilash (konstantalar uchun): qiymatni o'zgartirmaydi, `scripts/i18n-check.mjs` uni yig'adi.
 * Ko'rsatishda baribir `t(KEY)` chaqiriladi.
 */
export function tk<T extends string>(key: T): T {
    return key;
}

/** Komponentdan tashqarida (yordamchi funksiyalar, toast). Joriy til — oxirgi sahifa props'idan. */
export function t(key: string, replacements?: Replacements): string {
    return translate(currentTranslations, key, replacements);
}

/**
 * Ko'plik shakli: tarjima `|` bilan ajratilgan shakllar — ru: `bir|bir nechta|ko'p` (Intl.PluralRules one/few/many),
 * uz: bitta shakl (`:count ta tashrif`). `:count` avtomatik qo'yiladi (formatlangan son).
 */
export function choice(dict: Record<string, string>, locale: Locale, key: string, count: number, replacements?: Replacements): string {
    const raw = typeof dict[key] === 'string' && dict[key] !== '' ? dict[key] : key;
    const forms = raw.split('|');
    let form = forms[0];
    if (forms.length > 1) {
        const rule = new Intl.PluralRules(intlLocale(locale)).select(count);
        const index = locale === 'ru' ? ({ one: 0, few: 1, many: 2, other: 2 } as Record<string, number>)[rule] ?? 2 : rule === 'one' ? 0 : 1;
        form = forms[Math.min(index, forms.length - 1)];
    }
    return replace(form, { count: formatCount(count, locale), ...replacements });
}

export function tChoice(key: string, count: number, replacements?: Replacements): string {
    return choice(currentTranslations, currentLocale, key, count, replacements);
}

function formatCount(value: number, locale: Locale): string {
    try {
        return new Intl.NumberFormat(intlLocale(locale)).format(value).replace(/[  ,]/g, ' ');
    } catch {
        return String(value);
    }
}

/** Reaktiv: til almashganda komponent qayta chiziladi. */
export function useT() {
    const props = usePage().props as I18nProps;
    const locale: Locale = props.locale === 'ru' ? 'ru' : 'uz';
    const dict = props.translations ?? {};
    // Modul holati (komponentdan tashqaridagi t() va formatlovchilar) sahifa bilan bir xil bo'lsin.
    if (locale !== currentLocale || dict !== currentTranslations) setI18n(locale, dict);

    return {
        locale,
        t: (key: string, replacements?: Replacements) => translate(dict, key, replacements),
        tChoice: (key: string, count: number, replacements?: Replacements) => choice(dict, locale, key, count, replacements),
    };
}

export function useLocale(): { locale: Locale; locales: Locale[]; localeUrls: Partial<Record<Locale, string>> } {
    const props = usePage().props as I18nProps & { locales?: Locale[] };
    return {
        locale: props.locale === 'ru' ? 'ru' : 'uz',
        locales: props.locales?.length ? props.locales : ['uz', 'ru'],
        localeUrls: props.localeUrls ?? {},
    };
}
