import { tk } from '@/lib/i18n';
import type { TrustFlag, TrustLevel } from '../types';

/** Kalitlar (ko'rsatishda `t()`). */
export const TRUST_LEVEL_LABEL: Record<TrustLevel, string> = {
    high: tk('Yuqori ishonch'),
    medium: tk('O‘rtacha ishonch'),
    low: tk('Past ishonch'),
};

export const TRUST_LEVEL_STYLE: Record<TrustLevel, { text: string; bg: string; ring: string; dot: string; stroke: string }> = {
    high: {
        text: 'text-emerald-700 dark:text-emerald-300',
        bg: 'bg-emerald-50 dark:bg-emerald-500/10',
        ring: 'ring-emerald-600/20 dark:ring-emerald-400/30',
        dot: 'bg-emerald-500',
        stroke: '#10b981',
    },
    medium: {
        text: 'text-amber-700 dark:text-amber-300',
        bg: 'bg-amber-50 dark:bg-amber-500/10',
        ring: 'ring-amber-600/20 dark:ring-amber-400/30',
        dot: 'bg-amber-500',
        stroke: '#f59e0b',
    },
    low: {
        text: 'text-rose-700 dark:text-rose-300',
        bg: 'bg-rose-50 dark:bg-rose-500/10',
        ring: 'ring-rose-600/20 dark:ring-rose-400/30',
        dot: 'bg-rose-500',
        stroke: '#f43f5e',
    },
};

/** Ball omillari (TZ FR-8). `missing` — shu omil yo'qligini bildiruvchi bayroqlar. */
export const TRUST_FACTORS: { label: string; points: number; missing: TrustFlag[] }[] = [
    { label: tk('Ustaxona platforma tomonidan tasdiqlangan'), points: 30, missing: ['workshop_unverified'] },
    { label: tk('Ustaxona admini tasdiqlagan (o‘zi o‘ziga emas)'), points: 20, missing: ['self_confirmed', 'not_confirmed'] },
    { label: tk('Mashina egasi yozuvni tasdiqlagan'), points: 20, missing: ['no_owner_ack'] },
    { label: tk('Dalil (surat yoki chek) biriktirilgan'), points: 15, missing: ['no_evidence'] },
    { label: tk('O‘z vaqtida kiritilgan (30 kun ichida)'), points: 15, missing: ['entered_late'] },
];

/** Majburiy qizil va qo'shimcha belgilar. */
export const TRUST_WARNINGS: Partial<Record<TrustFlag, { label: string; tone: 'danger' | 'info' | 'success' }>> = {
    odometer_anomaly: { label: tk('Probeg oldingi yozuvdan kam — anomaliya'), tone: 'danger' },
    open_dispute: { label: tk('Yozuv bo‘yicha ochiq nizo bor'), tone: 'danger' },
    workshop_blocked: { label: tk('Ustaxona platformada bloklangan'), tone: 'danger' },
    dispute_upheld: { label: tk('Nizo qanoatlantirilgan — tuzatish talab qilingan'), tone: 'info' },
    dispute_rejected: { label: tk('Nizo ko‘rib chiqilgan, yozuv to‘g‘ri deb topilgan'), tone: 'success' },
    corrected: { label: tk('Keyinroq tuzatish yozuvi kiritilgan'), tone: 'info' },
};

export function hasFlag(flags: string[], flag: TrustFlag): boolean {
    return flags.includes(flag);
}
