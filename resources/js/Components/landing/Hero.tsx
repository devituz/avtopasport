import { Link } from '@inertiajs/react';
import { motion } from 'motion/react';
import { QRCodeSVG } from 'qrcode.react';
import { ArrowRight, Car, EyeOff, FileSearch, Gauge, Lock, Smartphone, Store } from 'lucide-react';
import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n';
import { formatKm } from '../format';
import { OdometerChart } from '../OdometerChart';
import { buttonClass } from '../ui/Button';
import { Photo } from './Photo';
import { PHOTOS } from './photos';
import { SAMPLE_CHART, SAMPLE_WORKSHOPS } from './sample';

/**
 * Hero: to'liq kenglikdagi ustaxona surati, ustida sarlavha va jonli "pasport" kartasi.
 * demo — haqiqiy xaridor hisoboti (/s/{token}); bo'lsa "Namuna hisobot" tugmasi va karta havolaga aylanadi.
 * qrValue — stend uchun QR (faqat desktop): telefon bilan skanerlab, hisobotni qo'lda ko'rish.
 */
export function Hero({ garage, workshop, demo, qrValue }: { garage: string; workshop: string; demo: string | null; qrValue: string }) {
    const { t, tChoice } = useT();
    const lastKm = SAMPLE_CHART[SAMPLE_CHART.length - 1].km;
    const anomalies = SAMPLE_CHART.filter((p) => p.anomaly).length;

    return (
        <section className="bleed relative isolate -mt-6 overflow-hidden sm:-mt-10 bg-slate-950 text-white" aria-labelledby="hero-title">
            <Photo
                photo={PHOTOS.hero}
                priority
                sizes="100vw"
                className="absolute inset-x-0 top-0 -z-20 h-[360px] sm:h-[520px] lg:inset-y-0 lg:h-auto"
                imgClassName="object-[68%_center] brightness-[1.15] contrast-[1.05] lg:object-center"
            />
            {/* Matn o'qilishi uchun: mobilda yuqoridan pastga, desktopda chapdan o'ngga qoraytirish. */}
            <div
                aria-hidden
                className="absolute inset-0 -z-10 bg-[linear-gradient(to_bottom,rgb(2_6_23/0.2)_0,rgb(2_6_23/0.55)_150px,rgb(2_6_23/0.92)_300px,rgb(2_6_23)_360px)] sm:bg-[linear-gradient(to_bottom,rgb(2_6_23/0.25)_0,rgb(2_6_23/0.6)_260px,rgb(2_6_23)_520px)] lg:bg-transparent lg:bg-gradient-to-r lg:from-slate-950/90 lg:from-15% lg:via-slate-950/45 lg:via-45% lg:to-transparent lg:to-75%"
            />

            <div className="mx-auto grid max-w-6xl items-center gap-10 px-4 pt-36 pb-10 sm:px-6 sm:pt-64 sm:pb-14 lg:min-h-[min(760px,calc(100dvh-4rem))] lg:grid-cols-[1.1fr_0.9fr] lg:gap-14 lg:py-16">
                <motion.div initial={{ opacity: 0, y: 8 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.25 }}>
                    <p className="text-sm font-medium tracking-wide text-emerald-300">{t('Avtomobilning raqamli xizmat tarixi')}</p>
                    <h1 id="hero-title" className="mt-3 text-[2.125rem] sm:mt-4 sm:text-4xl leading-[1.08] font-semibold tracking-tight text-balance sm:text-5xl lg:text-6xl">
                        <span className="whitespace-nowrap">{t('Mashina tarixi —')}</span> {t('so‘zda emas, ustaxona yozuvida')}
                    </h1>
                    <p className="mt-4 max-w-xl text-base text-pretty text-slate-200 sm:mt-5 sm:text-lg">
                        {t('Har bir ta’mir va texnik xizmatni ustaxona VIN bo‘yicha qayd etadi va tasdiqlaydi. Tasdiqlangan yozuvni hech kim o‘zgartira olmaydi. Sotayotganda xaridorga bitta havola yuborasiz.')}
                    </p>
                    <div className="mt-6 flex flex-col gap-3 sm:mt-8 sm:flex-row">
                        <Link href={garage} prefetch className={buttonClass('primary', 'lg', 'dark:bg-emerald-500 dark:text-emerald-950')}>
                            <Car className="size-5" aria-hidden />
                            {t('Garajga kirish')}
                            <ArrowRight className="size-4" aria-hidden />
                        </Link>
                        <a
                            href={workshop}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-white/10 px-6 font-medium text-white ring-1 ring-white/30 backdrop-blur-sm transition-colors hover:bg-white/20 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none"
                        >
                            <Store className="size-5" aria-hidden />
                            {t('Ustaxona sifatida ulanish')}
                        </a>
                    </div>
                    {demo && (
                        <a
                            href={demo}
                            className="group mt-3 inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-emerald-400/10 px-5 font-medium text-emerald-100 ring-1 ring-emerald-300/40 transition-colors hover:bg-emerald-400/20 focus-visible:ring-2 focus-visible:ring-emerald-300 focus-visible:outline-none sm:w-auto sm:justify-start"
                        >
                            <FileSearch className="size-5 text-emerald-300" aria-hidden />
                            {t('Namuna hisobot — 10 soniyada')}
                            <span className="hidden text-sm font-normal text-emerald-200/70 sm:inline">· {t('ro‘yxatdan o‘tmasdan')}</span>
                            <ArrowRight className="size-4 transition-transform group-hover:translate-x-0.5" aria-hidden />
                        </a>
                    )}
                    <ul className="mt-7 flex flex-wrap gap-x-6 gap-y-2 text-sm text-slate-200 sm:mt-8">
                        <li className="inline-flex items-center gap-1.5">
                            <Lock className="size-4 text-emerald-300" aria-hidden /> {t('Tasdiqlangan yozuv o‘zgarmaydi')}
                        </li>
                        <li className="inline-flex items-center gap-1.5">
                            <Gauge className="size-4 text-emerald-300" aria-hidden /> {t('Probeg kamaysa — ogohlantirish')}
                        </li>
                        <li className="inline-flex items-center gap-1.5">
                            <EyeOff className="size-4 text-emerald-300" aria-hidden /> {t('Xaridor ism va telefonni ko‘rmaydi')}
                        </li>
                    </ul>
                </motion.div>

                <motion.div initial={{ opacity: 0, y: 12 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.3, delay: 0.08 }}>
                    <SampleCardShell demo={demo}>
                        <div className="flex items-start justify-between gap-3">
                            <div className="min-w-0">
                                <p className="text-xs text-slate-500 dark:text-slate-400">{t('Namuna hisobot')}</p>
                                <p className="text-lg font-semibold">Chevrolet Cobalt 2019</p>
                                <p className="font-mono text-xs tracking-wider text-slate-500 dark:text-slate-400">
                                    <span className="whitespace-nowrap">XWBJA69V9KA123456</span> · <span className="whitespace-nowrap">01 A *** BC</span>
                                </p>
                            </div>
                            <span className="shrink-0 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium whitespace-nowrap text-amber-800 ring-1 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-400/30">
                                {tChoice(':count ta anomaliya', anomalies)}
                            </span>
                        </div>
                        <OdometerChart points={SAMPLE_CHART} height={180} className="mt-3" />
                        <dl className="mt-3 grid grid-cols-3 divide-x divide-slate-100 rounded-xl bg-slate-50 py-2.5 text-center dark:divide-slate-800 dark:bg-slate-800/60">
                            <div>
                                <dt className="text-xs text-slate-500 dark:text-slate-400">{t('Oxirgi probeg')}</dt>
                                <dd className="text-sm font-semibold tabular-nums">{formatKm(lastKm)}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-slate-500 dark:text-slate-400">{t('Yozuvlar')}</dt>
                                <dd className="text-sm font-semibold tabular-nums">{SAMPLE_CHART.length}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-slate-500 dark:text-slate-400">{t('Ustaxonalar')}</dt>
                                <dd className="text-sm font-semibold tabular-nums">{SAMPLE_WORKSHOPS}</dd>
                            </div>
                        </dl>
                        {demo && (
                            <p className="mt-3 flex items-center justify-between gap-2 text-sm font-semibold text-emerald-700 dark:text-emerald-400">
                                {t('To‘liq hisobotni ko‘rish')}
                                <ArrowRight className="size-4 transition-transform group-hover:translate-x-0.5" aria-hidden />
                            </p>
                        )}
                    </SampleCardShell>

                    {/* Stend uchun: telefonda ochish (faqat katta ekran — mobilda foydalanuvchi allaqachon telefonda). */}
                    {qrValue && (
                        <div className="mt-4 hidden items-center gap-4 rounded-2xl bg-white/5 p-3 pr-5 ring-1 ring-white/15 backdrop-blur-sm lg:flex">
                            <span className="shrink-0 rounded-lg bg-white p-1.5">
                                <QRCodeSVG value={qrValue} size={92} level="L" marginSize={0} bgColor="#ffffff" fgColor="#0f172a" title={demo ? t('Namuna hisobot QR kodi') : t('AvtoPasport QR kodi')} />
                            </span>
                            <span className="text-sm text-slate-300">
                                <span className="flex items-center gap-1.5 font-medium text-white">
                                    <Smartphone className="size-4 text-emerald-300" aria-hidden /> {t('Telefoningizda oching')}
                                </span>
                                <span className="mt-0.5 block">
                                    {demo ? t('Kamerani QR kodga qarating — xaridor ko‘radigan hisobot ochiladi.') : t('Kamerani QR kodga qarating — sayt telefoningizda ochiladi.')}
                                </span>
                            </span>
                        </div>
                    )}
                </motion.div>
            </div>
        </section>
    );
}

/** Namuna karta: demo havolasi bo'lsa — butun karta bosiladigan havola. */
function SampleCardShell({ demo, children }: { demo: string | null; children: ReactNode }) {
    const { t } = useT();
    const card =
        'block rounded-2xl bg-white p-4 text-slate-900 shadow-2xl shadow-black/40 ring-1 ring-white/10 sm:p-5 dark:bg-slate-900 dark:text-slate-100';
    if (!demo) return <div className={card}>{children}</div>;
    return (
        <a
            href={demo}
            aria-label={t('Namuna hisobot: :car — to‘liq hisobotni ochish', { car: 'Chevrolet Cobalt 2019' })}
            className={`group ${card} transition-shadow hover:ring-2 hover:ring-emerald-400/70 focus-visible:ring-2 focus-visible:ring-emerald-300 focus-visible:outline-none`}
        >
            {children}
        </a>
    );
}

export default Hero;
