import { Deferred, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRightLeft,
    CalendarClock,
    Check,
    Copy,
    Eye,
    FileCheck2,
    FileText,
    FileUp,
    Gauge,
    History,
    KeyRound,
    Link2,
    Pencil,
    Camera,
    Images,
    ImagePlus,
    Info,
    Printer,
    Trash2,
    ShieldX,
    QrCode as QrIcon,
    RefreshCw,
    Share2,
    TriangleAlert,
    Users,
    Wrench,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState, type ChangeEvent, type FormEvent, type ReactNode } from 'react';
import { cn } from '@/Components/cn';
import { formatDate, formatKm, formatNumber } from '@/Components/format';
import { OdometerChart } from '@/Components/OdometerChart';
import { QrCode } from '@/Components/QrCode';
import { Timeline } from '@/Components/Timeline';
import { UpcomingServices, type UpcomingService } from '@/Components/UpcomingServices';
import { PhotoLightbox, VehicleThumb, vehiclePhotoAlt } from '@/Components/VehiclePhoto';
import { Button, Card, Dialog, EmptyState, Input, PhoneInput, Sheet, Skeleton, Stat } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { canWebShare, copyText, webShare } from '@/lib/clipboard';
import { formatPhone, formatPlate } from '@/lib/phone';
import { hasRoute, route } from '@/lib/route';
import { printSolo } from '@/lib/theme';
import { VehicleStatusBadge } from '@/lib/VehicleStatusBadge';
import { t, useT } from '@/lib/i18n';
import type {
    FlashGrant,
    FlashShare,
    OdometerPoint,
    OutgoingTransfer,
    ShareLinkItem,
    VehicleDetail,
    VehicleOwnership,
    VehicleStats,
    Visit,
} from '@/types';

type SheetKind = 'grant' | 'share' | 'transfer' | 'plate' | 'qr' | 'document' | 'photo' | null;

const OWNERSHIP_DOCUMENT_ROUTE = 'vehicles.ownership-document';
const PHOTO_STORE_ROUTE = 'vehicles.photo.store';
const PHOTO_DESTROY_ROUTE = 'vehicles.photo.destroy';

interface Props {
    vehicle: VehicleDetail;
    stats: VehicleStats;
    can: { manage: boolean; acknowledge: boolean };
    visits?: Visit[];
    odometer?: OdometerPoint[];
    shares: ShareLinkItem[];
    outgoingTransfer: OutgoingTransfer | null;
    upcoming?: UpcomingService[];
}

export default function VehicleShow({ vehicle, stats, can, visits, odometer, shares, outgoingTransfer, upcoming = [] }: Props) {
    const { t } = useT();
    const [sheet, setSheet] = useState<SheetKind>(null);
    // Nusxalanganini tugmaning o'zi ham ko'rsatsin (toast pastda, barmoq ostida ko'rinmasligi mumkin).
    const [vinCopied, setVinCopied] = useState(false);
    const [disputeId, setDisputeId] = useState<string | null>(null);
    const close = () => setSheet(null);

    // Backend `ownership` obyektini bermagan bo'lsa — eski `ownership_status` maydonidan tiklaymiz.
    const ownership: VehicleOwnership | null =
        vehicle.ownership ??
        (vehicle.ownership_status
            ? { status: vehicle.ownership_status, status_label: vehicle.ownership_status_label ?? '', has_document: false, rejection_reason: null }
            : null);
    const canUpload = can.manage && hasRoute(OWNERSHIP_DOCUMENT_ROUTE);
    const canPhoto = can.manage && hasRoute(PHOTO_STORE_ROUTE);

    const acknowledge = (id: string) => {
        router.post(route('visits.acknowledge', id), {}, { preserveScroll: true, preserveState: true });
    };

    return (
        <AppLayout title={`${vehicle.brand} ${vehicle.model}`}>
            <Link
                href={route('garage')}
                prefetch
                className="inline-flex min-h-11 items-center gap-2 rounded-xl text-sm font-medium text-slate-600 hover:text-slate-900 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:text-slate-400 dark:hover:text-white"
            >
                <ArrowLeft className="size-4" /> {t('Garaj')}
            </Link>

            {/* Hero */}
            <Card className="relative mt-2 overflow-hidden">
                <div
                    aria-hidden
                    className="pointer-events-none absolute -top-24 -right-24 size-72 rounded-full bg-emerald-400/20 blur-3xl dark:bg-emerald-500/10"
                />
                <div className="relative p-5 sm:p-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="flex min-w-0 items-center gap-4">
                            <HeroPhoto vehicle={vehicle} canEdit={canPhoto} onEdit={() => setSheet('photo')} />
                            <div className="min-w-0">
                                <h1
                                    className="line-clamp-2 text-2xl font-semibold tracking-tight break-words text-slate-900 sm:text-3xl dark:text-white"
                                    title={`${vehicle.brand} ${vehicle.model}`}
                                >
                                    {vehicle.brand} {vehicle.model}
                                </h1>
                                <p className="text-sm break-words text-slate-600 dark:text-slate-400">
                                    {vehicle.year} · {vehicle.color}
                                    {vehicle.engine ? ` · ${vehicle.engine}` : ''}
                                </p>
                                {canPhoto && !vehicle.photo && (
                                    <button
                                        type="button"
                                        onClick={() => setSheet('photo')}
                                        className="-ml-2 mt-0.5 inline-flex min-h-9 items-center gap-1.5 rounded-lg px-2 text-sm font-medium text-emerald-700 transition hover:bg-emerald-50 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:text-emerald-400 dark:hover:bg-emerald-500/10"
                                    >
                                        <Camera className="size-4" aria-hidden />
                                        {t('Rasm qo‘shish')}
                                    </button>
                                )}
                            </div>
                        </div>
                        <VehicleStatusBadge status={vehicle.status} label={vehicle.status_label} ownership={ownership?.status ?? null} />
                    </div>

                    <div className="mt-5 flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => {
                                copyText(vehicle.vin, t('VIN nusxalandi'));
                                setVinCopied(true);
                                window.setTimeout(() => setVinCopied(false), 1500);
                            }}
                            className="inline-flex min-h-11 max-w-full items-center gap-2 rounded-xl bg-slate-100 px-3 font-mono text-sm tracking-wider text-slate-800 transition hover:bg-slate-200 active:scale-[0.97] active:bg-slate-200 dark:active:bg-slate-700 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700"
                            aria-label={t('VIN :vin — nusxalash', { vin: vehicle.vin })}
                        >
                            <span className="min-w-0 truncate">{vehicle.vin}</span>
                            {vinCopied ? (
                                <Check className="size-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden />
                            ) : (
                                <Copy className="size-3.5 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden />
                            )}
                        </button>
                        {can.manage ? (
                            <button
                                type="button"
                                onClick={() => setSheet('plate')}
                                className="inline-flex min-h-11 items-center gap-2 rounded-xl px-3 font-mono text-sm font-semibold tracking-wider text-slate-900 ring-1 ring-slate-300 transition hover:bg-slate-50 active:scale-[0.97] active:bg-slate-100 dark:active:bg-slate-800 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:text-white dark:ring-slate-700 dark:hover:bg-slate-800"
                                aria-label={t('Davlat raqamini o‘zgartirish')}
                            >
                                {vehicle.plate ? formatPlate(vehicle.plate) : t('Raqam qo‘shish')}
                                <Pencil className="size-3.5 text-slate-500 dark:text-slate-400" />
                            </button>
                        ) : (
                            vehicle.plate && (
                                <span className="inline-flex min-h-11 items-center rounded-xl px-3 font-mono text-sm font-semibold tracking-wider ring-1 ring-slate-300 dark:ring-slate-700">
                                    {formatPlate(vehicle.plate)}
                                </span>
                            )
                        )}
                    </div>

                    {can.manage && (
                        <div className="mt-5 grid grid-cols-2 gap-2 sm:grid-cols-4">
                            <QuickAction icon={<KeyRound className="size-5" />} label={t('Ustaga ruxsat')} onClick={() => setSheet('grant')} primary />
                            <QuickAction icon={<Share2 className="size-5" />} label={t('Xaridorga ulashish')} onClick={() => setSheet('share')} />
                            <QuickAction icon={<ArrowRightLeft className="size-5" />} label={t('Egalikni topshirish')} onClick={() => setSheet('transfer')} />
                            <QuickAction icon={<QrIcon className="size-5" />} label={t('Mashina QR kodi')} onClick={() => setSheet('qr')} />
                        </div>
                    )}
                </div>
            </Card>

            {ownership && <OwnershipBanner ownership={ownership} canUpload={canUpload} onUpload={() => setSheet('document')} />}

            {/* Statistika */}
            <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <Stat label={t('Tashriflar')} value={formatNumber(stats.visits_count)} icon={<Wrench />} />
                <Stat label={t('Oxirgi probeg')} value={formatKm(stats.last_km)} icon={<Gauge />} />
                <Stat label={t('Egalar soni')} value={formatNumber(stats.owners_count)} icon={<Users />} />
                <Stat
                    label={t('Anomaliyalar')}
                    value={formatNumber(stats.anomalies)}
                    icon={<TriangleAlert />}
                    tone={stats.anomalies > 0 ? 'danger' : 'success'}
                    hint={stats.anomalies > 0 ? t('Probeg kamaygan yozuvlar') : t('Probeg izchil')}
                />
            </div>

            {outgoingTransfer && <OutgoingTransferCard transfer={outgoingTransfer} vehicle={vehicle} />}

            <div className="mt-6 grid gap-6 lg:grid-cols-[1fr_340px]">
                <div className="min-w-0 space-y-6">
                    <UpcomingServices items={upcoming} />

                    <section aria-labelledby="odo-title">
                        <SectionTitle id="odo-title" icon={<Gauge className="size-4" />}>
                            {t('Probeg grafigi')}
                        </SectionTitle>
                        <Card className="mt-3 p-3 sm:p-4">
                            <Deferred data="odometer" fallback={<Skeleton className="h-60 w-full" />}>
                                <OdometerChart points={odometer ?? []} />
                            </Deferred>
                        </Card>
                    </section>

                    <section aria-labelledby="history-title">
                        <SectionTitle id="history-title" icon={<History className="size-4" />}>
                            {t('Xizmat tarixi')}
                        </SectionTitle>
                        <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">{t('Platformada qayd etilgan tarix — to‘liq tarix kafolatlanmaydi.')}</p>
                        <div className="mt-3">
                            <Deferred data="visits" fallback={<TimelineSkeleton />}>
                                <Timeline
                                    visits={visits ?? []}
                                    variant="owner"
                                    onAcknowledge={can.acknowledge ? acknowledge : undefined}
                                    onDispute={can.acknowledge ? (id) => setDisputeId(id) : undefined}
                                    emptyTitle={t('Hali tashriflar yo‘q')}
                                    emptyDescription={t('Ustaxonaga borganingizda ustaga ruxsat kodini bering — tashrif shu yerda paydo bo‘ladi.')}
                                />
                            </Deferred>
                        </div>
                    </section>
                </div>

                <aside className="space-y-6">
                    {can.manage && <SharesPanel vehicle={vehicle} shares={shares} onCreate={() => setSheet('share')} />}
                    <PlatesPanel plates={vehicle.plates} />
                </aside>
            </div>

            {can.manage && (
                <>
                    <GrantSheet open={sheet === 'grant'} onClose={close} vehicle={vehicle} />
                    <ShareSheet open={sheet === 'share'} onClose={close} vehicle={vehicle} />
                    <TransferSheet open={sheet === 'transfer'} onClose={close} vehicle={vehicle} pending={outgoingTransfer} />
                    <PlateSheet open={sheet === 'plate'} onClose={close} vehicle={vehicle} />
                    {canUpload && <OwnershipDocumentSheet open={sheet === 'document'} onClose={close} vehicle={vehicle} />}
                    {canPhoto && <VehiclePhotoSheet open={sheet === 'photo'} onClose={close} vehicle={vehicle} />}
                </>
            )}
            <VehicleQrSheet open={sheet === 'qr'} onClose={close} vehicle={vehicle} />
            <DisputeDialog visitId={disputeId} onClose={() => setDisputeId(null)} />
        </AppLayout>
    );
}

/* ---------------------------------------------------------------- UI bo'laklari */

function SectionTitle({ id, icon, children }: { id: string; icon: ReactNode; children: ReactNode }) {
    return (
        <h2 id={id} className="flex items-center gap-2 text-base font-semibold text-slate-900 dark:text-white">
            <span className="text-emerald-600 dark:text-emerald-400">{icon}</span>
            {children}
        </h2>
    );
}

function QuickAction({ icon, label, onClick, primary = false }: { icon: ReactNode; label: string; onClick: () => void; primary?: boolean }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={cn(
                'flex min-h-20 min-w-0 flex-col items-start justify-between gap-2 rounded-2xl p-3 text-left text-sm leading-tight font-medium break-words transition focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 focus-visible:outline-none dark:focus-visible:ring-offset-slate-900',
                primary
                    ? 'bg-emerald-600 text-white shadow-sm shadow-emerald-600/30 hover:bg-emerald-700 dark:bg-emerald-500 dark:text-emerald-950 dark:hover:bg-emerald-400'
                    : 'bg-slate-50 text-slate-800 ring-1 ring-slate-200 hover:bg-slate-100 dark:bg-slate-800/60 dark:text-slate-100 dark:ring-slate-700 dark:hover:bg-slate-800',
            )}
        >
            {icon}
            <span className="max-w-full">{label}</span>
        </button>
    );
}

/* ---------------------------------------------------------------- Mashina rasmi */

function HeroPhoto({ vehicle, canEdit, onEdit }: { vehicle: VehicleDetail; canEdit: boolean; onEdit: () => void }) {
    const { t } = useT();
    const [zoom, setZoom] = useState(false);
    const alt = vehiclePhotoAlt(vehicle);

    if (!vehicle.photo) {
        return <VehicleThumb photo={null} alt={alt} className="size-14 rounded-2xl" />;
    }

    return (
        <div className="relative shrink-0">
            <button
                type="button"
                onClick={() => setZoom(true)}
                aria-label={t(':alt — kattalashtirish', { alt })}
                className="block rounded-2xl focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 focus-visible:outline-none dark:focus-visible:ring-offset-slate-900"
            >
                <VehicleThumb photo={vehicle.photo} alt={alt} className="size-24 rounded-2xl shadow-sm sm:size-28" />
            </button>
            {canEdit && (
                <button
                    type="button"
                    onClick={onEdit}
                    aria-label={t('Rasmni almashtirish yoki o‘chirish')}
                    title={t('Rasmni almashtirish')}
                    className="absolute -right-2 -bottom-2 grid size-9 place-items-center rounded-full bg-white text-slate-700 shadow-md ring-1 ring-slate-200 transition hover:bg-slate-50 hover:text-emerald-700 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:bg-slate-800 dark:text-slate-200 dark:ring-slate-700 dark:hover:bg-slate-700 dark:hover:text-emerald-300"
                >
                    <Camera className="size-4" aria-hidden />
                </button>
            )}
            <PhotoLightbox src={vehicle.photo.full} alt={alt} open={zoom} onClose={() => setZoom(false)} />
        </div>
    );
}

const PHOTO_MAX_BYTES = 10 * 1024 * 1024;
// Backend (SafeUpload::webp) bilan bir xil. HEIC yo'q: aniq `accept` berilganda iOS suratni o'zi JPEG'ga aylantiradi.
const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const PHOTO_ACCEPT = PHOTO_TYPES.join(',');

function VehiclePhotoSheet({ open, onClose, vehicle }: { open: boolean; onClose: () => void; vehicle: VehicleDetail }) {
    const { t } = useT();
    const [file, setFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const [progress, setProgress] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [confirmRemove, setConfirmRemove] = useState(false);
    const [removing, setRemoving] = useState(false);
    const cameraRef = useRef<HTMLInputElement>(null);
    const galleryRef = useRef<HTMLInputElement>(null);
    const busy = progress !== null || removing;
    const current = vehicle.photo ?? null;
    const alt = vehiclePhotoAlt(vehicle);

    useEffect(() => {
        if (!file) {
            setPreview(null);
            return;
        }
        const url = URL.createObjectURL(file);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [file]);

    const reset = () => {
        setFile(null);
        setError(null);
        setProgress(null);
        setConfirmRemove(false);
    };

    const pick = (e: ChangeEvent<HTMLInputElement>) => {
        const chosen = e.target.files?.[0] ?? null;
        e.target.value = '';
        if (!chosen) return;
        if (chosen.type && !PHOTO_TYPES.includes(chosen.type)) {
            setError(t('Faqat rasm yuklash mumkin: JPG, PNG yoki WEBP.'));
            return;
        }
        if (chosen.size > PHOTO_MAX_BYTES) {
            setError(t('Fayl juda katta (:size). Eng ko‘pi 10 MB.', { size: formatFileSize(chosen.size) }));
            return;
        }
        setError(null);
        setConfirmRemove(false);
        setFile(chosen);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (!file || busy) return;
        router.post(
            route(PHOTO_STORE_ROUTE, vehicle.public_id),
            { photo: file },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setError(null);
                    setProgress(0);
                },
                onProgress: (p) => setProgress(Math.round(p?.percentage ?? 0)),
                onError: (errors) => setError(errors.photo ?? Object.values(errors)[0] ?? t('Rasmni yuklab bo‘lmadi. Qayta urinib ko‘ring.')),
                onSuccess: () => {
                    reset();
                    onClose();
                },
                onFinish: () => setProgress(null),
            },
        );
    };

    const remove = () => {
        if (busy) return;
        router.delete(route(PHOTO_DESTROY_ROUTE, vehicle.public_id), {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setRemoving(true),
            onError: (errors) => setError(errors.photo ?? t('Rasmni o‘chirib bo‘lmadi.')),
            onSuccess: () => {
                reset();
                onClose();
            },
            onFinish: () => setRemoving(false),
        });
    };

    const handleClose = () => {
        if (busy) return;
        reset();
        onClose();
    };

    return (
        <Sheet
            open={open}
            onClose={handleClose}
            title={current ? t('Mashina rasmi') : t('Rasm qo‘shish')}
            description={t('Mashinangizni yon yoki old-yon tomondan suratga oling — garaj va hisobotda shu rasm ko‘rinadi.')}
        >
            <form onSubmit={submit} className="space-y-4" noValidate>
                <input ref={cameraRef} type="file" accept={PHOTO_ACCEPT} capture="environment" onChange={pick} className="sr-only" tabIndex={-1} aria-hidden />
                <input ref={galleryRef} type="file" accept={PHOTO_ACCEPT} onChange={pick} className="sr-only" tabIndex={-1} aria-hidden />

                {file && preview ? (
                    <div className="overflow-hidden rounded-2xl ring-1 ring-slate-200 dark:ring-slate-700">
                        <img src={preview} alt={t('Tanlangan rasm')} className="aspect-[4/3] w-full bg-slate-100 object-cover dark:bg-slate-800" />
                        <div className="flex items-center gap-3 px-3 py-2.5 text-sm">
                            <div className="min-w-0 flex-1">
                                <div className="truncate font-medium text-slate-900 dark:text-slate-100">{file.name}</div>
                                <div className="text-xs text-slate-500 tabular-nums dark:text-slate-400">{formatFileSize(file.size)}</div>
                            </div>
                            <Button variant="ghost" size="sm" onClick={() => setFile(null)} disabled={busy} className="min-h-11" icon={<X className="size-4" />}>
                                {t('Olib tashlash')}
                            </Button>
                        </div>
                    </div>
                ) : (
                    <>
                        {current && (
                            <img
                                src={current.thumb}
                                alt={alt}
                                className="aspect-[4/3] w-full rounded-2xl bg-slate-100 object-cover ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700"
                            />
                        )}
                        <div className="grid grid-cols-2 gap-2">
                            <button type="button" onClick={() => cameraRef.current?.click()} className={pickTileClass} disabled={busy}>
                                <Camera className="size-6 text-emerald-600 dark:text-emerald-400" aria-hidden />
                                {t('Suratga olish')}
                            </button>
                            <button type="button" onClick={() => galleryRef.current?.click()} className={pickTileClass} disabled={busy}>
                                {current ? (
                                    <ImagePlus className="size-6 text-emerald-600 dark:text-emerald-400" aria-hidden />
                                ) : (
                                    <Images className="size-6 text-emerald-600 dark:text-emerald-400" aria-hidden />
                                )}
                                {current ? t('Rasmni almashtirish') : t('Galereyadan tanlash')}
                            </button>
                        </div>
                    </>
                )}

                <p className="flex items-start gap-2 rounded-xl bg-amber-50 px-3 py-2.5 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
                    <Info className="mt-0.5 size-4 shrink-0" aria-hidden />
                    {t('Davlat raqami ko‘rinmasin — rasm xaridor havolasida ham ko‘rinadi.')}
                </p>

                {progress !== null && (
                    <div aria-live="polite">
                        <div
                            role="progressbar"
                            aria-label={t('Yuklanish')}
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-valuenow={progress}
                            className="h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"
                        >
                            <div className="h-full rounded-full bg-emerald-500 transition-[width] duration-200" style={{ width: `${progress}%` }} />
                        </div>
                        <p className="mt-1.5 text-xs text-slate-500 tabular-nums dark:text-slate-400">{t('Yuklanmoqda…')} {progress}%</p>
                    </div>
                )}

                {error && (
                    <p role="alert" className="flex items-start gap-2 rounded-xl bg-rose-50 px-3 py-2.5 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-300">
                        <TriangleAlert className="mt-0.5 size-4 shrink-0" aria-hidden />
                        {error}
                    </p>
                )}

                <p className="text-xs text-slate-500 dark:text-slate-400">{t('JPG, PNG yoki WEBP · 10 MB gacha. Joylashuv (GPS) va boshqa metama’lumotlar o‘chiriladi.')}</p>

                {file && (
                    <Button type="submit" size="lg" className="w-full" disabled={busy} icon={<ImagePlus className="size-4" />}>
                        {progress !== null ? t('Saqlanmoqda…') : t('Rasmni saqlash')}
                    </Button>
                )}

                {current && !file && hasRoute(PHOTO_DESTROY_ROUTE) && (
                    confirmRemove ? (
                        <div role="group" aria-label={t('O‘chirishni tasdiqlash')} className="space-y-2 rounded-xl bg-rose-50 p-3 dark:bg-rose-500/10">
                            <p className="text-sm text-rose-800 dark:text-rose-200">{t('Rasm o‘chirilsinmi? U garaj va xaridor havolasidan ham olib tashlanadi.')}</p>
                            <div className="grid grid-cols-2 gap-2">
                                <Button variant="secondary" onClick={() => setConfirmRemove(false)} disabled={busy}>
                                    {t('Yo‘q')}
                                </Button>
                                <Button variant="danger" onClick={remove} disabled={busy} icon={<Trash2 className="size-4" />}>
                                    {removing ? t('O‘chirilmoqda…') : t('Ha, o‘chirish')}
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <Button variant="ghost" className="w-full text-rose-700 dark:text-rose-300" onClick={() => setConfirmRemove(true)} disabled={busy} icon={<Trash2 className="size-4" />}>
                            {t('Rasmni o‘chirish')}
                        </Button>
                    )
                )}
            </form>
        </Sheet>
    );
}

/* ---------------------------------------------------------------- Egalik hujjati */

function OwnershipBanner({ ownership, canUpload, onUpload }: { ownership: VehicleOwnership; canUpload: boolean; onUpload: () => void }) {
    const { t } = useT();
    if (ownership.status === 'rejected') {
        return (
            <Card role="status" className="mt-4 flex flex-col gap-3 p-4 ring-rose-300 sm:flex-row sm:items-center sm:justify-between dark:ring-rose-500/40">
                <div className="flex min-w-0 items-start gap-3">
                    <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-rose-100 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300">
                        <ShieldX className="size-5" aria-hidden />
                    </span>
                    <div className="min-w-0 text-sm">
                        <div className="font-semibold text-slate-900 dark:text-white">{t('Egalik tasdiqlanmadi')}</div>
                        <p className="mt-0.5 break-words text-slate-600 dark:text-slate-400">
                            {ownership.rejection_reason ? (
                                <>
                                    <span className="font-medium text-slate-800 dark:text-slate-200">{t('Sabab:')} </span>
                                    {ownership.rejection_reason}
                                </>
                            ) : (
                                t('Moderator yuborilgan hujjatni qabul qilmadi.')
                            )}
                        </p>
                    </div>
                </div>
                {canUpload && (
                    <Button onClick={onUpload} icon={<FileUp className="size-4" />} className="shrink-0">
                        {t('Hujjatni qayta yuklash')}
                    </Button>
                )}
            </Card>
        );
    }

    if (ownership.status !== 'pending_verification') return null;

    if (ownership.has_document) {
        return (
            <Card role="status" className="mt-4 flex items-start gap-3 p-4 ring-sky-300/70 dark:ring-sky-500/30">
                <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300">
                    <FileCheck2 className="size-5" aria-hidden />
                </span>
                <div className="min-w-0 text-sm">
                    <div className="font-semibold text-slate-900 dark:text-white">{t('Hujjat yuborilgan, moderator tekshirmoqda')}</div>
                    <p className="mt-0.5 text-slate-600 dark:text-slate-400">
                        {t('Tasdiqlangach mashina “Tasdiqlangan” belgisini oladi. Tarix va barcha amallar hozirdan ishlaydi.')}
                    </p>
                    {canUpload && (
                        <button
                            type="button"
                            onClick={onUpload}
                            className="mt-1.5 inline-flex items-center gap-1.5 rounded font-medium text-sky-700 underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-500 dark:text-sky-300"
                        >
                            <FileUp className="size-4" aria-hidden />
                            {t('Boshqa surat yuklash')}
                        </button>
                    )}
                </div>
            </Card>
        );
    }

    return (
        <Card role="status" className="mt-4 flex flex-col gap-3 p-4 ring-amber-300/80 sm:flex-row sm:items-center sm:justify-between dark:ring-amber-500/30">
            <div className="flex min-w-0 items-start gap-3">
                <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
                    <FileUp className="size-5" aria-hidden />
                </span>
                <div className="min-w-0 text-sm">
                    <div className="font-semibold text-slate-900 dark:text-white">{t('Egalik tasdiqlanmagan — texpasport suratini yuklang')}</div>
                    <p className="mt-0.5 text-slate-600 dark:text-slate-400">
                        {canUpload
                            ? t('Moderator hujjatni tekshirgach, mashina “Tasdiqlangan” belgisini oladi. Tarix va barcha amallar hozirdan ishlaydi.')
                            : t('Egalik moderator tomonidan tekshirilmoqda. Tarix va barcha amallar hozirdan ishlaydi.')}
                    </p>
                </div>
            </div>
            {canUpload && (
                <Button onClick={onUpload} icon={<FileUp className="size-4" />} className="shrink-0">
                    {t('Texpasportni yuklash')}
                </Button>
            )}
        </Card>
    );
}

const DOCUMENT_MAX_BYTES = 10 * 1024 * 1024;
// Backend (SafeUpload) bilan bir xil ro'yxat. HEIC yo'q: `accept` aniq turlar bilan berilganda iOS suratni o'zi JPEG'ga aylantiradi.
const DOCUMENT_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
const DOCUMENT_IMAGE_ACCEPT = 'image/jpeg,image/png,image/webp';
const DOCUMENT_ACCEPT = `${DOCUMENT_IMAGE_ACCEPT},application/pdf`;

function formatFileSize(bytes: number): string {
    return bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} ${t('MB')}` : `${Math.max(1, Math.round(bytes / 1024))} ${t('KB')}`;
}

function OwnershipDocumentSheet({ open, onClose, vehicle }: { open: boolean; onClose: () => void; vehicle: VehicleDetail }) {
    const [file, setFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const [progress, setProgress] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);
    const cameraRef = useRef<HTMLInputElement>(null);
    const galleryRef = useRef<HTMLInputElement>(null);
    const busy = progress !== null;
    const { t } = useT();

    // Surat uchun preview (object URL) — fayl almashganda/yopilganda bo'shatiladi.
    useEffect(() => {
        if (!file || !file.type.startsWith('image/')) {
            setPreview(null);
            return;
        }
        const url = URL.createObjectURL(file);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [file]);

    const reset = () => {
        setFile(null);
        setError(null);
        setProgress(null);
    };

    const pick = (e: ChangeEvent<HTMLInputElement>) => {
        const chosen = e.target.files?.[0] ?? null;
        e.target.value = ''; // o'sha faylni qayta tanlash mumkin bo'lsin
        if (!chosen) return;
        if (chosen.type && !DOCUMENT_TYPES.includes(chosen.type)) {
            setError(t('Faqat surat (JPG, PNG, WEBP) yoki PDF yuklash mumkin.'));
            return;
        }
        if (chosen.size > DOCUMENT_MAX_BYTES) {
            setError(t('Fayl juda katta (:size). Eng ko‘pi 10 MB.', { size: formatFileSize(chosen.size) }));
            return;
        }
        setError(null);
        setFile(chosen);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (!file || busy) return;
        router.post(
            route(OWNERSHIP_DOCUMENT_ROUTE, vehicle.public_id),
            { document: file },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setError(null);
                    setProgress(0);
                },
                onProgress: (p) => setProgress(Math.round(p?.percentage ?? 0)),
                onError: (errors) => setError(errors.document ?? Object.values(errors)[0] ?? t('Hujjatni yuklab bo‘lmadi. Qayta urinib ko‘ring.')),
                onSuccess: () => {
                    reset();
                    onClose();
                },
                onFinish: () => setProgress(null),
            },
        );
    };

    const handleClose = () => {
        if (busy) return;
        reset();
        onClose();
    };

    return (
        <Sheet
            open={open}
            onClose={handleClose}
            title={t('Texpasportni yuklash')}
            description={t('Texnik pasportning old tomoni: VIN va egasining ismi aniq o‘qilsin. Hujjatni faqat moderator ko‘radi — ustaxona va xaridorga ko‘rinmaydi.')}
        >
            <form onSubmit={submit} className="space-y-4" noValidate>
                <input ref={cameraRef} type="file" accept={DOCUMENT_IMAGE_ACCEPT} capture="environment" onChange={pick} className="sr-only" tabIndex={-1} aria-hidden />
                <input ref={galleryRef} type="file" accept={DOCUMENT_ACCEPT} onChange={pick} className="sr-only" tabIndex={-1} aria-hidden />

                {file ? (
                    <div className="overflow-hidden rounded-2xl ring-1 ring-slate-200 dark:ring-slate-700">
                        {preview ? (
                            <img src={preview} alt={t('Tanlangan hujjat')} className="max-h-72 w-full bg-slate-100 object-contain dark:bg-slate-800" />
                        ) : (
                            <div className="grid h-32 place-items-center bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                <FileText className="size-10" aria-hidden />
                            </div>
                        )}
                        <div className="flex items-center gap-3 px-3 py-2.5 text-sm">
                            <div className="min-w-0 flex-1">
                                <div className="truncate font-medium text-slate-900 dark:text-slate-100">{file.name}</div>
                                <div className="text-xs text-slate-500 tabular-nums dark:text-slate-400">{formatFileSize(file.size)}</div>
                            </div>
                            <Button variant="ghost" size="sm" onClick={reset} disabled={busy} className="min-h-11" icon={<X className="size-4" />}>
                                {t('Olib tashlash')}
                            </Button>
                        </div>
                    </div>
                ) : (
                    <div className="grid grid-cols-2 gap-2">
                        <button type="button" onClick={() => cameraRef.current?.click()} className={pickTileClass}>
                            <Camera className="size-6 text-emerald-600 dark:text-emerald-400" aria-hidden />
                            {t('Suratga olish')}
                        </button>
                        <button type="button" onClick={() => galleryRef.current?.click()} className={pickTileClass}>
                            <Images className="size-6 text-emerald-600 dark:text-emerald-400" aria-hidden />
                            {t('Fayl tanlash')}
                        </button>
                    </div>
                )}

                {busy && (
                    <div aria-live="polite">
                        <div
                            role="progressbar"
                            aria-label={t('Yuklanish')}
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-valuenow={progress ?? 0}
                            className="h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"
                        >
                            <div className="h-full rounded-full bg-emerald-500 transition-[width] duration-200" style={{ width: `${progress ?? 0}%` }} />
                        </div>
                        <p className="mt-1.5 text-xs text-slate-500 tabular-nums dark:text-slate-400">{t('Yuklanmoqda…')} {progress ?? 0}%</p>
                    </div>
                )}

                {error && (
                    <p role="alert" className="flex items-start gap-2 rounded-xl bg-rose-50 px-3 py-2.5 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-300">
                        <TriangleAlert className="mt-0.5 size-4 shrink-0" aria-hidden />
                        {error}
                    </p>
                )}

                <p className="text-xs text-slate-500 dark:text-slate-400">{t('JPG, PNG, WEBP yoki PDF · 10 MB gacha.')}</p>

                <Button type="submit" size="lg" className="w-full" disabled={!file || busy} icon={<FileUp className="size-4" />}>
                    {busy ? t('Yuborilmoqda…') : t('Moderatorga yuborish')}
                </Button>
            </form>
        </Sheet>
    );
}

const pickTileClass =
    'flex min-h-28 flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-slate-300 px-3 text-center text-sm font-medium text-slate-800 transition hover:border-emerald-400 hover:bg-emerald-50/50 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:border-slate-700 dark:text-slate-100 dark:hover:border-emerald-500/60 dark:hover:bg-emerald-500/5';

function TimelineSkeleton() {
    const { t } = useT();
    return (
        <div className="space-y-3" aria-busy="true" aria-label={t('Tarix yuklanmoqda')}>
            {[0, 1, 2].map((i) => (
                <Card key={i} className="p-4">
                    <div className="flex items-center gap-3">
                        <Skeleton className="size-10 rounded-full" />
                        <div className="flex-1 space-y-2">
                            <Skeleton className="h-4 w-1/2" />
                            <Skeleton className="h-3 w-1/3" />
                        </div>
                        <Skeleton className="h-8 w-16" />
                    </div>
                </Card>
            ))}
        </div>
    );
}

function OutgoingTransferCard({ transfer, vehicle }: { transfer: OutgoingTransfer; vehicle: VehicleDetail }) {
    const { t } = useT();
    const [busy, setBusy] = useState<'cancel' | 'refresh' | null>(null);

    // Qabul qiluvchi taklifga bog'lanmagan: u ro'yxatdan o'tgach egasi shu telefon bilan taklifni yangilaydi.
    const unlinked = !transfer.recipient_linked;
    const ready = unlinked && transfer.recipient_registered;

    const refresh = () =>
        router.post(
            route('transfers.store', vehicle.public_id),
            { phone: transfer.to_phone },
            { preserveScroll: true, onStart: () => setBusy('refresh'), onFinish: () => setBusy(null) },
        );

    const cancel = () =>
        router.post(
            route('transfers.cancel', transfer.public_id),
            {},
            { preserveScroll: true, preserveState: true, onStart: () => setBusy('cancel'), onFinish: () => setBusy(null) },
        );

    return (
        <Card
            role="status"
            className={cn(
                'mt-4 flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between',
                ready ? 'bg-amber-50 ring-2 ring-amber-400 dark:bg-amber-500/10 dark:ring-amber-500/60' : 'ring-amber-300/70 dark:ring-amber-500/30',
            )}
        >
            <div className="flex min-w-0 items-start gap-3">
                <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
                    <ArrowRightLeft className="size-5" aria-hidden />
                </span>
                <div className="min-w-0 text-sm">
                    <div className="font-semibold text-slate-900 dark:text-white">{t('Topshirish taklifi kutilmoqda')}</div>
                    <div className="text-slate-600 dark:text-slate-400">
                        <span className="font-mono tabular-nums">{formatPhone(transfer.to_phone)}</span>
                        {transfer.expires_at && <> · {t(':date gacha', { date: formatDate(transfer.expires_at) })}</>}
                    </div>
                    {ready && (
                        <p className="mt-1 font-medium text-amber-800 dark:text-amber-200">{t('Qabul qiluvchi ro‘yxatdan o‘tdi — taklifni yangilang')}</p>
                    )}
                    {unlinked && !ready && (
                        <p className="mt-1 text-slate-500 dark:text-slate-400">
                            {t('Bu raqam hali ro‘yxatdan o‘tmagan. U ro‘yxatdan o‘tgach, taklifni yangilang.')}
                        </p>
                    )}
                </div>
            </div>
            <div className="flex shrink-0 flex-wrap gap-2">
                {unlinked && (
                    <Button
                        variant={ready ? 'primary' : 'secondary'}
                        disabled={busy !== null}
                        icon={<RefreshCw className={cn('size-4', busy === 'refresh' && 'animate-spin')} />}
                        onClick={refresh}
                    >
                        {busy === 'refresh' ? t('Yangilanmoqda…') : t('Taklifni yangilash')}
                    </Button>
                )}
                <Button variant="secondary" disabled={busy !== null} icon={<X className="size-4" />} onClick={cancel}>
                    {busy === 'cancel' ? t('Bekor qilinmoqda…') : t('Bekor qilish')}
                </Button>
            </div>
        </Card>
    );
}

function SharesPanel({ vehicle, shares, onCreate }: { vehicle: VehicleDetail; shares: ShareLinkItem[]; onCreate: () => void }) {
    const { t, tChoice } = useT();
    const [revoking, setRevoking] = useState<ShareLinkItem | null>(null);
    const [busy, setBusy] = useState(false);

    const revoke = () => {
        if (!revoking) return;
        router.delete(route('shares.destroy', revoking.public_id), {
            preserveScroll: true, preserveState: true,
            onStart: () => setBusy(true),
            onFinish: () => {
                setBusy(false);
                setRevoking(null);
            },
        });
    };

    return (
        <section aria-labelledby="shares-title">
            <div className="flex items-center justify-between">
                <SectionTitle id="shares-title" icon={<Link2 className="size-4" />}>
                    {t('Xaridor havolalari')}
                </SectionTitle>
                {shares.length > 0 && (
                    <Button size="sm" variant="ghost" onClick={onCreate} icon={<Share2 className="size-4" />}>
                        {t('Yangi')}
                    </Button>
                )}
            </div>
            <div className="mt-3">
                {shares.length === 0 ? (
                    <EmptyState
                        icon={<Share2 className="size-5" />}
                        title={t('Aktiv havola yo‘q')}
                        description={t(':vehicle — sotmoqchimisiz? Xaridorga muddatli, faqat o‘qiladigan hisobot ulashing.', { vehicle: `${vehicle.brand} ${vehicle.model}` })}
                        action={
                            <Button onClick={onCreate} icon={<Share2 className="size-4" />}>
                                {t('Havola yaratish')}
                            </Button>
                        }
                    />
                ) : (
                    <ul className="space-y-2">
                        {shares.map((s) => (
                            <li key={s.public_id}>
                                <Card className="flex items-center gap-3 p-3">
                                    <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">
                                        <Link2 className="size-4" />
                                    </span>
                                    <div className="min-w-0 flex-1 text-sm">
                                        <div className="truncate font-medium text-slate-900 dark:text-white">{s.label || t('Yorliqsiz havola')}</div>
                                        <div className="flex flex-wrap items-center gap-x-3 text-xs text-slate-500 dark:text-slate-400">
                                            <span className="inline-flex items-center gap-1 tabular-nums">
                                                <Eye className="size-3" /> {tChoice(':count ko‘rish', s.view_count)}
                                            </span>
                                            <span>{t(':date gacha', { date: formatDate(s.expires_at) })}</span>
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => setRevoking(s)}
                                        className="grid size-11 place-items-center rounded-xl text-slate-500 dark:text-slate-400 hover:bg-rose-50 hover:text-rose-700 focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:outline-none dark:hover:bg-rose-500/10 dark:hover:text-rose-300"
                                        aria-label={t('“:label” havolasini bekor qilish', { label: s.label || t('Yorliqsiz havola') })}
                                    >
                                        <X className="size-4" />
                                    </button>
                                </Card>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            <Dialog
                open={revoking !== null}
                onClose={() => setRevoking(null)}
                title={t('Havolani bekor qilasizmi?')}
                description={t('Bekor qilingach, bu havola orqali tarixni ko‘rib bo‘lmaydi. Buni qaytarib bo‘lmaydi.')}
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setRevoking(null)}>
                            {t('Yo‘q')}
                        </Button>
                        <Button variant="danger" onClick={revoke} disabled={busy}>
                            {busy ? t('Bekor qilinmoqda…') : t('Ha, bekor qilish')}
                        </Button>
                    </>
                }
            />
        </section>
    );
}

function PlatesPanel({ plates }: { plates: VehicleDetail['plates'] }) {
    const { t } = useT();
    if (plates.length === 0) return null;

    return (
        <section aria-labelledby="plates-title">
            <SectionTitle id="plates-title" icon={<History className="size-4" />}>
                {t('Davlat raqamlari tarixi')}
            </SectionTitle>
            <Card className="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                {plates.map((p, i) => (
                    <div key={`${p.plate}-${i}`} className="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                        <span className={cn('font-mono font-semibold tracking-wider', p.valid_to && 'text-slate-500 dark:text-slate-400 line-through decoration-slate-300 dark:decoration-slate-600')}>
                            {formatPlate(p.plate)}
                        </span>
                        <span className="text-xs text-slate-500 tabular-nums dark:text-slate-400">
                            {formatDate(p.valid_from)} — {p.valid_to ? formatDate(p.valid_to) : t('hozir')}
                        </span>
                    </div>
                ))}
            </Card>
        </section>
    );
}

/* ---------------------------------------------------------------- Sheet'lar */

function GrantSheet({ open, onClose, vehicle }: { open: boolean; onClose: () => void; vehicle: VehicleDetail }) {
    const { flash } = usePage().props;
    const { t } = useT();
    const [grant, setGrant] = useState<FlashGrant | null>(null);
    const [busy, setBusy] = useState(false);
    const remaining = useCountdown(grant?.expires_at ?? null);

    useEffect(() => {
        if (flash.grant && flash.grant.vehicle === vehicle.public_id) setGrant(flash.grant);
    }, [flash.grant, vehicle.public_id]);

    const issue = () => {
        router.post(route('grants.store', vehicle.public_id), {}, { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    };

    const active = grant !== null && remaining > 0;
    const total = grant?.ttl_seconds ?? 600;
    const radius = 46;
    const circumference = 2 * Math.PI * radius;
    const progress = active ? remaining / total : 0;

    return (
        <Sheet
            open={open}
            onClose={onClose}
            title={t('Ustaga ruxsat berish')}
            description={t('Kodni ustaga ayting. Usta uni ustaxona panelida kiritadi va 24 soat davomida tarixni ko‘radi hamda yangi yozuv qo‘sha oladi.')}
        >
            {active && grant ? (
                <div className="flex flex-col items-center gap-5 py-2">
                    <div className="flex gap-1.5 sm:gap-2" aria-label={t('Ruxsat kodi: :code', { code: grant.code.split('').join(' ') })}>
                        {grant.code.split('').map((d, i) => (
                            <span
                                key={i}
                                className="grid h-14 w-11 place-items-center rounded-xl bg-slate-100 font-mono text-3xl font-semibold text-slate-900 tabular-nums ring-1 ring-slate-200 sm:h-16 sm:w-12 dark:bg-slate-800 dark:text-white dark:ring-slate-700"
                            >
                                {d}
                            </span>
                        ))}
                    </div>
                    <div className="relative grid size-28 place-items-center">
                        <svg viewBox="0 0 100 100" className="absolute inset-0 -rotate-90" aria-hidden>
                            <circle cx="50" cy="50" r={radius} className="fill-none stroke-slate-200 dark:stroke-slate-800" strokeWidth="6" />
                            <circle
                                cx="50"
                                cy="50"
                                r={radius}
                                className={cn('fill-none transition-[stroke-dashoffset] duration-1000 ease-linear', remaining < 60 ? 'stroke-amber-500' : 'stroke-emerald-500')}
                                strokeWidth="6"
                                strokeLinecap="round"
                                strokeDasharray={circumference}
                                strokeDashoffset={circumference * (1 - progress)}
                            />
                        </svg>
                        <div className="text-center">
                            <div className="font-mono text-xl font-semibold text-slate-900 tabular-nums dark:text-white" aria-live="off">
                                {Math.floor(remaining / 60)}:{String(remaining % 60).padStart(2, '0')}
                            </div>
                            <div className="text-[11px] text-slate-500 dark:text-slate-400">{t('qoldi')}</div>
                        </div>
                    </div>
                    <div className="grid w-full grid-cols-2 gap-2">
                        <Button variant="secondary" onClick={() => copyText(grant.code, t('Kod nusxalandi'))} icon={<Copy className="size-4" />}>
                            {t('Nusxalash')}
                        </Button>
                        <Button variant="secondary" onClick={issue} disabled={busy} icon={<RefreshCw className={cn('size-4', busy && 'animate-spin')} />}>
                            {t('Yangi kod')}
                        </Button>
                    </div>
                    <p className="text-center text-xs text-slate-500 dark:text-slate-400">{t('Yangi kod olsangiz, eskisi bekor bo‘ladi.')}</p>
                </div>
            ) : (
                <div className="space-y-4">
                    {grant && remaining <= 0 && (
                        <p className="rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
                            {t('Oldingi kodning muddati tugadi. Yangisini oling.')}
                        </p>
                    )}
                    <ul className="space-y-2 text-sm text-slate-600 dark:text-slate-400">
                        <li className="flex gap-2">
                            <KeyRound className="mt-0.5 size-4 shrink-0 text-emerald-600" /> {t('6 xonali kod 10 daqiqa amal qiladi.')}
                        </li>
                        <li className="flex gap-2">
                            <CalendarClock className="mt-0.5 size-4 shrink-0 text-emerald-600" /> {t('Kiritilgach ustaxona 24 soat ruxsatga ega bo‘ladi.')}
                        </li>
                        <li className="flex gap-2">
                            <Users className="mt-0.5 size-4 shrink-0 text-emerald-600" /> {t('Ismingiz va telefoningiz ustaxonaga ko‘rinmaydi.')}
                        </li>
                    </ul>
                    <Button size="lg" className="w-full" onClick={issue} disabled={busy} icon={<KeyRound className="size-4" />}>
                        {busy ? t('Kod yaratilmoqda…') : t('Kod olish')}
                    </Button>
                </div>
            )}
        </Sheet>
    );
}

function useCountdown(expiresAt: string | null): number {
    const compute = () => (expiresAt ? Math.max(0, Math.round((new Date(expiresAt).getTime() - Date.now()) / 1000)) : 0);
    const [left, setLeft] = useState(compute);

    useEffect(() => {
        setLeft(compute());
        if (!expiresAt) return;
        const timer = window.setInterval(() => setLeft(compute()), 1000);
        return () => window.clearInterval(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [expiresAt]);

    return left;
}

const SHARE_DAYS = [1, 3, 7, 30].map((days) => ({ days }));

function ShareSheet({ open, onClose, vehicle }: { open: boolean; onClose: () => void; vehicle: VehicleDetail }) {
    const { flash } = usePage().props;
    const { t, tChoice } = useT();
    const [created, setCreated] = useState<FlashShare | null>(null);
    const form = useForm({ days: 7, label: '' });

    useEffect(() => {
        if (flash.share && flash.share.vehicle === vehicle.public_id) setCreated(flash.share);
    }, [flash.share, vehicle.public_id]);

    const handleClose = () => {
        onClose();
        window.setTimeout(() => setCreated(null), 250);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('shares.store', vehicle.public_id), { preserveScroll: true, preserveState: true, onSuccess: () => form.reset() });
    };

    return (
        <Sheet
            open={open}
            onClose={handleClose}
            title={created ? t('Havola tayyor') : t('Xaridorga ulashish')}
            description={
                created
                    ? t('Havolani hozir nusxalab oling yoki QR’ni ko‘rsating — xavfsizlik uchun u qayta ko‘rsatilmaydi.')
                    : t('Xaridor faqat o‘qiy oladi. Ismingiz, telefoningiz va narxlar ko‘rinmaydi, davlat raqami maskalanadi.')
            }
        >
            {created ? (
                <div className="flex flex-col items-center gap-4">
                    <QrCode value={created.url} size={184} title={t('Xaridor havolasi QR kodi')} />
                    <div className="w-full rounded-xl bg-slate-100 px-3 py-2.5 font-mono text-xs break-all text-slate-700 select-all dark:bg-slate-800 dark:text-slate-200">
                        {created.url}
                    </div>
                    <div className={cn('grid w-full gap-2', canWebShare() ? 'grid-cols-2' : 'grid-cols-1')}>
                        <Button onClick={() => copyText(created.url, t('Havola nusxalandi'))} icon={<Copy className="size-4" />}>
                            {t('Nusxalash')}
                        </Button>
                        {canWebShare() && (
                            <Button
                                variant="secondary"
                                onClick={() =>
                                    webShare({ title: `${vehicle.brand} ${vehicle.model} — AvtoTarix`, text: t('Mashinaning xizmat tarixi'), url: created.url })
                                }
                                icon={<Share2 className="size-4" />}
                            >
                                {t('Ulashish')}
                            </Button>
                        )}
                    </div>
                    <p className="text-xs text-slate-500 dark:text-slate-400">
                        {created.label ? `“${created.label}” · ` : ''}
                        {t(':date gacha amal qiladi', { date: formatDate(created.expires_at) })}
                    </p>
                </div>
            ) : (
                <form onSubmit={submit} className="space-y-5" noValidate>
                    <fieldset>
                        <legend className="text-sm font-medium text-slate-700 dark:text-slate-300">{t('Muddat')}</legend>
                        <div className="mt-2 grid grid-cols-4 gap-2">
                            {SHARE_DAYS.map((o) => (
                                <label
                                    key={o.days}
                                    className={cn(
                                        'grid min-h-11 cursor-pointer place-items-center rounded-xl text-sm font-medium ring-1 transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-emerald-500',
                                        form.data.days === o.days
                                            ? 'bg-emerald-600 text-white ring-emerald-600 dark:bg-emerald-500 dark:text-emerald-950'
                                            : 'text-slate-700 ring-slate-300 hover:bg-slate-50 dark:text-slate-200 dark:ring-slate-700 dark:hover:bg-slate-800',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="days"
                                        value={o.days}
                                        checked={form.data.days === o.days}
                                        onChange={() => form.setData('days', o.days)}
                                        className="sr-only"
                                    />
                                    {tChoice(':count kun', o.days)}
                                </label>
                            ))}
                        </div>
                        {form.errors.days && <p className="mt-1.5 text-sm text-rose-600">{form.errors.days}</p>}
                    </fieldset>
                    <Input
                        label={t('Yorliq (ixtiyoriy)')}
                        value={form.data.label}
                        onChange={(e) => form.setData('label', e.target.value)}
                        error={form.errors.label}
                        placeholder={t('Masalan: OLX xaridori')}
                        maxLength={100}
                        hint={t('Kimga berganingizni eslab qolish uchun — xaridorga ko‘rinmaydi.')}
                    />
                    <Button type="submit" size="lg" className="w-full" disabled={form.processing} icon={<Link2 className="size-4" />}>
                        {form.processing ? t('Yaratilmoqda…') : t('Havola yaratish')}
                    </Button>
                </form>
            )}
        </Sheet>
    );
}

function TransferSheet({
    open,
    onClose,
    vehicle,
    pending,
}: {
    open: boolean;
    onClose: () => void;
    vehicle: VehicleDetail;
    pending: OutgoingTransfer | null;
}) {
    const { t } = useT();
    const form = useForm({ phone: '' });
    const [confirming, setConfirming] = useState(false);

    const phoneReady = form.data.phone.length === 13;

    // Tugma ham, maydondagi Enter ham shu yerga keladi: birinchi marta — "tekshirish" bosqichi, ikkinchisida yuboriladi.
    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (form.processing || !phoneReady) return;
        if (!confirming) {
            setConfirming(true);
            return;
        }
        form.post(route('transfers.store', vehicle.public_id), {
            preserveScroll: true, preserveState: true,
            onSuccess: () => {
                form.reset();
                onClose();
            },
            onFinish: () => setConfirming(false),
        });
    };

    return (
        <Sheet
            open={open}
            onClose={() => {
                setConfirming(false);
                onClose();
            }}
            title={t('Egalikni topshirish')}
            description={t('Yangi egasi o‘z kabinetida 72 soat ichida qabul qiladi. Qabul qilingach, sizning havolalaringiz va berilgan ruxsatlar bekor bo‘ladi.')}
        >
            {pending ? (
                <p className="rounded-xl bg-amber-50 px-3 py-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
                    <span className="font-mono">{formatPhone(pending.to_phone)}</span>{' '}
                    {t('raqamiga yuborilgan taklif hali kutilmoqda. Yangisini yuborish uchun avval uni bekor qiling.')}
                </p>
            ) : (
                <form onSubmit={submit} className="space-y-4" noValidate>
                    <PhoneInput
                        label={t('Yangi egasining telefoni')}
                        autoComplete="off"
                        value={form.data.phone}
                        onChange={(phone) => {
                            setConfirming(false);
                            form.setData('phone', phone);
                        }}
                        error={form.errors.phone}
                        enterKeyHint={confirming ? 'send' : 'next'}
                    />
                    {confirming && (
                        <p role="status" className="flex items-start gap-2 rounded-xl bg-amber-50 px-3 py-2.5 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
                            <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                            <span>
                                {t('Raqamni tekshiring:')} <span className="font-mono font-semibold whitespace-nowrap tabular-nums">{formatPhone(form.data.phone)}</span>.{' '}
                                {t('Davom etish uchun yana bir marta bosing.')}
                            </span>
                        </p>
                    )}
                    <Button
                        type="submit"
                        size="lg"
                        variant={confirming ? 'danger' : 'primary'}
                        className="w-full"
                        disabled={form.processing || !phoneReady}
                        icon={<ArrowRightLeft className="size-4" />}
                    >
                        {form.processing ? t('Yuborilmoqda…') : confirming ? t('Ha, taklif yuborish') : t('Davom etish')}
                    </Button>
                </form>
            )}
        </Sheet>
    );
}

function PlateSheet({ open, onClose, vehicle }: { open: boolean; onClose: () => void; vehicle: VehicleDetail }) {
    const { t } = useT();
    const form = useForm({ plate: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('vehicles.plate', vehicle.public_id), {
            preserveScroll: true, preserveState: true,
            onSuccess: () => {
                form.reset();
                onClose();
            },
        });
    };

    return (
        <Sheet
            open={open}
            onClose={onClose}
            title={vehicle.plate ? t('Davlat raqamini o‘zgartirish') : t('Davlat raqamini qo‘shish')}
            description={t('Eski raqam o‘chirilmaydi — tarixda qoladi va qidiruvda ishlaydi.')}
        >
            <form onSubmit={submit} className="space-y-4" noValidate>
                {vehicle.plate && (
                    <div className="text-sm text-slate-600 dark:text-slate-400">
                        {t('Joriy raqam:')} <span className="font-mono font-semibold tracking-wider text-slate-900 dark:text-white">{formatPlate(vehicle.plate)}</span>
                    </div>
                )}
                <Input
                    label={t('Yangi raqam')}
                    value={form.data.plate}
                    onChange={(e) => form.setData('plate', e.target.value.toUpperCase())}
                    error={form.errors.plate}
                    placeholder="01 A 123 BC"
                    autoCapitalize="characters"
                    autoComplete="off"
                    autoFocus
                    className="font-mono text-lg tracking-widest"
                />
                <Button type="submit" size="lg" className="w-full" disabled={form.processing || form.data.plate.trim() === ''}>
                    {form.processing ? t('Saqlanmoqda…') : t('Saqlash')}
                </Button>
            </form>
        </Sheet>
    );
}

function VehicleQrSheet({ open, onClose, vehicle }: { open: boolean; onClose: () => void; vehicle: VehicleDetail }) {
    const { t } = useT();
    return (
        <Sheet
            open={open}
            onClose={onClose}
            title={t('Mashina QR kodi')}
            description={t('Bu QR faqat mashinani aniqlaydi — tarixni ochmaydi. Uni stiker qilib yopishtirishingiz mumkin: usta skanerlab mashinani tez topadi.')}
        >
            <div className="flex flex-col items-center gap-4">
                <div data-print-solo className="flex flex-col items-center gap-4">
                    <QrCode value={vehicle.qr_url} size={200} title={t(':vehicle QR kodi', { vehicle: `${vehicle.brand} ${vehicle.model}` })} />
                    <div className="text-center">
                        <div className="font-semibold text-slate-900 dark:text-white print:text-black">
                            {vehicle.brand} {vehicle.model} · {vehicle.year}
                        </div>
                        <div className="font-mono text-xs tracking-wider break-all text-slate-500 dark:text-slate-400 print:text-black">{vehicle.vin}</div>
                    </div>
                </div>
                <div className="grid w-full grid-cols-2 gap-2">
                    <Button variant="secondary" onClick={() => copyText(vehicle.qr_url, t('Havola nusxalandi'))} icon={<Copy className="size-4" />}>
                        {t('Nusxalash')}
                    </Button>
                    <Button variant="secondary" onClick={printSolo} icon={<Printer className="size-4" />}>
                        {t('Chop etish')}
                    </Button>
                </div>
            </div>
        </Sheet>
    );
}

function DisputeDialog({ visitId, onClose }: { visitId: string | null; onClose: () => void }) {
    const { t } = useT();
    const form = useForm({ reason: '' });
    const length = form.data.reason.trim().length;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (!visitId) return;
        form.post(route('visits.dispute', visitId), {
            preserveScroll: true, preserveState: true,
            onSuccess: () => {
                form.reset();
                onClose();
            },
        });
    };

    return (
        <Sheet
            open={visitId !== null}
            onClose={() => {
                form.clearErrors();
                onClose();
            }}
            title={t('E’tiroz bildirish')}
            description={t('Yozuv o‘chirilmaydi: u “e’tirozda” belgisi bilan ko‘rinadi. Ustaxona javob beradi, so‘ng moderator hal qiladi.')}
        >
            <form onSubmit={submit} className="space-y-4" noValidate>
                <div className="space-y-1.5">
                    <label htmlFor="dispute-reason" className="block text-sm font-medium text-slate-700 dark:text-slate-300">
                        {t('Nima noto‘g‘ri?')}
                    </label>
                    <textarea
                        id="dispute-reason"
                        rows={5}
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                        maxLength={2000}
                        aria-invalid={form.errors.reason ? true : undefined}
                        placeholder={t('Masalan: bu sanada mashina ustaxonada bo‘lmagan, probeg noto‘g‘ri yozilgan…')}
                        className={cn(
                            'block w-full rounded-xl bg-white px-3.5 py-3 text-base text-slate-900 ring-1 ring-slate-300 outline-none placeholder:text-slate-400 focus:ring-2 focus:ring-emerald-500 sm:text-sm dark:bg-slate-900 dark:text-slate-100 dark:ring-slate-700',
                            form.errors.reason && 'ring-rose-500',
                        )}
                    />
                    <div className="flex justify-between text-xs">
                        <span className="text-rose-600 dark:text-rose-400">{form.errors.reason}</span>
                        <span className={cn('tabular-nums', length < 10 ? 'text-slate-500 dark:text-slate-400' : 'text-emerald-700 dark:text-emerald-400')}>{length < 10 ? t('kamida 10 belgi (:length)', { length }) : length}</span>
                    </div>
                </div>
                <Button type="submit" size="lg" className="w-full" disabled={form.processing || length < 10}>
                    {form.processing ? t('Yuborilmoqda…') : t('E’tirozni yuborish')}
                </Button>
            </form>
        </Sheet>
    );
}
