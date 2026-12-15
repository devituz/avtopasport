import { AnimatePresence, motion } from 'motion/react';
import {
    BadgeCheck,
    Ban,
    CalendarDays,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    CircleCheck,
    FileText,
    Gauge,
    MapPin,
    MessageSquareWarning,
    Navigation,
    Phone,
    PencilLine,
    Receipt,
    TriangleAlert,
    UserRound,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useId, useMemo, useState, type ReactNode } from 'react';
import type { Visit, VisitEvidence, VisitVariant } from '../types';
import { t, useT } from '@/lib/i18n';
import { cn } from './cn';
import { daysBetween, formatDate, formatKm, formatNumber, formatSum } from './format';
import { buildWorkChips, categoryMeta } from './serviceCategory';
import { TrustBadge } from './TrustBadge';
import { Badge } from './ui/Badge';
import { Button } from './ui/Button';

const DISPUTE_WINDOW_DAYS = 30;
const CLOSED_CHIPS = 4;

export interface VisitCardProps {
    visit: Visit;
    variant: VisitVariant;
    onAcknowledge?: (id: string) => void;
    onDispute?: (id: string) => void;
    defaultOpen?: boolean;
    className?: string;
}

export function VisitCard({ visit, variant, onAcknowledge, onDispute, defaultOpen = false, className }: VisitCardProps) {
    const { t } = useT();
    const [open, setOpen] = useState(defaultOpen);
    const [lightbox, setLightbox] = useState<number | null>(null);
    const bodyId = useId();
    const isOwner = variant === 'owner';
    const anomaly = visit.odometer_anomaly ?? visit.trust.flags.includes('odometer_anomaly');
    const openDispute = visit.trust.flags.includes('open_dispute');
    const chips = useMemo(() => buildWorkChips(visit.items), [visit.items]);
    const shownChips = open ? chips : chips.slice(0, CLOSED_CHIPS);
    // Rasm bo'lsa turidan (surat/chek/hujjat) qat'i nazar thumbnail + lightbox.
    const images = visit.evidence.filter((e) => isImageEvidence(e) && e.url);

    const canAcknowledge = isOwner && !!onAcknowledge && visit.status === 'confirmed' && !visit.owner_ack && visit.can_acknowledge !== false;
    const canDispute =
        isOwner &&
        !!onDispute &&
        visit.status === 'confirmed' &&
        !openDispute &&
        (!visit.confirmed_at || daysBetween(visit.confirmed_at) <= DISPUTE_WINDOW_DAYS);

    return (
        <article
            className={cn(
                'rounded-2xl bg-white ring-1 ring-slate-200/80 transition-shadow hover:shadow-md print:break-inside-avoid print:shadow-none dark:bg-slate-900 dark:ring-slate-800',
                anomaly && 'ring-rose-300 dark:ring-rose-500/40',
                className,
            )}
        >
            <div className="flex items-start gap-3 p-4 sm:p-5">
                <button
                    type="button"
                    onClick={() => setOpen((v) => !v)}
                    aria-expanded={open}
                    aria-controls={bodyId}
                    className="min-w-0 flex-1 rounded-xl text-left focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none"
                >
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-500 dark:text-slate-400">
                        <span className="inline-flex items-center gap-1.5">
                            <CalendarDays className="size-4" aria-hidden />
                            {formatDate(visit.visit_date)}
                        </span>
                        <span
                            className={cn(
                                'inline-flex items-center gap-1.5 font-medium tabular-nums',
                                anomaly ? 'text-rose-600 dark:text-rose-400' : 'text-slate-700 dark:text-slate-300',
                            )}
                        >
                            <Gauge className="size-4" aria-hidden />
                            {formatKm(visit.odometer_km)}
                        </span>
                    </div>
                    <h3 className="mt-1.5 flex flex-wrap items-center gap-1.5 text-base font-semibold text-slate-900 dark:text-slate-50">
                        <span className="min-w-0 break-words">{visit.workshop.name ?? t('Ustaxona')}</span>
                        {visit.workshop.verified && (
                            <BadgeCheck className="size-4.5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-label={t('Tasdiqlangan ustaxona')} />
                        )}
                    </h3>
                    {visit.workshop.city && (
                        <p className="mt-0.5 inline-flex items-center gap-1 text-sm text-slate-500 dark:text-slate-400">
                            <MapPin className="size-3.5" aria-hidden />
                            {visit.workshop.city}
                        </p>
                    )}
                    {chips.length > 0 && (
                        <ul className="mt-3 flex flex-wrap gap-1.5" aria-label={t('Bajarilgan ishlar')}>
                            {shownChips.map((chip) => {
                                const meta = categoryMeta(chip.category);
                                const Icon = meta.icon;
                                return (
                                    <li
                                        key={chip.key}
                                        title={`${chip.category_label}: ${chip.title} · ${chip.action}`}
                                        className="inline-flex max-w-full items-center gap-1.5 rounded-lg bg-slate-100 px-2 py-1 text-xs font-medium text-slate-700 dark:bg-slate-800 dark:text-slate-300"
                                    >
                                        <Icon className={cn('size-3.5 shrink-0', meta.color)} aria-hidden />
                                        <span className="sr-only">{chip.category_label}: </span>
                                        {/* Qirqilish ustuvorligi qism nomida: nom to'liq sig'masa harakat matni yashirinadi (tor ekranda). */}
                                        <span className="min-w-0 truncate">{chip.title}</span>
                                        {chip.action && (
                                            <span className="hidden shrink-0 font-normal whitespace-nowrap text-slate-500 sm:inline dark:text-slate-400">
                                                · {chip.action}
                                            </span>
                                        )}
                                        {chip.count > 1 && (
                                            <span className="shrink-0 text-slate-500 tabular-nums dark:text-slate-400" aria-label={t(':count marta', { count: chip.count })}>
                                                ×{chip.count}
                                            </span>
                                        )}
                                    </li>
                                );
                            })}
                            {!open && chips.length > CLOSED_CHIPS && (
                                <li className="rounded-lg px-2 py-1 text-xs font-medium text-slate-500 tabular-nums dark:text-slate-400">
                                    +{chips.length - CLOSED_CHIPS}
                                </li>
                            )}
                        </ul>
                    )}
                </button>
                <div className="flex shrink-0 flex-col items-end gap-2">
                    <TrustBadge trust={visit.trust} size="sm" />
                    <button
                        type="button"
                        onClick={() => setOpen((v) => !v)}
                        aria-label={open ? t('Yopish') : t('Batafsil')}
                        className="grid size-11 place-items-center rounded-xl text-slate-500 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none print:hidden dark:text-slate-400 dark:hover:bg-slate-800"
                    >
                        <ChevronDown className={cn('size-5 transition-transform duration-200', open && 'rotate-180')} aria-hidden />
                    </button>
                </div>
            </div>

            <WorkshopContact visit={visit} source={isOwner ? 'garage' : 'share'} />

            <StatusStrip visit={visit} anomaly={anomaly} openDispute={openDispute} />

            <AnimatePresence initial={false}>
                {open && (
                    <motion.div
                        id={bodyId}
                        initial={{ height: 0, opacity: 0 }}
                        animate={{ height: 'auto', opacity: 1 }}
                        exit={{ height: 0, opacity: 0 }}
                        transition={{ duration: 0.2, ease: 'easeOut' }}
                        className="overflow-hidden"
                    >
                        <div className="space-y-5 border-t border-slate-100 p-4 sm:p-5 dark:border-slate-800">
                            <section>
                                <h4 className="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">{t('Bajarilgan ishlar')}</h4>
                                <ul className="mt-2 divide-y divide-slate-100 dark:divide-slate-800">
                                    {visit.items.map((item, i) => (
                                        <li key={i} className="flex items-start justify-between gap-3 py-2.5">
                                            <ItemIcon category={item.category} />
                                            <div className="min-w-0 flex-1">
                                                <p className="text-sm font-medium text-slate-900 dark:text-slate-100">
                                                    {item.category_label}
                                                    <span className="font-normal text-slate-500 dark:text-slate-400"> · {item.action_label}</span>
                                                </p>
                                                <p className="mt-0.5 text-sm break-words text-slate-600 dark:text-slate-400">{item.description}</p>
                                                {item.part_name && (
                                                    <p className="mt-0.5 text-xs break-words text-slate-500 dark:text-slate-400">
                                                        {t('Qism:')} {item.part_name}
                                                        {isOwner && item.part_number ? (
                                                            <span className="font-mono tracking-wider"> · {item.part_number}</span>
                                                        ) : null}
                                                    </p>
                                                )}
                                            </div>
                                            {isOwner && <ItemPrice item={item} />}
                                        </li>
                                    ))}
                                </ul>
                                {isOwner && visit.total_price != null && (
                                    <p className="mt-2 flex justify-between border-t border-slate-200 pt-2 text-sm font-semibold dark:border-slate-700">
                                        <span>{t('Jami')}</span>
                                        <span className="tabular-nums">{formatSum(visit.total_price)}</span>
                                    </p>
                                )}
                            </section>

                            {visit.evidence.length > 0 && (
                                <section>
                                    <h4 className="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">{t('Dalillar')}</h4>
                                    <ul className="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-4">
                                        {visit.evidence.map((e) => (
                                            <li key={e.public_id}>
                                                <EvidenceThumb
                                                    evidence={e}
                                                    onOpen={() => {
                                                        const idx = images.findIndex((img) => img.public_id === e.public_id);
                                                        if (idx >= 0) setLightbox(idx);
                                                    }}
                                                />
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            )}

                            {isOwner && (visit.workshop_note || visit.owner_note) && (
                                <section className="space-y-2 text-sm">
                                    {visit.workshop_note && (
                                        <p className="rounded-xl bg-slate-50 p-3 text-slate-700 dark:bg-slate-800/60 dark:text-slate-300">
                                            <span className="block text-xs font-medium text-slate-500 dark:text-slate-400">{t('Ustaxona izohi')}</span>
                                            {visit.workshop_note}
                                        </p>
                                    )}
                                    {visit.owner_note && (
                                        <p className="rounded-xl bg-slate-50 p-3 text-slate-700 dark:bg-slate-800/60 dark:text-slate-300">
                                            <span className="block text-xs font-medium text-slate-500 dark:text-slate-400">{t('Mening izohim')}</span>
                                            {visit.owner_note}
                                        </p>
                                    )}
                                </section>
                            )}

                            {isOwner && visit.dispute && (
                                <section className="rounded-xl bg-rose-50/70 p-3 text-sm ring-1 ring-rose-200 dark:bg-rose-500/5 dark:ring-rose-500/30">
                                    <p className="flex items-center justify-between gap-2 font-medium text-rose-800 dark:text-rose-300">
                                        <span className="inline-flex items-center gap-1.5">
                                            <MessageSquareWarning className="size-4" aria-hidden />
                                            {t('E‘tiroz')}
                                        </span>
                                        <Badge tone={visit.dispute.is_open ? 'danger' : 'gray'}>{visit.dispute.status_label}</Badge>
                                    </p>
                                    {visit.dispute.reason !== null ? (
                                        <p className="mt-1.5 text-slate-700 dark:text-slate-300">{visit.dispute.reason}</p>
                                    ) : (
                                        <p className="mt-1.5 text-slate-500 italic dark:text-slate-400">
                                            {t('E‘tirozni oldingi egasi bildirgan — uning matni maxfiylik uchun ko‘rsatilmaydi.')}
                                        </p>
                                    )}
                                    {visit.dispute.workshop_response && (
                                        <p className="mt-2 text-slate-600 dark:text-slate-400">
                                            <span className="font-medium">{t('Ustaxona javobi:')} </span>
                                            {visit.dispute.workshop_response}
                                        </p>
                                    )}
                                    {visit.dispute.resolution_note && (
                                        <p className="mt-2 text-slate-600 dark:text-slate-400">
                                            <span className="font-medium">{t('Moderator qarori:')} </span>
                                            {visit.dispute.resolution_note}
                                        </p>
                                    )}
                                </section>
                            )}

                            <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                                <Provenance icon={<UserRound className="size-4" />} label={t('Usta')} value={visit.mechanic_name ?? '—'} />
                                <Provenance icon={<CircleCheck className="size-4" />} label={t('Tasdiqlagan')} value={visit.confirmed_by_name ?? '—'} />
                                <Provenance icon={<CalendarDays className="size-4" />} label={t('Bajarilgan sana')} value={formatDate(visit.visit_date)} />
                                <Provenance icon={<PencilLine className="size-4" />} label={t('Kiritilgan sana')} value={formatDate(visit.entered_at)} />
                            </dl>

                            {(canAcknowledge || canDispute) && (
                                <div className="flex flex-col gap-2 sm:flex-row">
                                    {canAcknowledge && (
                                        <Button onClick={() => onAcknowledge?.(visit.public_id)} icon={<CircleCheck className="size-4" />}>
                                            {t('Hammasi to‘g‘ri')}
                                        </Button>
                                    )}
                                    {canDispute && (
                                        <Button variant="secondary" onClick={() => onDispute?.(visit.public_id)} icon={<MessageSquareWarning className="size-4" />}>
                                            {t('E‘tiroz bildirish')}
                                        </Button>
                                    )}
                                </div>
                            )}
                        </div>
                    </motion.div>
                )}
            </AnimatePresence>

            {/* Chop etishda yopiq karta ham ishlar tafsiloti bilan chiqadi. */}
            {!open && visit.items.length > 0 && (
                <ul className="hidden space-y-1 border-t border-slate-200 px-4 py-3 text-xs text-slate-700 print:block">
                    {visit.items.map((item, i) => (
                        <li key={i}>
                            <span className="font-medium">
                                {item.category_label} · {item.action_label}
                            </span>
                            {item.description ? ` — ${item.description}` : ''}
                            {item.part_name ? ` (${item.part_name})` : ''}
                        </li>
                    ))}
                </ul>
            )}

            <Lightbox images={images} index={lightbox} onChange={setLightbox} />
        </article>
    );
}

function StatusStrip({ visit, anomaly, openDispute }: { visit: Visit; anomaly: boolean; openDispute: boolean }) {
    const badges: { key: string; tone: 'danger' | 'warning' | 'info' | 'success' | 'gray'; icon?: ReactNode; text: string }[] = [];
    if (anomaly) badges.push({ key: 'anomaly', tone: 'danger', icon: <TriangleAlert className="size-3.5" />, text: t('Probeg anomaliyasi') });
    if (openDispute) badges.push({ key: 'dispute', tone: 'danger', icon: <MessageSquareWarning className="size-3.5" />, text: t('Ochiq nizo') });
    else if (visit.disputed) badges.push({ key: 'disputed', tone: 'gray', text: t('Nizo ko‘rib chiqilgan') });
    if (visit.workshop.blocked) badges.push({ key: 'blocked', tone: 'danger', icon: <Ban className="size-3.5" />, text: t('Ustaxona bloklangan') });
    // Ochiq nizo va "Egasi tasdiqlagan" bir yozuvda birga ko'rinmaydi (e'tiroz tasdiqni bekor qiladi).
    if (visit.owner_ack && !openDispute) badges.push({ key: 'ack', tone: 'success', icon: <CircleCheck className="size-3.5" />, text: t('Egasi tasdiqlagan') });
    if (visit.is_correction) badges.push({ key: 'correction', tone: 'info', icon: <PencilLine className="size-3.5" />, text: t('Tuzatish yozuvi') });
    if (visit.corrected_by) badges.push({ key: 'corrected', tone: 'info', text: t('Keyinroq tuzatilgan') });
    if (visit.entered_late) badges.push({ key: 'late', tone: 'warning', text: t('Kech kiritilgan') });
    if (visit.status === 'draft' || visit.status === 'submitted')
        badges.push({ key: 'status', tone: 'gray', text: visit.status_label ?? visit.status });

    if (badges.length === 0) return null;

    return (
        <div className="flex flex-wrap gap-1.5 px-4 pb-4 sm:px-5">
            {badges.map((b) => (
                <Badge key={b.key} tone={b.tone}>
                    {b.icon}
                    {b.text}
                </Badge>
            ))}
        </div>
    );
}

/** Fayl rasmmi: server `is_image` (mime image/*) beradi; bo'lmasa turiga qaraladi. */
function isImageEvidence(evidence: VisitEvidence): boolean {
    return evidence.is_image ?? evidence.type === 'photo';
}

/**
 * Satr narxi "Jami" bilan mos bo'lishi uchun: soni > 1 bo'lsa "4 × 3 200 000 = 12 800 000 so'm", aks holda bitta summa.
 */
function ItemPrice({ item }: { item: Visit['items'][number] }) {
    const unit = item.unit_price ?? item.price;
    if (unit === null || unit === undefined) return null;
    const quantity = item.quantity ?? 1;
    const total = item.line_total ?? Math.round(quantity * unit);
    const multiple = quantity !== 1;

    return (
        <span data-item-price className="shrink-0 text-right text-sm tabular-nums text-slate-700 dark:text-slate-300">
            {multiple ? (
                <>
                    <span className="block text-xs text-slate-500 dark:text-slate-400">
                        {formatNumber(quantity)} × {formatNumber(unit)}
                    </span>
                    <span className="block font-medium">= {formatSum(total)}</span>
                </>
            ) : (
                formatSum(total)
            )}
        </span>
    );
}

function ItemIcon({ category }: { category: string }) {
    const meta = categoryMeta(category);
    const Icon = meta.icon;
    return (
        <span className="mt-0.5 grid size-7 shrink-0 place-items-center rounded-lg bg-slate-100 dark:bg-slate-800" aria-hidden>
            <Icon className={cn('size-4', meta.color)} />
        </span>
    );
}

function Provenance({ icon, label, value }: { icon: ReactNode; label: string; value: string }) {
    return (
        <div className="flex min-w-0 items-start gap-2 text-slate-600 dark:text-slate-400">
            <span className="mt-0.5 shrink-0 text-slate-400 dark:text-slate-500" aria-hidden>
                {icon}
            </span>
            <dt className="shrink-0">{label}:</dt>
            <dd className="min-w-0 font-medium break-words text-slate-900 dark:text-slate-100">{value}</dd>
        </div>
    );
}

function EvidenceThumb({ evidence, onOpen }: { evidence: VisitEvidence; onOpen: () => void }) {
    const [failed, setFailed] = useState(false);
    const isImage = isImageEvidence(evidence);
    const label = evidence.type_label ?? (evidence.type === 'receipt' ? t('Chek') : evidence.type === 'document' ? t('Hujjat') : t('Surat'));
    const tile =
        'flex aspect-square w-full flex-col items-center justify-center gap-1 overflow-hidden rounded-xl bg-slate-100 text-xs font-medium text-slate-600 ring-1 ring-slate-200 transition hover:ring-emerald-400 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700';

    if (!evidence.url) {
        return (
            <div className={tile} aria-label={t(':label (mavjud emas)', { label })}>
                <FileText className="size-5" aria-hidden />
                {label}
            </div>
        );
    }

    if (isImage && !failed) {
        return (
            <button type="button" onClick={onOpen} className={tile} aria-label={t('Kattalashtirish: :label', { label })}>
                <img src={evidence.url} alt={label} loading="lazy" className="size-full object-cover" onError={() => setFailed(true)} />
            </button>
        );
    }

    return (
        <a href={evidence.url} target="_blank" rel="noopener noreferrer" className={tile}>
            {evidence.type === 'receipt' ? <Receipt className="size-5" aria-hidden /> : <FileText className="size-5" aria-hidden />}
            {label}
        </a>
    );
}

function Lightbox({ images, index, onChange }: { images: VisitEvidence[]; index: number | null; onChange: (i: number | null) => void }) {
    const close = useCallback(() => onChange(null), [onChange]);
    const step = useCallback(
        (delta: number) => {
            if (index === null || images.length === 0) return;
            onChange((index + delta + images.length) % images.length);
        },
        [index, images.length, onChange],
    );

    useEffect(() => {
        if (index === null) return;
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') close();
            if (e.key === 'ArrowRight') step(1);
            if (e.key === 'ArrowLeft') step(-1);
        };
        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
    }, [index, close, step]);

    const current = index !== null ? images[index] : undefined;

    return (
        <AnimatePresence>
            {current?.url && (
                <motion.div
                    role="dialog"
                    aria-modal="true"
                    aria-label={t('Dalil surati')}
                    className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/90 p-4"
                    initial={{ opacity: 0 }}
                    animate={{ opacity: 1 }}
                    exit={{ opacity: 0 }}
                    transition={{ duration: 0.15 }}
                    onClick={close}
                >
                    <img
                        src={current.url}
                        alt={t('Dalil surati')}
                        className="max-h-full max-w-full rounded-xl object-contain"
                        onClick={(e) => e.stopPropagation()}
                    />
                    <button
                        type="button"
                        onClick={close}
                        aria-label={t('Yopish')}
                        className="absolute top-[max(1rem,env(safe-area-inset-top))] right-4 grid size-11 place-items-center rounded-full bg-white/10 text-white hover:bg-white/20"
                    >
                        <X className="size-5" />
                    </button>
                    {images.length > 1 && (
                        <>
                            <button
                                type="button"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    step(-1);
                                }}
                                aria-label={t('Oldingi')}
                                className="absolute left-3 grid size-11 place-items-center rounded-full bg-white/10 text-white hover:bg-white/20"
                            >
                                <ChevronLeft className="size-6" />
                            </button>
                            <button
                                type="button"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    step(1);
                                }}
                                aria-label={t('Keyingi')}
                                className="absolute right-3 grid size-11 place-items-center rounded-full bg-white/10 text-white hover:bg-white/20"
                            >
                                <ChevronRight className="size-6" />
                            </button>
                            <p className="absolute bottom-[max(1rem,env(safe-area-inset-bottom))] text-sm text-white/80 tabular-nums">
                                {(index ?? 0) + 1} / {images.length}
                            </p>
                        </>
                    )}
                </motion.div>
            )}
        </AnimatePresence>
    );
}

export default VisitCard;

/** XSRF cookie'dan token (Laravel `XSRF-TOKEN`) — hisoblagich POST'i uchun. */
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * «Burilish» (T027): har bir yozuv — ustaxona vitrinasi. Xaridor/ega servisga qo'ng'iroq qiladi yoki
 * xaritada ochadi; bosilish ustaxona panelida «saytdan kelgan mijozlar» sifatida sanaladi.
 */
function WorkshopContact({ visit, source }: { visit: Visit; source: 'share' | 'garage' }) {
    const { t } = useT();
    const w = visit.workshop;
    if (w.blocked || (!w.phone && !w.map_url)) return null;

    const track = (channel: 'call' | 'map') => {
        if (!w.contact_url) return;
        try {
            void fetch(w.contact_url, {
                method: 'POST',
                keepalive: true,
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ channel, source }),
            }).catch(() => undefined);
        } catch {
            // Hisoblagich ishlamasa ham havola ochilaveradi.
        }
    };

    const btn =
        'inline-flex min-h-10 items-center gap-1.5 rounded-xl px-3 py-2 text-sm font-medium ring-1 transition-colors focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none';

    return (
        <div className="flex flex-wrap items-center gap-2 border-t border-slate-100 px-4 py-3 sm:px-5 print:hidden dark:border-slate-800">
            <div className="mr-auto min-w-0 text-xs text-slate-500 dark:text-slate-400">
                {w.address && <p className="truncate">{w.address}</p>}
                {(w.confirmed_visits ?? 0) > 0 && (
                    <p className="font-medium text-emerald-700 dark:text-emerald-400">
                        {t('Bu servisda :count ta tasdiqlangan ta’mir', { count: w.confirmed_visits ?? 0 })}
                    </p>
                )}
            </div>
            {w.phone && (
                <a
                    href={`tel:${w.phone}`}
                    onClick={() => track('call')}
                    className={cn(btn, 'bg-emerald-600 text-white ring-emerald-600 hover:bg-emerald-700')}
                    aria-label={t('Ustaxonaga qo‘ng‘iroq qilish: :phone', { phone: w.phone_display ?? w.phone })}
                >
                    <Phone className="size-4" aria-hidden />
                    {t('Qo‘ng‘iroq qilish')}
                </a>
            )}
            {w.map_url && (
                <a
                    href={w.map_url}
                    target="_blank"
                    rel="noopener noreferrer"
                    onClick={() => track('map')}
                    className={cn(btn, 'bg-white text-slate-700 ring-slate-200 hover:bg-slate-50 dark:bg-slate-900 dark:text-slate-200 dark:ring-slate-700 dark:hover:bg-slate-800')}
                >
                    <Navigation className="size-4" aria-hidden />
                    {t('Xaritada')}
                </a>
            )}
        </div>
    );
}
