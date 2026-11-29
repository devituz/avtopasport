import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Car, CircleCheck, CircleAlert, Info, Link2, Lock, Plus } from 'lucide-react';
import { AnimatePresence, motion } from 'motion/react';
import { useState, type FormEvent } from 'react';
import { cn } from '@/Components/cn';
import { Button, Card, Input } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { route } from '@/lib/route';
import { isValidVin, normalizeVin, vinCheckDigitWarning } from '@/lib/vin';
import { useT } from '@/lib/i18n';
import type { VinConflict } from '@/types';

export default function VehicleCreate({ maxYear, conflict }: { maxYear: number; conflict: VinConflict | null }) {
    const form = useForm({
        vin: conflict?.vin ?? '',
        brand: '',
        model: '',
        year: '',
        color: '',
        plate: '',
        engine: '',
    });
    const [claiming, setClaiming] = useState(false);
    const { t } = useT();

    const vin = form.data.vin;
    const vinComplete = vin.length === 17;
    const vinValid = isValidVin(vin);
    const checkOk = vinValid && !vinCheckDigitWarning(vin);
    const showConflict = conflict !== null && (vin === '' || conflict.vin === vin);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('vehicles.store'), { preserveScroll: true });
    };

    const claim = (publicId: string) => {
        router.post(route('vehicles.claim', publicId), {}, { onStart: () => setClaiming(true), onFinish: () => setClaiming(false) });
    };

    return (
        <AppLayout title={t('Mashina qo‘shish')}>
            <Link
                href={route('garage')}
                className="inline-flex min-h-11 items-center gap-2 rounded-xl text-sm font-medium text-slate-600 hover:text-slate-900 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:text-slate-400 dark:hover:text-white"
            >
                <ArrowLeft className="size-4" /> {t('Garajga qaytish')}
            </Link>

            <div className="mt-2 grid gap-6 lg:grid-cols-[1fr_320px]">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900 sm:text-3xl dark:text-white">{t('Mashina qo‘shish')}</h1>
                    <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        {t('VIN kodi texpasportda va old oynaning pastki burchagida yozilgan. Ustaxona avval qayd etgan bo‘lsa — tarix sizga biriktiriladi.')}
                    </p>

                    <AnimatePresence>
                        {conflict && showConflict && (
                            <motion.div initial={{ opacity: 0, y: -6 }} animate={{ opacity: 1, y: 0 }} exit={{ opacity: 0 }} className="mt-5">
                                {conflict.type === 'unclaimed' && conflict.vehicle ? (
                                    <Card className="overflow-hidden ring-emerald-300 dark:ring-emerald-500/40">
                                        <div className="flex items-start gap-3 bg-emerald-50 p-4 dark:bg-emerald-500/10">
                                            <Link2 className="mt-0.5 size-5 shrink-0 text-emerald-700 dark:text-emerald-300" />
                                            <div>
                                                <div className="font-semibold text-emerald-900 dark:text-emerald-200">{t('Bu mashinaning tarixi bor')}</div>
                                                <p className="text-sm text-emerald-800/80 dark:text-emerald-300/80">
                                                    {t('Ustaxona uni avval qayd etgan, hozircha egasi biriktirilmagan. O‘zingizga biriktirasizmi?')}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between">
                                            <div className="flex items-center gap-3">
                                                <span className="grid size-11 place-items-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                                    <Car className="size-5" />
                                                </span>
                                                <div>
                                                    <div className="font-semibold text-slate-900 dark:text-white">
                                                        {conflict.vehicle.brand} {conflict.vehicle.model} · {conflict.vehicle.year}
                                                    </div>
                                                    <div className="font-mono text-xs tracking-wider text-slate-500 dark:text-slate-400">{conflict.vehicle.vin}</div>
                                                </div>
                                            </div>
                                            <Button onClick={() => claim(conflict.vehicle!.public_id)} disabled={claiming} icon={<Link2 className="size-4" />}>
                                                {claiming ? t('Biriktirilmoqda…') : t('O‘zimga biriktirish')}
                                            </Button>
                                        </div>
                                        <p className="border-t border-slate-100 px-4 py-3 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                            {t('Biriktirgach tarix darhol ko‘rinadi, egalik esa moderator tomonidan tekshiriladi.')}
                                        </p>
                                    </Card>
                                ) : (
                                    <Card className="flex items-start gap-3 p-4 ring-rose-300 dark:ring-rose-500/40">
                                        <Lock className="mt-0.5 size-5 shrink-0 text-rose-600 dark:text-rose-400" />
                                        <div>
                                            <div className="font-semibold text-slate-900 dark:text-white">{t('Bu VIN band')}</div>
                                            <p data-vin-taken className="text-sm text-slate-600 dark:text-slate-400">
                                                {conflict.message ??
                                                    t('Bu VIN boshqa foydalanuvchiga biriktirilgan. Mashina sizniki bo‘lsa: (1) oldingi egasidan ilovada «Egalikni topshirish»ni so‘rang; (2) buning iloji bo‘lmasa, texpasport bilan qo‘llab-quvvatlashga murojaat qiling.')}
                                            </p>
                                        </div>
                                    </Card>
                                )}
                            </motion.div>
                        )}
                    </AnimatePresence>

                    <Card className="mt-5 p-5 sm:p-6">
                        <form onSubmit={submit} className="space-y-5" noValidate>
                            <div className="space-y-1.5">
                                <Input
                                    label={t('VIN kodi')}
                                    name="vin"
                                    enterKeyHint="next"
                                    autoCorrect="off"
                                    value={vin}
                                    onChange={(e) => form.setData('vin', normalizeVin(e.target.value))}
                                    error={form.errors.vin}
                                    autoFocus
                                    autoCapitalize="characters"
                                    autoComplete="off"
                                    spellCheck={false}
                                    maxLength={17}
                                    placeholder={t('Masalan: XWB…')}
                                    className="font-mono text-lg tracking-[0.18em] uppercase placeholder:font-sans placeholder:text-base placeholder:tracking-normal placeholder:text-slate-400/70 placeholder:normal-case dark:placeholder:text-slate-500/70"
                                />
                                {!form.errors.vin && (
                                    <div className="flex items-center justify-between gap-2 text-xs">
                                        <span
                                            className={cn(
                                                'flex items-center gap-1.5',
                                                !vinComplete && 'text-slate-500 dark:text-slate-400',
                                                vinComplete && checkOk && 'text-emerald-700 dark:text-emerald-400',
                                                vinComplete && vinValid && !checkOk && 'text-amber-700 dark:text-amber-400',
                                                vinComplete && !vinValid && 'text-rose-600 dark:text-rose-400',
                                            )}
                                            aria-live="polite"
                                        >
                                            {!vinComplete && <Info className="size-3.5" />}
                                            {vinComplete && checkOk && <CircleCheck className="size-3.5" />}
                                            {vinComplete && !checkOk && <CircleAlert className="size-3.5" />}
                                            {!vinComplete && t('Lotin harflari va raqamlar (I, O, Q avtomatik 1 va 0 ga almashtiriladi)')}
                                            {vinComplete && checkOk && t('VIN formati to‘g‘ri')}
                                            {vinComplete && vinValid && !checkOk && t('Nazorat belgisi mos emas — VIN’ni qayta tekshiring (saqlash mumkin)')}
                                            {vinComplete && !vinValid && t('VIN’da ruxsat etilmagan belgi bor')}
                                        </span>
                                        <span className="font-mono text-slate-500 tabular-nums dark:text-slate-400">{vin.length}/17</span>
                                    </div>
                                )}
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <Input
                                    label={t('Marka')}
                                    enterKeyHint="next"
                                    value={form.data.brand}
                                    onChange={(e) => form.setData('brand', e.target.value)}
                                    error={form.errors.brand}
                                    placeholder="Chevrolet"
                                    list="brand-suggestions"
                                    autoComplete="off"
                                />
                                <Input
                                    label={t('Model')}
                                    enterKeyHint="next"
                                    value={form.data.model}
                                    onChange={(e) => form.setData('model', e.target.value)}
                                    error={form.errors.model}
                                    placeholder="Cobalt"
                                    autoComplete="off"
                                />
                                <Input
                                    label={t('Ishlab chiqarilgan yil')}
                                    type="text"
                                    inputMode="numeric"
                                    pattern="\d*"
                                    maxLength={4}
                                    enterKeyHint="next"
                                    title={t('1980 — :max', { max: maxYear })}
                                    value={form.data.year}
                                    onChange={(e) => form.setData('year', e.target.value.replace(/\D/g, '').slice(0, 4))}
                                    error={form.errors.year}
                                    placeholder="2019"
                                    className="tabular-nums"
                                />
                                <Input
                                    label={t('Rang')}
                                    enterKeyHint="next"
                                    value={form.data.color}
                                    onChange={(e) => form.setData('color', e.target.value)}
                                    error={form.errors.color}
                                    placeholder={t('Oq')}
                                    list="color-suggestions"
                                    autoComplete="off"
                                />
                                <Input
                                    label={t('Davlat raqami (ixtiyoriy)')}
                                    enterKeyHint="next"
                                    autoCorrect="off"
                                    spellCheck={false}
                                    value={form.data.plate}
                                    onChange={(e) => form.setData('plate', e.target.value.toUpperCase())}
                                    error={form.errors.plate}
                                    placeholder="01 A 123 BC"
                                    autoCapitalize="characters"
                                    autoComplete="off"
                                    className="font-mono tracking-wider"
                                />
                                <Input
                                    label={t('Dvigatel (ixtiyoriy)')}
                                    enterKeyHint="done"
                                    value={form.data.engine}
                                    onChange={(e) => form.setData('engine', e.target.value)}
                                    error={form.errors.engine}
                                    placeholder={t('1.5 benzin')}
                                    autoComplete="off"
                                />
                            </div>

                            <datalist id="brand-suggestions">
                                {['Chevrolet', 'BYD', 'Kia', 'Hyundai', 'Toyota', 'Lada', 'Chery', 'Haval', 'Volkswagen', 'Mercedes-Benz'].map((b) => (
                                    <option key={b} value={b} />
                                ))}
                            </datalist>
                            <datalist id="color-suggestions">
                                {[t('Oq'), t('Qora'), t('Kumushrang'), t('Kulrang'), t('Ko‘k'), t('Qizil'), t('Yashil'), t('Jigarrang')].map((c) => (
                                    <option key={c} value={c} />
                                ))}
                            </datalist>

                            <Button type="submit" size="lg" className="w-full sm:w-auto" disabled={form.processing} icon={<Plus className="size-4" />}>
                                {form.processing ? t('Saqlanmoqda…') : t('Garajga qo‘shish')}
                            </Button>
                        </form>
                    </Card>
                </div>

                <aside className="space-y-3">
                    <Card className="p-5">
                        <h2 className="font-semibold text-slate-900 dark:text-white">{t('Keyin nima bo‘ladi?')}</h2>
                        <ol className="mt-3 space-y-3 text-sm text-slate-600 dark:text-slate-400">
                            <li className="flex gap-3">
                                <StepDot n={1} /> {t('Mashina garajingizda “Tekshiruvda” holatida paydo bo‘ladi.')}
                            </li>
                            <li className="flex gap-3">
                                <StepDot n={2} /> {t('Ustaxonaga borganingizda 6 xonali kod berasiz — usta tarixni ko‘radi va yangi yozuv kiritadi.')}
                            </li>
                            <li className="flex gap-3">
                                <StepDot n={3} /> {t('Sotishda xaridorga muddatli havola ulashasiz.')}
                            </li>
                        </ol>
                    </Card>
                </aside>
            </div>
        </AppLayout>
    );
}

function StepDot({ n }: { n: number }) {
    return (
        <span className="grid size-6 shrink-0 place-items-center rounded-full bg-emerald-100 text-xs font-semibold text-emerald-800 tabular-nums dark:bg-emerald-500/15 dark:text-emerald-300">
            {n}
        </span>
    );
}
