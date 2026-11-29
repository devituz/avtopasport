import { AnimatePresence, motion } from 'motion/react';
import { CircleCheck, CircleX, ShieldAlert, ShieldCheck, ShieldHalf, TriangleAlert, Info } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { Trust } from '../types';
import { useT } from '@/lib/i18n';
import { cn } from './cn';
import { TRUST_FACTORS, TRUST_LEVEL_LABEL, TRUST_LEVEL_STYLE, TRUST_WARNINGS } from './trust';

const ICONS = { high: ShieldCheck, medium: ShieldHalf, low: ShieldAlert } as const;

/**
 * Ishonch belgisi: halqa + ball. Bosilganda ball tarkibini tushuntiruvchi popover ochiladi.
 */
export function TrustBadge({ trust, size = 'md', className }: { trust: Trust; size?: 'sm' | 'md'; className?: string }) {
    const { t } = useT();
    const [open, setOpen] = useState(false);
    const rootRef = useRef<HTMLDivElement>(null);
    const panelId = useId();
    const style = TRUST_LEVEL_STYLE[trust.level];
    const Icon = ICONS[trust.level];
    const label = trust.level_label ?? t(TRUST_LEVEL_LABEL[trust.level]);

    useEffect(() => {
        if (!open) return;
        const onDown = (e: PointerEvent) => {
            if (!rootRef.current?.contains(e.target as Node)) setOpen(false);
        };
        const onKey = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(false);
        document.addEventListener('pointerdown', onDown);
        document.addEventListener('keydown', onKey);
        return () => {
            document.removeEventListener('pointerdown', onDown);
            document.removeEventListener('keydown', onKey);
        };
    }, [open]);

    const radius = 15;
    const circumference = 2 * Math.PI * radius;
    const warnings = trust.flags
        .map((flag) => ({ flag, meta: TRUST_WARNINGS[flag as keyof typeof TRUST_WARNINGS] }))
        .filter((w): w is { flag: string; meta: NonNullable<typeof w.meta> } => Boolean(w.meta));

    return (
        <div ref={rootRef} className={cn('relative inline-block', className)}>
            <button
                type="button"
                onClick={(e) => {
                    e.stopPropagation();
                    setOpen((v) => !v);
                }}
                aria-expanded={open}
                aria-controls={panelId}
                aria-label={t(':label: :score ball. Tafsilotlar', { label, score: trust.score })}
                className={cn(
                    'relative inline-flex items-center gap-2 rounded-full ring-1 ring-inset transition hover:brightness-95 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none',
                    // Ko'rinishi ixcham qoladi, lekin bosish maydoni kamida 44×44px (ko'rinmas ::before tugmaning o'zi hisoblanadi).
                    "before:absolute before:top-1/2 before:left-1/2 before:h-11 before:w-full before:min-w-11 before:-translate-x-1/2 before:-translate-y-1/2 before:content-['']",
                    style.bg,
                    style.text,
                    style.ring,
                    size === 'sm' ? 'min-h-11 py-0.5 pr-2.5 pl-0.5 text-xs' : 'min-h-10 py-1 pr-3 pl-1 text-sm',
                )}
            >
                <span className={cn('relative grid place-items-center', size === 'sm' ? 'size-7' : 'size-8')}>
                    <svg viewBox="0 0 36 36" className="absolute inset-0 -rotate-90" aria-hidden>
                        <circle cx="18" cy="18" r={radius} fill="none" stroke="currentColor" strokeOpacity="0.15" strokeWidth="3" />
                        <circle
                            cx="18"
                            cy="18"
                            r={radius}
                            fill="none"
                            stroke={style.stroke}
                            strokeWidth="3"
                            strokeLinecap="round"
                            strokeDasharray={circumference}
                            strokeDashoffset={circumference * (1 - Math.min(100, Math.max(0, trust.score)) / 100)}
                        />
                    </svg>
                    <Icon className={size === 'sm' ? 'size-3.5' : 'size-4'} aria-hidden />
                </span>
                <span className="font-semibold tabular-nums">{trust.score}</span>
                <span className="hidden font-medium sm:inline">{label}</span>
            </button>

            <AnimatePresence>
                {open && (
                    <motion.div
                        id={panelId}
                        data-trust-popover
                        role="dialog"
                        aria-label={t('Ishonch bali tafsilotlari')}
                        initial={{ opacity: 0, y: -4 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0, y: -4 }}
                        transition={{ duration: 0.15 }}
                        onClick={(e) => e.stopPropagation()}
                        className="absolute right-0 z-30 mt-2 w-[min(20rem,calc(100vw-2rem))] rounded-2xl bg-white p-4 text-left shadow-xl ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-700"
                    >
                        <div className="flex items-baseline justify-between gap-3">
                            <p className={cn('text-sm font-semibold', style.text)}>{label}</p>
                            <p className="text-sm tabular-nums text-slate-500 dark:text-slate-400">{trust.score} / 100</p>
                        </div>
                        <ul className="mt-3 space-y-2">
                            {TRUST_FACTORS.map((factor) => {
                                const ok = !factor.missing.some((flag) => trust.flags.includes(flag));
                                return (
                                    <li key={factor.label} className="flex items-start gap-2 text-sm">
                                        {ok ? (
                                            <CircleCheck className="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-400" aria-label={t('bor')} />
                                        ) : (
                                            <CircleX className="mt-0.5 size-4 shrink-0 text-slate-400 dark:text-slate-500" aria-label={t('yo‘q')} />
                                        )}
                                        <span className={cn('flex-1', ok ? 'text-slate-800 dark:text-slate-200' : 'text-slate-500 dark:text-slate-400')}>
                                            {t(factor.label)}
                                        </span>
                                        <span className="tabular-nums text-xs text-slate-500 dark:text-slate-400">+{factor.points}</span>
                                    </li>
                                );
                            })}
                        </ul>
                        {warnings.length > 0 && (
                            <ul className="mt-3 space-y-1.5 border-t border-slate-200 pt-3 dark:border-slate-800">
                                {warnings.map(({ flag, meta }) => (
                                    <li
                                        key={flag}
                                        className={cn(
                                            'flex items-start gap-2 text-sm',
                                            meta.tone === 'danger' && 'text-rose-700 dark:text-rose-300',
                                            meta.tone === 'info' && 'text-sky-700 dark:text-sky-300',
                                            meta.tone === 'success' && 'text-emerald-700 dark:text-emerald-300',
                                        )}
                                    >
                                        {meta.tone === 'danger' ? (
                                            <TriangleAlert className="mt-0.5 size-4 shrink-0" aria-hidden />
                                        ) : (
                                            <Info className="mt-0.5 size-4 shrink-0" aria-hidden />
                                        )}
                                        {t(meta.label)}
                                    </li>
                                ))}
                            </ul>
                        )}
                        <p className="mt-3 text-xs text-slate-500 dark:text-slate-400">
                            {t('70+ — yashil, 40–69 — sariq, 40 dan past — qizil. Anomaliya, ochiq nizo yoki bloklangan ustaxona bo‘lsa — har doim qizil.')}
                        </p>
                    </motion.div>
                )}
            </AnimatePresence>
        </div>
    );
}

export default TrustBadge;
