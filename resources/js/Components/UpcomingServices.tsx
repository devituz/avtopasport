import { BellRing, CalendarClock, Gauge, Phone } from 'lucide-react';
import { cn } from './cn';
import { formatDate, formatKm } from './format';
import { useT } from '@/lib/i18n';
import { trackWorkshopContact } from '@/lib/workshopContact';

export interface UpcomingService {
    item_id: number;
    title: string;
    category: string;
    category_label: string;
    due_date: string | null;
    due_km: number | null;
    km_left: number | null;
    days_left: number | null;
    status: 'overdue' | 'soon' | 'ok';
    last_date: string | null;
    workshop: { name: string | null; phone: string | null; phone_display: string | null; contact_url: string | null };
}

const TONE: Record<UpcomingService['status'], string> = {
    overdue: 'bg-rose-50 ring-rose-200 dark:bg-rose-500/5 dark:ring-rose-500/30',
    soon: 'bg-amber-50 ring-amber-200 dark:bg-amber-500/5 dark:ring-amber-500/30',
    ok: 'bg-white ring-slate-200/80 dark:bg-slate-900 dark:ring-slate-800',
};

/**
 * «Burilish» 3 (T027): mashinaning keyingi xizmatlari — muddati, qaysi servisda qilingani va
 * o'sha servisga qo'ng'iroq (bosilish servis panelida «saytdan kelgan mijoz» sifatida sanaladi).
 */
export function UpcomingServices({ items }: { items: UpcomingService[] }) {
    const { t } = useT();
    if (items.length === 0) return null;

    const badge = (s: UpcomingService) =>
        s.status === 'overdue' ? t('Muddati o‘tgan') : s.status === 'soon' ? t('Yaqinlashdi') : t('Rejada');

    return (
        <section aria-labelledby="upcoming-title">
            <h2 id="upcoming-title" className="flex items-center gap-2 text-base font-semibold text-slate-900 dark:text-slate-50">
                <BellRing className="size-4 text-emerald-600" aria-hidden />
                {t('Yaqinlashayotgan xizmatlar')}
            </h2>
            <ul className="mt-3 space-y-2">
                {items.map((s) => (
                    <li key={s.item_id} className={cn('flex flex-wrap items-center gap-3 rounded-2xl p-3 ring-1 sm:p-4', TONE[s.status])}>
                        <div className="min-w-0 flex-1">
                            <p className="flex flex-wrap items-center gap-2 text-sm font-semibold text-slate-900 dark:text-slate-50">
                                <span className="break-words">{s.title}</span>
                                <span
                                    className={cn(
                                        'rounded-full px-2 py-0.5 text-xs font-medium',
                                        s.status === 'overdue' && 'bg-rose-600 text-white',
                                        s.status === 'soon' && 'bg-amber-500 text-white',
                                        s.status === 'ok' && 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
                                    )}
                                >
                                    {badge(s)}
                                </span>
                            </p>
                            <p className="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-600 dark:text-slate-400">
                                {s.due_date && (
                                    <span className="inline-flex items-center gap-1">
                                        <CalendarClock className="size-3.5" aria-hidden />
                                        {formatDate(s.due_date)}
                                    </span>
                                )}
                                {s.due_km !== null && (
                                    <span className="inline-flex items-center gap-1">
                                        <Gauge className="size-3.5" aria-hidden />
                                        {formatKm(s.due_km)}
                                    </span>
                                )}
                            </p>
                            {s.workshop.name && (
                                <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                    {t('Oxirgi marta: :workshop, :date', { workshop: s.workshop.name, date: s.last_date ? formatDate(s.last_date) : '' })}
                                </p>
                            )}
                        </div>
                        {s.workshop.phone && (
                            <a
                                href={`tel:${s.workshop.phone}`}
                                onClick={() => trackWorkshopContact(s.workshop.contact_url, 'call', 'garage')}
                                className="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-emerald-600 px-3 py-2 text-sm font-medium text-white hover:bg-emerald-700 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none"
                                aria-label={t('Ustaxonaga qo‘ng‘iroq qilish: :phone', { phone: s.workshop.phone_display ?? s.workshop.phone })}
                            >
                                <Phone className="size-4" aria-hidden />
                                {t('Yozilish')}
                            </a>
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}
