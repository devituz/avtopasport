import { Link, router } from '@inertiajs/react';
import { ArrowRight, Car, Check, CircleX, Gauge, Inbox, Plus, QrCode, ShieldCheck, TriangleAlert, X } from 'lucide-react';
import { motion, useReducedMotion } from 'motion/react';
import { useState } from 'react';
import { cn } from '@/Components/cn';
import { formatDate, formatKm } from '@/Components/format';
import { VehicleThumb, vehiclePhotoAlt } from '@/Components/VehiclePhoto';
import { Button, Card, EmptyState, LinkButton } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { formatPlate } from '@/lib/phone';
import { VehicleStatusBadge } from '@/lib/VehicleStatusBadge';
import { route } from '@/lib/route';
import type { GarageVehicle, IncomingTransfer, RejectedClaim } from '@/types';

export default function GarageIndex({
    vehicles,
    incomingTransfers,
    rejectedClaims = [],
}: {
    vehicles: GarageVehicle[];
    incomingTransfers: IncomingTransfer[];
    rejectedClaims?: RejectedClaim[];
}) {
    const reduce = useReducedMotion();

    return (
        <AppLayout title="Garaj">
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900 sm:text-3xl dark:text-white">Garajim</h1>
                    <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        {vehicles.length > 0
                            ? `${vehicles.length} ta mashina · platformada qayd etilgan xizmat tarixi`
                            : 'Mashinangizni qo‘shing va uning xizmat tarixini kuzating'}
                    </p>
                </div>
                {vehicles.length > 0 && (
                    <LinkButton href={route('vehicles.create')} icon={<Plus className="size-4" />} className="hidden sm:inline-flex">
                        Mashina qo‘shish
                    </LinkButton>
                )}
            </div>

            {incomingTransfers.length > 0 && (
                <section aria-labelledby="incoming-title" className="mt-6 space-y-3">
                    <h2 id="incoming-title" className="flex items-center gap-2 text-sm font-semibold text-amber-800 dark:text-amber-300">
                        <Inbox className="size-4" /> Sizga topshirilayotgan mashinalar
                    </h2>
                    {incomingTransfers.map((t) => (
                        <IncomingTransferCard key={t.public_id} transfer={t} />
                    ))}
                </section>
            )}

            {rejectedClaims.length > 0 && (
                <section id="rejected-claims" aria-labelledby="rejected-title" className="mt-6 scroll-mt-24 space-y-3">
                    <h2 id="rejected-title" className="flex items-center gap-2 text-sm font-semibold text-rose-800 dark:text-rose-300">
                        <CircleX className="size-4" /> Rad etilgan da‘volar
                    </h2>
                    {rejectedClaims.map((c) => (
                        <RejectedClaimCard key={c.id} claim={c} />
                    ))}
                </section>
            )}

            {vehicles.length === 0 ? (
                <Onboarding />
            ) : (
                <motion.ul
                    className="mt-6 grid gap-4 sm:grid-cols-2"
                    initial={reduce ? false : 'hidden'}
                    animate="show"
                    variants={{ hidden: {}, show: { transition: { staggerChildren: 0.05 } } }}
                >
                    {vehicles.map((v) => (
                        <motion.li
                            key={v.public_id}
                            variants={{ hidden: { opacity: 0, y: 8 }, show: { opacity: 1, y: 0, transition: { duration: 0.2 } } }}
                        >
                            <VehicleCard vehicle={v} />
                        </motion.li>
                    ))}
                </motion.ul>
            )}
        </AppLayout>
    );
}

function VehicleCard({ vehicle: v }: { vehicle: GarageVehicle }) {
    const risky = v.anomalies_count > 0 || v.disputed_count > 0;

    return (
        <Link
            href={route('vehicles.show', v.public_id)}
            prefetch
            className="group block rounded-2xl focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 focus-visible:outline-none dark:focus-visible:ring-offset-slate-950"
        >
            <Card className="h-full overflow-hidden transition duration-200 group-hover:-translate-y-0.5 group-hover:shadow-md">
                <div className="flex items-start justify-between gap-3 p-5 pb-4">
                    <div className="flex min-w-0 items-center gap-3">
                        {v.photo ? (
                            <VehicleThumb photo={v.photo} alt={vehiclePhotoAlt(v)} className="size-16 rounded-2xl" />
                        ) : (
                            <span className="grid size-12 shrink-0 place-items-center rounded-2xl bg-gradient-to-br from-slate-100 to-slate-200 text-slate-700 dark:from-slate-800 dark:to-slate-900 dark:text-slate-200">
                                <Car className="size-6" />
                            </span>
                        )}
                        <div className="min-w-0">
                            <h3 className="truncate font-semibold text-slate-900 dark:text-white">
                                {v.brand} {v.model}
                            </h3>
                            <p className="text-sm text-slate-500 dark:text-slate-400">
                                {v.year} · {v.color}
                            </p>
                        </div>
                    </div>
                    <VehicleStatusBadge status={v.status} label={v.status_label} ownership={v.ownership_status} />
                </div>

                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 px-5 text-xs text-slate-500 dark:text-slate-400">
                    <span className="font-mono tracking-wider text-slate-700 dark:text-slate-300">{v.vin}</span>
                    {v.plate && (
                        <span className="rounded-md bg-slate-100 px-1.5 py-0.5 font-mono font-semibold tracking-wider text-slate-800 ring-1 ring-slate-300 dark:bg-slate-800 dark:text-slate-100 dark:ring-slate-700">
                            {formatPlate(v.plate)}
                        </span>
                    )}
                </div>

                <dl className="mt-4 grid grid-cols-3 divide-x divide-slate-100 border-t border-slate-100 dark:divide-slate-800 dark:border-slate-800">
                    <MiniStat label="Tashriflar" value={String(v.visits_count)} />
                    <MiniStat label="Oxirgi probeg" value={formatKm(v.last_km)} />
                    <MiniStat label="Oxirgi tashrif" value={formatDate(v.last_visit_date)} />
                </dl>

                <div
                    className={cn(
                        'flex items-center justify-between gap-2 px-5 py-3 text-sm',
                        risky
                            ? 'bg-rose-50 text-rose-800 dark:bg-rose-500/10 dark:text-rose-300'
                            : v.visits_count > 0
                              ? 'bg-emerald-50/70 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300'
                              : 'bg-slate-50 text-slate-600 dark:bg-slate-800/40 dark:text-slate-400',
                    )}
                >
                    <span className="flex items-center gap-2">
                        {risky ? <TriangleAlert className="size-4" /> : <ShieldCheck className="size-4" />}
                        {risky
                            ? [
                                  v.anomalies_count > 0 && `${v.anomalies_count} ta probeg anomaliyasi`,
                                  v.disputed_count > 0 && `${v.disputed_count} ta e'tirozdagi yozuv`,
                              ]
                                  .filter(Boolean)
                                  .join(' · ')
                            : v.visits_count > 0
                              ? 'Ogohlantirishlar yo‘q'
                              : 'Hali tasdiqlangan tashrif yo‘q'}
                    </span>
                    <ArrowRight className="size-4 transition-transform group-hover:translate-x-0.5" />
                </div>
            </Card>
        </Link>
    );
}

function MiniStat({ label, value }: { label: string; value: string }) {
    return (
        <div className="px-3 py-3 text-center">
            <dt className="text-[11px] text-slate-500 dark:text-slate-400">{label}</dt>
            <dd className="mt-0.5 truncate text-sm font-semibold text-slate-900 tabular-nums dark:text-slate-100">{value}</dd>
        </div>
    );
}

function IncomingTransferCard({ transfer: t }: { transfer: IncomingTransfer }) {
    const [busy, setBusy] = useState<'accept' | 'decline' | null>(null);

    const act = (kind: 'accept' | 'decline') => {
        router.post(
            route(kind === 'accept' ? 'transfers.accept' : 'transfers.decline', t.public_id),
            {},
            { preserveScroll: true, onStart: () => setBusy(kind), onFinish: () => setBusy(null) },
        );
    };

    return (
        <Card className="flex flex-col gap-4 p-4 ring-amber-300/70 sm:flex-row sm:items-center sm:justify-between dark:ring-amber-500/30">
            <div className="flex items-center gap-3">
                <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
                    <Car className="size-5" />
                </span>
                <div className="min-w-0">
                    <div className="font-semibold text-slate-900 dark:text-white">
                        {t.vehicle.brand} {t.vehicle.model} · {t.vehicle.year}
                    </div>
                    <div className="truncate font-mono text-xs tracking-wider text-slate-500 dark:text-slate-400">{t.vehicle.vin}</div>
                    {t.expires_at && <div className="mt-0.5 text-xs text-amber-700 dark:text-amber-400">Amal qiladi: {formatDate(t.expires_at)} gacha</div>}
                </div>
            </div>
            <div className="grid grid-cols-2 gap-2 sm:flex">
                <Button variant="secondary" onClick={() => act('decline')} disabled={busy !== null} icon={<X className="size-4" />}>
                    {busy === 'decline' ? 'Rad etilmoqda…' : 'Rad etish'}
                </Button>
                <Button onClick={() => act('accept')} disabled={busy !== null} icon={<Check className="size-4" />}>
                    {busy === 'accept' ? 'Qabul qilinmoqda…' : 'Qabul qilish'}
                </Button>
            </div>
        </Card>
    );
}

function RejectedClaimCard({ claim: c }: { claim: RejectedClaim }) {
    return (
        <Card className="p-4 ring-rose-300/70 dark:ring-rose-500/30" data-testid="rejected-claim">
            <div className="flex items-start gap-3">
                <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-rose-100 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300">
                    <CircleX className="size-5" />
                </span>
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-baseline justify-between gap-x-3">
                        <div className="font-semibold text-slate-900 dark:text-white">
                            {c.vehicle.brand} {c.vehicle.model} · {c.vehicle.year}
                        </div>
                        {c.rejected_at && <div className="text-xs text-slate-500 tabular-nums dark:text-slate-400">{formatDate(c.rejected_at)}</div>}
                    </div>
                    <div className="truncate font-mono text-xs tracking-wider text-slate-500 dark:text-slate-400">{c.vehicle.vin}</div>
                    <p className="mt-2 text-sm text-slate-800 dark:text-slate-200">
                        <span className="font-medium">Sabab:</span> {c.reason}
                    </p>
                    <p className="mt-2 text-xs text-slate-600 dark:text-slate-400">
                        Qayta urinish: VIN’ni qayta qo‘shing yoki qo‘llab-quvvatlashga murojaat qiling.
                    </p>
                    <div className="mt-3">
                        <LinkButton href={route('vehicles.create')} variant="secondary" size="sm" icon={<Plus className="size-4" />}>
                            VIN’ni qayta qo‘shish
                        </LinkButton>
                    </div>
                </div>
            </div>
        </Card>
    );
}

function Onboarding() {
    const steps = [
        { icon: <Car className="size-5" />, title: 'Mashinani qo‘shing', text: 'VIN kodini kiriting. Ustaxona avval qayd etgan bo‘lsa — tarixni o‘zingizga biriktirasiz.' },
        { icon: <Gauge className="size-5" />, title: 'Tarix yig‘iladi', text: 'Har tashrifni ustaxona kiritadi va tasdiqlaydi. Probeg avtomatik nazorat qilinadi.' },
        { icon: <QrCode className="size-5" />, title: 'Xaridorga ulashing', text: 'Muddatli havola yoki QR orqali ishonchli hisobot — shaxsiy ma’lumotlaringizsiz.' },
    ];

    return (
        <div className="mt-6 space-y-6">
            <EmptyState
                icon={<Car className="size-6" />}
                title="Garajingiz hozircha bo‘sh"
                description="Birinchi mashinangizni qo‘shing — uning ustaxonalarda qayd etilgan xizmat tarixi shu yerda paydo bo‘ladi."
                action={
                    <LinkButton href={route('vehicles.create')} size="lg" icon={<Plus className="size-4" />}>
                        Mashina qo‘shish
                    </LinkButton>
                }
                className="bg-white/60 dark:bg-slate-900/40"
            />
            <ol className="grid gap-3 sm:grid-cols-3">
                {steps.map((s, i) => (
                    <li key={s.title}>
                        <Card className="h-full p-4">
                            <div className="flex items-center gap-3">
                                <span className="grid size-10 place-items-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">
                                    {s.icon}
                                </span>
                                <span className="text-xs font-semibold text-slate-500 tabular-nums dark:text-slate-400">0{i + 1}</span>
                            </div>
                            <h3 className="mt-3 font-semibold text-slate-900 dark:text-white">{s.title}</h3>
                            <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">{s.text}</p>
                        </Card>
                    </li>
                ))}
            </ol>
        </div>
    );
}
