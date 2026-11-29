import { router, usePage } from '@inertiajs/react';
import { Bell, CheckCheck, ChevronRight } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { cn } from '@/Components/cn';
import { tChoice, t, useT } from '@/lib/i18n';
import { route } from '@/lib/route';
import type { AppNotification } from '@/types';

/** "hozirgina", "5 daqiqa oldin", "3 soat oldin", "2 kun oldin", keyin sana. */
export function relativeTime(iso: string | null, now: Date = new Date()): string {
    if (!iso) return '';
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '';
    const minutes = Math.floor((now.getTime() - date.getTime()) / 60_000);
    if (minutes < 1) return t('hozirgina');
    if (minutes < 60) return tChoice(':count daqiqa oldin', minutes);
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return tChoice(':count soat oldin', hours);
    const days = Math.floor(hours / 24);
    if (days < 7) return tChoice(':count kun oldin', days);
    const dd = String(date.getDate()).padStart(2, '0');
    const mm = String(date.getMonth() + 1).padStart(2, '0');
    return `${dd}.${mm}.${date.getFullYear()}`;
}

const DOT: Record<string, string> = {
    success: 'bg-emerald-500',
    warning: 'bg-amber-500',
    danger: 'bg-rose-500',
    info: 'bg-sky-500',
    primary: 'bg-indigo-500',
};

export function NotificationBell({ className }: { className?: string }) {
    const { notifications } = usePage().props;
    const { t } = useT();
    const unread = notifications?.unread ?? 0;
    const items = notifications?.items ?? [];
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const rootRef = useRef<HTMLDivElement>(null);
    const panelId = useId();

    useEffect(() => {
        if (!open) return;
        // Ochilganda yangilarini olamiz (sahifa uzoq ochiq turgan bo'lishi mumkin).
        router.reload({ only: ['notifications'] });

        const onPointer = (e: PointerEvent) => {
            if (rootRef.current && !rootRef.current.contains(e.target as Node)) setOpen(false);
        };
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') setOpen(false);
        };
        document.addEventListener('pointerdown', onPointer);
        document.addEventListener('keydown', onKey);
        return () => {
            document.removeEventListener('pointerdown', onPointer);
            document.removeEventListener('keydown', onKey);
        };
    }, [open]);

    const markAll = () => {
        router.post(
            route('notifications.read'),
            {},
            { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );
    };

    const go = (n: AppNotification) => {
        setOpen(false);
        const navigate = () => {
            if (!n.url) return;
            // Filament panellari Inertia emas — to'liq sahifa o'tishi.
            if (n.url.startsWith('/garage')) router.visit(n.url);
            else window.location.assign(n.url);
        };
        if (n.read_at) {
            navigate();
            return;
        }
        router.post(route('notifications.read'), { id: n.id }, { preserveScroll: true, preserveState: true, onFinish: navigate });
    };

    return (
        <div ref={rootRef} className={cn('relative', className)}>
            <button
                type="button"
                onClick={() => setOpen((v) => !v)}
                aria-expanded={open}
                aria-controls={panelId}
                aria-label={unread > 0 ? t('Bildirishnomalar: :count ta o‘qilmagan', { count: unread }) : t('Bildirishnomalar')}
                data-testid="notification-bell"
                className="relative grid size-11 place-items-center rounded-xl text-slate-600 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:text-slate-300 dark:hover:bg-slate-800"
            >
                <Bell className="size-5" />
                {unread > 0 && (
                    <span className="absolute top-1.5 right-1.5 inline-grid min-w-5 place-items-center rounded-full bg-rose-500 px-1 text-[11px] leading-5 font-semibold text-white tabular-nums ring-2 ring-white dark:ring-slate-950">
                        {unread > 9 ? '9+' : unread}
                    </span>
                )}
            </button>

            {open && (
                <div
                    id={panelId}
                    role="dialog"
                    aria-label={t('Bildirishnomalar')}
                    data-testid="notification-panel"
                    className="fixed inset-x-4 top-[calc(4.25rem+env(safe-area-inset-top))] z-50 overflow-hidden rounded-2xl bg-white shadow-xl ring-1 ring-slate-200 sm:absolute sm:inset-x-auto sm:top-12 sm:right-0 sm:w-96 dark:bg-slate-900 dark:ring-slate-800"
                >
                    <div className="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-3 dark:border-slate-800">
                        <div className="font-semibold text-slate-900 dark:text-white">{t('Bildirishnomalar')}</div>
                        {unread > 0 && (
                            <button
                                type="button"
                                onClick={markAll}
                                disabled={busy}
                                aria-label={t('Hammasini o‘qilgan qilish')}
                                className="inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-lg px-2 text-xs font-medium whitespace-nowrap text-emerald-700 hover:bg-emerald-50 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none disabled:opacity-50 dark:text-emerald-400 dark:hover:bg-emerald-500/10"
                            >
                                <CheckCheck className="size-4" aria-hidden />
                                <span className="sm:hidden">{t('Hammasini o‘qish')}</span>
                                <span className="max-sm:hidden">{t('Hammasini o‘qilgan qilish')}</span>
                            </button>
                        )}
                    </div>

                    {items.length === 0 ? (
                        <div className="px-4 py-10 text-center text-sm text-slate-500 dark:text-slate-400">{t('Bildirishnomalar mavjud emas')}</div>
                    ) : (
                        <ul className="max-h-[min(28rem,70dvh)] divide-y divide-slate-100 overflow-y-auto dark:divide-slate-800">
                            {items.map((n) => (
                                <li key={n.id}>
                                    <button
                                        type="button"
                                        onClick={() => go(n)}
                                        data-testid="notification-item"
                                        className={cn(
                                            'flex w-full items-start gap-3 px-4 py-3 text-left transition-colors hover:bg-slate-50 focus-visible:bg-slate-50 focus-visible:outline-none dark:hover:bg-slate-800/60 dark:focus-visible:bg-slate-800/60',
                                            !n.read_at && 'bg-emerald-50/40 dark:bg-emerald-500/5',
                                        )}
                                    >
                                        <span
                                            aria-hidden
                                            className={cn('mt-1.5 size-2 shrink-0 rounded-full', n.read_at ? 'bg-transparent' : (DOT[n.color ?? ''] ?? 'bg-emerald-500'))}
                                        />
                                        <span className="min-w-0 flex-1">
                                            <span className={cn('block text-sm text-slate-900 dark:text-white', !n.read_at && 'font-semibold')}>{n.title}</span>
                                            {n.body && <span className="mt-0.5 block text-sm text-slate-600 dark:text-slate-400">{n.body}</span>}
                                            <span className="mt-1 block text-xs text-slate-500 dark:text-slate-500">{relativeTime(n.created_at)}</span>
                                        </span>
                                        {n.url && <ChevronRight aria-hidden className="mt-1 size-4 shrink-0 text-slate-400" />}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
}
