import { Head } from '@inertiajs/react';
import { motion } from 'motion/react';
import {
    BadgeCheck,
    CalendarClock,
    CircleCheck,
    Gauge,
    MessageSquareWarning,
    Printer,
    ShieldAlert,
    ShieldCheck,
    ShieldHalf,
    TriangleAlert,
    Users,
    Wrench,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { cn } from '../../Components/cn';
import { Disclaimer } from '../../Components/Disclaimer';
import { formatDate, formatKm, formatNumber } from '../../Components/format';
import { OdometerChart } from '../../Components/OdometerChart';
import { PublicShell } from '../../Components/PublicShell';
import { Timeline } from '../../Components/Timeline';
import { PhotoLightbox, VehicleThumb, vehiclePhotoAlt } from '../../Components/VehiclePhoto';
import { TRUST_LEVEL_LABEL, TRUST_LEVEL_STYLE } from '../../Components/trust';
import { Button } from '../../Components/ui/Button';
import { Card } from '../../Components/ui/Card';
import { Stat } from '../../Components/ui/Stat';
import type { OdometerPoint, ShareSummary, TrustLevel, VehiclePublic, Visit } from '../../types';

interface Props {
    vehicle: VehiclePublic;
    visits: Visit[];
    summary: ShareSummary;
    chart: OdometerPoint[];
    share: { expires_at: string };
    generated_at: string;
}

const fadeUp = { initial: { opacity: 0, y: 8 }, animate: { opacity: 1, y: 0 } };

export default function Share({ vehicle, visits, summary, chart, share, generated_at }: Props) {
    const title = `${vehicle.brand} ${vehicle.model} ${vehicle.year}`;
    const [zoom, setZoom] = useState(false);
    const photoAlt = vehiclePhotoAlt(vehicle);

    return (
        <PublicShell
            actions={
                // Mobilda faqat ikonka (matn ikki qatorga sinmasin), sm+ da matn bilan.
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => window.print()}
                    aria-label="Chop etish"
                    title="Chop etish"
                    data-print-button
                    className="min-h-11 min-w-11 gap-0 px-0 whitespace-nowrap sm:gap-2 sm:px-3"
                    icon={<Printer className="size-5 sm:size-4" aria-hidden />}
                >
                    <span className="hidden sm:inline">Chop etish</span>
                </Button>
            }
        >
            <Head title={`${title} — xizmat tarixi`}>
                <meta name="robots" content="noindex, nofollow" />
                <meta name="referrer" content="no-referrer" />
            </Head>

            <div className="space-y-6 sm:space-y-8">
                {/* Sarlavha */}
                <motion.header {...fadeUp} transition={{ duration: 0.22 }}>
                    <p className="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-xs font-medium text-emerald-700 ring-1 ring-emerald-600/20 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-400/30">
                        <ShieldCheck className="size-3.5" aria-hidden />
                        Platformada qayd etilgan xizmat tarixi
                    </p>
                    <div className="mt-3 flex items-center gap-4">
                        {vehicle.photo && (
                            <button
                                type="button"
                                onClick={() => setZoom(true)}
                                aria-label={`${photoAlt} — kattalashtirish`}
                                className="shrink-0 rounded-2xl focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 focus-visible:outline-none dark:focus-visible:ring-offset-slate-950"
                            >
                                <VehicleThumb photo={vehicle.photo} alt={photoAlt} className="size-24 rounded-2xl shadow-sm sm:size-28" />
                            </button>
                        )}
                        <h1 className="min-w-0 text-3xl font-semibold tracking-tight text-balance break-words sm:text-4xl">
                            {vehicle.brand} {vehicle.model}
                            <span className="ml-2 font-normal text-slate-500 tabular-nums dark:text-slate-400">{vehicle.year}</span>
                        </h1>
                    </div>
                    {vehicle.photo && <PhotoLightbox src={vehicle.photo.full} alt={photoAlt} open={zoom} onClose={() => setZoom(false)} />}
                    <dl className="mt-4 flex flex-wrap gap-x-6 gap-y-3 text-sm">
                        <Meta label="VIN">
                            <span className="font-mono tracking-wider break-all">{vehicle.vin}</span>
                        </Meta>
                        {vehicle.plate && (
                            <Meta label="Davlat raqami">
                                <span className="rounded-md bg-white px-2 py-0.5 font-mono tracking-wider ring-1 ring-slate-300 dark:bg-slate-900 dark:ring-slate-700">
                                    {vehicle.plate}
                                </span>
                            </Meta>
                        )}
                        {vehicle.color && <Meta label="Rang">{vehicle.color}</Meta>}
                        {vehicle.engine && <Meta label="Dvigatel">{vehicle.engine}</Meta>}
                        <Meta label="Egalar soni">
                            <span className="tabular-nums">{vehicle.owners_count}</span>
                        </Meta>
                    </dl>
                </motion.header>

                {/* Xulosa */}
                <motion.div {...fadeUp} transition={{ duration: 0.22, delay: 0.05 }}>
                    <SummaryCard summary={summary} />
                </motion.div>

                {/* Statistikalar */}
                <motion.section {...fadeUp} transition={{ duration: 0.22, delay: 0.1 }} className="grid grid-cols-2 gap-3 sm:grid-cols-4" aria-label="Qisqa ko‘rsatkichlar">
                    <Stat icon={<Wrench />} label="Tashriflar" value={formatNumber(summary.visits_count)} hint={`${summary.workshops_count} ta ustaxona`} />
                    <Stat icon={<Gauge />} label="Oxirgi probeg" value={formatKm(summary.last_km)} hint={formatDate(summary.last_visit_date)} />
                    <Stat icon={<Users />} label="Egalar soni" value={formatNumber(vehicle.owners_count)} />
                    <Stat
                        icon={<TriangleAlert />}
                        label="Anomaliyalar"
                        value={formatNumber(summary.anomalies)}
                        tone={summary.anomalies > 0 ? 'danger' : 'success'}
                        hint={summary.anomalies > 0 ? 'Probeg kamaygan' : 'Topilmadi'}
                    />
                </motion.section>

                {/* Grafik */}
                <motion.div {...fadeUp} transition={{ duration: 0.22, delay: 0.15 }}>
                    <Card className="p-4 sm:p-6 print:break-inside-avoid print:shadow-none">
                        <h2 className="text-base font-semibold">Probeg dinamikasi</h2>
                        <p className="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Har bir tasdiqlangan tashrifdagi odometr ko‘rsatkichi</p>
                        <OdometerChart points={chart} className="mt-4" />
                    </Card>
                </motion.div>

                {/* Timeline */}
                <section aria-labelledby="history-title">
                    <div className="mb-4 flex items-end justify-between gap-3">
                        <div>
                            <h2 id="history-title" className="text-lg font-semibold">
                                Xizmat tarixi
                            </h2>
                            <p className="text-sm text-slate-500 dark:text-slate-400">
                                {summary.first_visit_date
                                    ? `${formatDate(summary.first_visit_date)} — ${formatDate(summary.last_visit_date)}`
                                    : 'Tasdiqlangan yozuvlar'}
                            </p>
                        </div>
                    </div>
                    <Timeline
                        visits={visits}
                        variant="public"
                        emptyTitle="Qayd etilgan tashriflar yo‘q"
                        emptyDescription="Bu mashina platformada ro‘yxatdan o‘tgan, lekin hali tasdiqlangan xizmat yozuvi yo‘q."
                    />
                </section>

                <Disclaimer />

                <p className="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-center text-xs text-slate-500 dark:text-slate-400">
                    <span className="inline-flex items-center gap-1">
                        <CalendarClock className="size-3.5" aria-hidden />
                        Hisobot vaqti: {formatDate(generated_at)}
                    </span>
                    <span className="print:hidden">Havola amal qiladi: {formatDate(share.expires_at)} gacha</span>
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex min-h-11 items-center gap-1.5 rounded-xl px-2 font-medium whitespace-nowrap text-emerald-700 hover:underline focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none sm:hidden print:hidden dark:text-emerald-400"
                    >
                        <Printer className="size-3.5" aria-hidden />
                        Chop etish / PDF
                    </button>
                </p>
            </div>
        </PublicShell>
    );
}

function Meta({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="min-w-0">
            <dt className="text-xs text-slate-500 dark:text-slate-400">{label}</dt>
            <dd className="mt-0.5 font-medium text-slate-900 dark:text-slate-100">{children}</dd>
        </div>
    );
}

const LEVEL_ICON = { high: ShieldCheck, medium: ShieldHalf, low: ShieldAlert } as const;

const LEVEL_TEXT: Record<TrustLevel, string> = {
    high: 'Yozuvlarning aksariyati tasdiqlangan ustaxonalardan, dalillar bilan va egasi tomonidan tasdiqlangan.',
    medium: 'Yozuvlar bor, lekin ularning bir qismi to‘liq tasdiqlanmagan yoki dalilsiz. Tafsilotlarni ko‘rib chiqing.',
    low: 'Tarixda jiddiy ogohlantirishlar bor yoki yozuvlar kam tasdiqlangan. Belgilangan har bir yozuvni alohida tekshiring.',
};

function SummaryCard({ summary }: { summary: ShareSummary }) {
    const level = summary.trust.level;
    const warnings: { icon: ReactNode; text: string; tone: 'danger' | 'warning' }[] = [];

    if (summary.anomalies > 0)
        warnings.push({ icon: <Gauge className="size-4" />, text: `${summary.anomalies} ta yozuvda probeg oldingisidan kam (anomaliya)`, tone: 'danger' });
    if (summary.open_disputes > 0)
        warnings.push({ icon: <MessageSquareWarning className="size-4" />, text: `${summary.open_disputes} ta yozuv bo‘yicha ochiq nizo bor`, tone: 'danger' });
    if (summary.blocked_workshop_visits > 0)
        warnings.push({ icon: <ShieldAlert className="size-4" />, text: `${summary.blocked_workshop_visits} ta yozuv bloklangan ustaxonadan`, tone: 'danger' });
    if (summary.late_entries > 0)
        warnings.push({ icon: <CalendarClock className="size-4" />, text: `${summary.late_entries} ta yozuv kech (30 kundan keyin) kiritilgan`, tone: 'warning' });
    if (summary.corrected > 0)
        warnings.push({ icon: <TriangleAlert className="size-4" />, text: `${summary.corrected} ta yozuv keyinroq tuzatilgan`, tone: 'warning' });

    if (!level) {
        return (
            <Card className="p-5 sm:p-6">
                <p className="text-base font-semibold">Hali baholash uchun yozuv yo‘q</p>
                <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">Ishonch darajasi tasdiqlangan tashriflar asosida hisoblanadi.</p>
            </Card>
        );
    }

    const style = TRUST_LEVEL_STYLE[level];
    const Icon = LEVEL_ICON[level];
    const average = summary.trust.average === null ? null : Math.round(summary.trust.average);
    const redFlags = summary.anomalies + summary.open_disputes + summary.blocked_workshop_visits > 0;
    // Ballning o'zi qaysi darajaga to'g'ri keladi (70+ yashil, 40–69 sariq, 40 dan past qizil).
    const scoreLevel: TrustLevel = average === null ? level : average >= 70 ? 'high' : average >= 40 ? 'medium' : 'low';
    const loweredByFlags = redFlags && level === 'low' && scoreLevel !== 'low';
    const headline = redFlags ? 'Ogohlantirishlar bor' : (summary.trust.level_label ?? TRUST_LEVEL_LABEL[level]);

    return (
        <Card className="relative overflow-hidden p-5 sm:p-6 print:break-inside-avoid print:shadow-none">
            <div aria-hidden className={cn('pointer-events-none absolute -top-16 -right-16 size-48 rounded-full opacity-60 blur-3xl', style.bg)} />
            <div className="relative flex flex-col gap-5 sm:flex-row sm:items-center">
                <div className={cn('grid size-16 shrink-0 place-items-center rounded-2xl ring-1 ring-inset', style.bg, style.text, style.ring)}>
                    <Icon className="size-8" aria-hidden />
                </div>
                <div className="min-w-0 flex-1">
                    <p className="text-xs font-medium tracking-wide text-slate-500 uppercase dark:text-slate-400">Umumiy xulosa</p>
                    <p className={cn('mt-0.5 text-xl font-semibold text-balance', style.text)}>{headline}</p>
                    <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">{LEVEL_TEXT[level]}</p>
                </div>
            </div>

            {average !== null && (
                <div className="relative mt-5 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200/80 ring-inset dark:bg-slate-800/50 dark:ring-slate-700/60">
                    <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                        <p className="text-sm text-slate-600 dark:text-slate-400">Yozuvlarning o‘rtacha ishonch bali</p>
                        <p className="text-lg font-semibold text-slate-900 tabular-nums dark:text-slate-50">
                            {average}
                            <span className="text-sm font-normal text-slate-500 dark:text-slate-400"> / 100</span>
                        </p>
                    </div>
                    <div
                        className="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700"
                        role="img"
                        aria-label={`O‘rtacha ishonch bali ${average} / 100`}
                    >
                        <div className={cn('h-full rounded-full', TRUST_LEVEL_STYLE[scoreLevel].dot)} style={{ width: `${Math.min(100, Math.max(0, average))}%` }} />
                    </div>
                    {loweredByFlags && (
                        <p className="mt-2 text-xs text-slate-600 dark:text-slate-400">
                            Ball bo‘yicha daraja — “{TRUST_LEVEL_LABEL[scoreLevel].toLowerCase()}”, lekin umumiy xulosa quyidagi jiddiy ogohlantirishlar
                            (probeg anomaliyasi, ochiq nizo yoki bloklangan ustaxona) tufayli pasaytirilgan.
                        </p>
                    )}
                </div>
            )}

            <p className="relative mt-5 text-xs font-medium text-slate-500 dark:text-slate-400">Yozuvlar ishonch darajasi bo‘yicha</p>
            <div className="relative mt-2 grid grid-cols-3 gap-2 text-center">
                {(['high', 'medium', 'low'] as const).map((l) => (
                    <div key={l} className={cn('rounded-xl px-2 py-2.5 ring-1 ring-inset', TRUST_LEVEL_STYLE[l].bg, TRUST_LEVEL_STYLE[l].ring)}>
                        <p className={cn('text-lg font-semibold tabular-nums', TRUST_LEVEL_STYLE[l].text)}>{summary.trust.counts[l]}</p>
                        <p className="text-xs text-slate-600 dark:text-slate-400">{l === 'high' ? 'yuqori' : l === 'medium' ? 'o‘rtacha' : 'past'}</p>
                    </div>
                ))}
            </div>

            <ul className="relative mt-5 space-y-2">
                {warnings.length === 0 ? (
                    <li className="flex items-center gap-2 text-sm text-emerald-700 dark:text-emerald-300">
                        <CircleCheck className="size-4 shrink-0" aria-hidden />
                        Probeg anomaliyasi va ochiq nizolar topilmadi
                    </li>
                ) : (
                    warnings.map((w, i) => (
                        <li
                            key={i}
                            className={cn(
                                'flex items-start gap-2 rounded-xl px-3 py-2 text-sm print:break-inside-avoid',
                                w.tone === 'danger'
                                    ? 'bg-rose-50 text-rose-800 dark:bg-rose-500/10 dark:text-rose-300'
                                    : 'bg-amber-50 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300',
                            )}
                        >
                            <span className="mt-0.5 shrink-0" aria-hidden>
                                {w.icon}
                            </span>
                            {w.text}
                        </li>
                    ))
                )}
                {summary.visits_count > 0 && (
                    <li className="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-400">
                        <BadgeCheck className="size-4 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden />
                        {summary.verified_workshop_visits} / {summary.visits_count} ta yozuv tasdiqlangan ustaxonalardan
                    </li>
                )}
            </ul>
        </Card>
    );
}
