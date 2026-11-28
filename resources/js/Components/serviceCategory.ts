import {
    Activity,
    AppWindow,
    ArrowUpDown,
    Car,
    CircleDashed,
    ClipboardCheck,
    Cog,
    Disc,
    Droplet,
    Fuel,
    LifeBuoy,
    PaintBucket,
    Settings2,
    Snowflake,
    Thermometer,
    Wind,
    Wrench,
    Zap,
    type LucideIcon,
} from 'lucide-react';
import type { VisitItem } from '../types';

/** Ish kategoriyasi -> ikonka va rang (App\Enums\ServiceCategory qiymatlari). */
const CATEGORY_META: Record<string, { icon: LucideIcon; color: string }> = {
    engine_oil: { icon: Droplet, color: 'text-amber-600 dark:text-amber-400' },
    engine: { icon: Cog, color: 'text-slate-600 dark:text-slate-300' },
    transmission: { icon: Settings2, color: 'text-violet-600 dark:text-violet-400' },
    brakes: { icon: Disc, color: 'text-rose-600 dark:text-rose-400' },
    suspension: { icon: ArrowUpDown, color: 'text-indigo-600 dark:text-indigo-400' },
    steering: { icon: LifeBuoy, color: 'text-cyan-700 dark:text-cyan-400' },
    body: { icon: Car, color: 'text-slate-600 dark:text-slate-300' },
    paint: { icon: PaintBucket, color: 'text-fuchsia-600 dark:text-fuchsia-400' },
    electrical: { icon: Zap, color: 'text-yellow-600 dark:text-yellow-400' },
    cooling: { icon: Thermometer, color: 'text-sky-600 dark:text-sky-400' },
    fuel: { icon: Fuel, color: 'text-orange-600 dark:text-orange-400' },
    exhaust: { icon: Wind, color: 'text-stone-600 dark:text-stone-300' },
    tires: { icon: CircleDashed, color: 'text-slate-700 dark:text-slate-300' },
    ac: { icon: Snowflake, color: 'text-sky-600 dark:text-sky-400' },
    glass: { icon: AppWindow, color: 'text-teal-600 dark:text-teal-400' },
    diagnostics: { icon: Activity, color: 'text-emerald-600 dark:text-emerald-400' },
    inspection: { icon: ClipboardCheck, color: 'text-emerald-600 dark:text-emerald-400' },
    other: { icon: Wrench, color: 'text-slate-500 dark:text-slate-400' },
};

export function categoryMeta(category: string): { icon: LucideIcon; color: string } {
    return CATEGORY_META[category] ?? CATEGORY_META.other;
}

const CHIP_TITLE_MAX = 32;

function shorten(text: string, max = CHIP_TITLE_MAX): string {
    const clean = text.replace(/\s+/g, ' ').trim();
    if (clean.length <= max) return clean;
    const cut = clean.slice(0, max);
    const space = cut.lastIndexOf(' ');
    return `${(space > max * 0.5 ? cut.slice(0, space) : cut).replace(/[\s,.;:–—-]+$/, '')}…`;
}

export interface WorkChip {
    key: string;
    category: string;
    category_label: string;
    /** Nima qilingan narsa: qism nomi, bo'lmasa qisqartirilgan tavsif, bo'lmasa kategoriya. */
    title: string;
    action: string;
    count: number;
}

/**
 * Tashrif ishlarini chiplarga aylantiradi: "Old amortizator · almashtirildi".
 * Bir xil (nom + harakat) ishlar birlashtiriladi va `count` oshadi.
 */
export function buildWorkChips(items: VisitItem[]): WorkChip[] {
    const chips = new Map<string, WorkChip>();
    for (const item of items) {
        const title = item.part_name?.trim() || (item.description?.trim() ? shorten(item.description) : '') || item.category_label;
        const action = (item.action_label ?? '').toLowerCase();
        const key = `${item.category}|${title.toLowerCase()}|${action}`;
        const existing = chips.get(key);
        if (existing) existing.count += 1;
        else chips.set(key, { key, category: item.category, category_label: item.category_label, title, action, count: 1 });
    }
    return [...chips.values()];
}
