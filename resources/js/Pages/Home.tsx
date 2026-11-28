import { Head, Link } from '@inertiajs/react';
import { motion } from 'motion/react';
import {
    ArrowRight,
    BadgeCheck,
    Car,
    ClipboardCheck,
    EyeOff,
    FileWarning,
    Gauge,
    History,
    KeyRound,
    Lock,
    ScanLine,
    Share2,
    ShieldAlert,
    ShieldCheck,
    ShieldHalf,
    ShoppingBag,
    Store,
    Wrench,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '../Components/cn';
import { Disclaimer } from '../Components/Disclaimer';
import { OdometerChart } from '../Components/OdometerChart';
import { PublicShell } from '../Components/PublicShell';
import { Timeline } from '../Components/Timeline';
import { TRUST_FACTORS, TRUST_LEVEL_STYLE } from '../Components/trust';
import { buttonClass } from '../Components/ui/Button';
import { Card } from '../Components/ui/Card';
import type { OdometerPoint, Visit } from '../types';

interface Props {
    links?: { garage: string; login: string; register: string; workshop: string };
}

const reveal = {
    initial: { opacity: 0, y: 8 },
    whileInView: { opacity: 1, y: 0 },
    viewport: { once: true, margin: '-60px' },
    transition: { duration: 0.25, ease: 'easeOut' },
} as const;

// Landingdagi namuna (haqiqiy ma'lumot emas).
const SAMPLE_VISITS: Visit[] = [
    {
        public_id: 'demo-3',
        visit_date: '2026-09-14',
        odometer_km: 86_400,
        status: 'confirmed',
        workshop: { name: 'Turbo Servis', city: 'Toshkent', verified: true },
        mechanic_name: 'Aziz K.',
        confirmed_by_name: 'Bekzod R.',
        items: [
            { category: 'engine_oil', category_label: 'Motor moyi', action: 'replaced', action_label: 'Almashtirildi', description: '5W-30 sintetik moy va moy filtri', part_name: 'Moy filtri' },
            { category: 'brakes', category_label: 'Tormoz tizimi', action: 'inspected', action_label: 'Tekshirildi', description: 'Old kolodkalar 60% qolgan', part_name: null },
        ],
        evidence: [],
        trust: { score: 85, level: 'high', flags: ['no_evidence'] },
        owner_ack: true,
        disputed: false,
        is_correction: false,
        entered_at: '2026-09-14T12:00:00+05:00',
    },
    {
        public_id: 'demo-2',
        visit_date: '2026-03-02',
        odometer_km: 71_900,
        status: 'confirmed',
        workshop: { name: 'Avto Usta Pro', city: 'Samarqand', verified: false },
        mechanic_name: 'Sardor M.',
        confirmed_by_name: 'Sardor M.',
        items: [
            { category: 'suspension', category_label: 'Osma (hodovoy)', action: 'replaced', action_label: 'Almashtirildi', description: 'Old amortizatorlar', part_name: 'Amortizator' },
        ],
        evidence: [],
        trust: { score: 45, level: 'medium', flags: ['workshop_unverified', 'self_confirmed', 'no_evidence'] },
        owner_ack: true,
        disputed: false,
        is_correction: false,
        entered_at: '2026-03-03T09:00:00+05:00',
    },
    {
        public_id: 'demo-1',
        visit_date: '2025-11-20',
        odometer_km: 58_300,
        status: 'confirmed',
        workshop: { name: 'Turbo Servis', city: 'Toshkent', verified: true },
        mechanic_name: 'Aziz K.',
        confirmed_by_name: 'Bekzod R.',
        items: [
            { category: 'diagnostics', category_label: 'Diagnostika', action: 'inspected', action_label: 'Tekshirildi', description: 'Kompyuter diagnostikasi', part_name: null },
        ],
        evidence: [],
        trust: { score: 39, level: 'low', flags: ['odometer_anomaly', 'no_evidence'] },
        owner_ack: false,
        disputed: false,
        odometer_anomaly: true,
        is_correction: false,
        entered_at: '2025-11-20T15:00:00+05:00',
    },
];

const SAMPLE_CHART: OdometerPoint[] = [
    { date: '2024-06-10', km: 32_100, anomaly: false },
    { date: '2025-01-18', km: 47_800, anomaly: false },
    { date: '2025-06-05', km: 61_200, anomaly: false },
    { date: '2025-11-20', km: 58_300, anomaly: true },
    { date: '2026-03-02', km: 71_900, anomaly: false },
    { date: '2026-09-14', km: 86_400, anomaly: false },
];

export default function Home({ links }: Props) {
    const garage = links?.garage ?? '/garage';
    const workshop = links?.workshop ?? '/workshop';

    return (
        <PublicShell wide className="py-0 sm:py-0">
            <Head title="Avtomobil xizmat tarixining raqamli pasporti">
                <meta
                    name="description"
                    content="AvtoPasport — ustaxonalar qayd etgan, o‘zgartirib bo‘lmaydigan avtomobil xizmat tarixi. Egasi ruxsati bilan xaridorga ko‘rsatiladi."
                />
            </Head>

            {/* Hero */}
            <section className="relative isolate -mx-4 overflow-hidden px-4 pt-12 pb-16 sm:-mx-6 sm:px-6 sm:pt-20 sm:pb-24">
                <div aria-hidden className="pointer-events-none absolute inset-0 -z-10">
                    <div className="absolute -top-32 left-1/2 h-80 w-[44rem] -translate-x-1/2 rounded-full bg-emerald-400/25 blur-3xl dark:bg-emerald-500/15" />
                    <div className="absolute top-40 -right-24 size-72 rounded-full bg-teal-300/20 blur-3xl dark:bg-teal-500/10" />
                </div>
                <div className="grid items-center gap-12 lg:grid-cols-[1.1fr_1fr]">
                    <motion.div initial={{ opacity: 0, y: 8 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.25 }}>
                        <p className="inline-flex items-center gap-1.5 rounded-full bg-white/70 px-3 py-1 text-xs font-medium text-emerald-700 ring-1 ring-emerald-600/20 backdrop-blur dark:bg-slate-900/60 dark:text-emerald-300 dark:ring-emerald-400/30">
                            <ShieldCheck className="size-3.5" aria-hidden />
                            O‘zgartirib bo‘lmaydigan xizmat tarixi
                        </p>
                        <h1 className="mt-5 text-4xl font-semibold tracking-tight text-balance text-slate-900 sm:text-5xl lg:text-6xl dark:text-white">
                            Mashinangizning <span className="text-emerald-600 dark:text-emerald-400">raqamli pasporti</span>
                        </h1>
                        <p className="mt-5 max-w-xl text-lg text-pretty text-slate-600 dark:text-slate-400">
                            Har bir ta’mir va texnik xizmat ustaxona tomonidan VIN bo‘yicha qayd etiladi, tasdiqlanadi va hech kim o‘chira olmaydi. Sotayotganda
                            xaridorga bitta havola bilan ishonchli tarixni ko‘rsating.
                        </p>
                        <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                            <Link href={garage} prefetch className={buttonClass('primary', 'lg')}>
                                <Car className="size-5" aria-hidden />
                                Garajga kirish
                                <ArrowRight className="size-4" aria-hidden />
                            </Link>
                            <a href={workshop} className={buttonClass('secondary', 'lg')}>
                                <Store className="size-5" aria-hidden />
                                Ustaxona sifatida kirish
                            </a>
                        </div>
                        <ul className="mt-8 flex flex-wrap gap-x-6 gap-y-2 text-sm text-slate-600 dark:text-slate-400">
                            <li className="inline-flex items-center gap-1.5">
                                <Lock className="size-4 text-emerald-600 dark:text-emerald-400" aria-hidden /> Tasdiqlangan yozuv o‘zgarmaydi
                            </li>
                            <li className="inline-flex items-center gap-1.5">
                                <EyeOff className="size-4 text-emerald-600 dark:text-emerald-400" aria-hidden /> Shaxsiy ma’lumot yashirin
                            </li>
                            <li className="inline-flex items-center gap-1.5">
                                <Gauge className="size-4 text-emerald-600 dark:text-emerald-400" aria-hidden /> Probeg nazorati
                            </li>
                        </ul>
                    </motion.div>

                    <motion.div initial={{ opacity: 0, y: 12 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.3, delay: 0.08 }}>
                        <Card className="p-4 shadow-xl shadow-emerald-900/5 sm:p-6">
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="text-xs text-slate-500 dark:text-slate-400">Namuna hisobot</p>
                                    <p className="text-lg font-semibold">Chevrolet Cobalt 2019</p>
                                    <p className="font-mono text-xs tracking-wider text-slate-500 dark:text-slate-400">
                                        <span className="whitespace-nowrap">XWBJA69V9KA123456</span> · <span className="whitespace-nowrap">01 A *** BC</span>
                                    </p>
                                </div>
                                <span className="shrink-0 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium whitespace-nowrap text-amber-800 ring-1 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-400/30">
                                    1 ta anomaliya
                                </span>
                            </div>
                            <OdometerChart points={SAMPLE_CHART} height={190} className="mt-4" />
                        </Card>
                    </motion.div>
                </div>
            </section>

            {/* Muammo */}
            <section className="py-12 sm:py-16" aria-labelledby="problem-title">
                <motion.div {...reveal} className="max-w-2xl">
                    <h2 id="problem-title" className="text-2xl font-semibold tracking-tight sm:text-3xl">
                        Ishlatilgan mashina bozori — ishonch muammosi
                    </h2>
                    <p className="mt-3 text-slate-600 dark:text-slate-400">
                        Sotuvchi hamma narsani biladi, xaridor esa deyarli hech narsani. Natijada halol egalar mashinasini arzon sotadi, xaridorlar esa tavakkal qiladi.
                    </p>
                </motion.div>
                <div className="mt-8 grid gap-4 sm:grid-cols-3">
                    <Feature reveal icon={<Gauge />} tone="danger" title="Probeg “buraladi”">
                        Odometr ko‘rsatkichini tekshirishning oddiy usuli yo‘q — qog‘oz servis daftarchasini istalgancha yozish mumkin.
                    </Feature>
                    <Feature reveal icon={<FileWarning />} tone="danger" title="Tarix tarqoq">
                        Ta’mirlar turli ustaxonalarda bo‘ladi, cheklar yo‘qoladi, yangi egaga hech narsa yetib bormaydi.
                    </Feature>
                    <Feature reveal icon={<ShieldAlert />} tone="danger" title="So‘zga ishonish">
                        “Bitta ham urilmagan, moyi vaqtida almashgan” — buni isbotlab ham, rad etib ham bo‘lmaydi.
                    </Feature>
                </div>
            </section>

            {/* Qanday ishlaydi */}
            <section className="py-12 sm:py-16" aria-labelledby="how-title">
                <motion.h2 {...reveal} id="how-title" className="text-2xl font-semibold tracking-tight sm:text-3xl">
                    Qanday ishlaydi
                </motion.h2>
                <ol className="mt-8 grid gap-4 sm:grid-cols-3">
                    <Step n={1} icon={<ScanLine />} title="Usta qayd etadi">
                        Ustaxona mashinani VIN, davlat raqami yoki QR orqali topadi va bajarilgan ishlarni probeg, suratlar bilan kiritadi.
                    </Step>
                    <Step n={2} icon={<ClipboardCheck />} title="Admin tasdiqlaydi">
                        Ustaxona admini yozuvni tasdiqlaydi — shundan so‘ng uni hech kim, hatto platforma admini ham o‘zgartira olmaydi.
                    </Step>
                    <Step n={3} icon={<Share2 />} title="Egasi ulashadi">
                        Egasi tarixni ko‘radi, tasdiqlaydi yoki e’tiroz bildiradi va xaridorga muddatli havola yuboradi.
                    </Step>
                </ol>
            </section>

            {/* Kimlar uchun */}
            <section className="py-12 sm:py-16" aria-labelledby="who-title">
                <motion.h2 {...reveal} id="who-title" className="text-2xl font-semibold tracking-tight sm:text-3xl">
                    Har bir tomon uchun foyda
                </motion.h2>
                <div className="mt-8 grid gap-4 lg:grid-cols-3">
                    <Feature reveal icon={<Car />} title="Mashina egasiga">
                        Butun xizmat tarixi bir joyda. Sotishda tarixni isbotlab, mashinani munosib narxga soting. Ustaga 6 xonali kod bilan vaqtinchalik ruxsat bering.
                    </Feature>
                    <Feature reveal icon={<Wrench />} title="Ustaxonaga">
                        Raqamli ish buyurtmalari, mijozning oldingi tarixini (ruxsati bilan) ko‘rish va “tasdiqlangan ustaxona” belgisi bilan obro‘.
                    </Feature>
                    <Feature reveal icon={<ShoppingBag />} title="Xaridorga">
                        Probeg grafigi, anomaliyalar, nizolar va ishonch bali — sotuvchining shaxsiy ma’lumotlarisiz, bitta havolada.
                    </Feature>
                </div>
            </section>

            {/* Ishonch belgilari */}
            <section className="py-12 sm:py-16" aria-labelledby="trust-title">
                <div className="grid gap-10 lg:grid-cols-2">
                    <motion.div {...reveal}>
                        <h2 id="trust-title" className="text-2xl font-semibold tracking-tight sm:text-3xl">
                            Ishonch belgilari nimani anglatadi
                        </h2>
                        <p className="mt-3 text-slate-600 dark:text-slate-400">
                            Har bir tasdiqlangan yozuvga avtomatik 0–100 ball beriladi. Ball qanday yig‘ilgani har doim ochiq ko‘rinadi.
                        </p>
                        <div className="mt-6 space-y-3">
                            <Level level="high" icon={<ShieldCheck />} title="Yashil · 70 va undan yuqori">
                                Tasdiqlangan ustaxona, mustaqil tasdiq, dalillar va egasining roziligi bor.
                            </Level>
                            <Level level="medium" icon={<ShieldHalf />} title="Sariq · 40–69">
                                Yozuv bor, lekin ba’zi tasdiqlar yoki dalillar yetishmaydi.
                            </Level>
                            <Level level="low" icon={<ShieldAlert />} title="Qizil · 40 dan past">
                                Kam tasdiqlangan yoki probeg anomaliyasi, ochiq nizo, bloklangan ustaxona — bunday yozuv har doim qizil.
                            </Level>
                        </div>
                    </motion.div>
                    <motion.div {...reveal}>
                        <Card className="p-5 sm:p-6">
                            <h3 className="font-semibold">Ball qanday hisoblanadi</h3>
                            <ul className="mt-4 divide-y divide-slate-100 dark:divide-slate-800">
                                {TRUST_FACTORS.map((f) => (
                                    <li key={f.label} className="flex items-center justify-between gap-4 py-3 text-sm">
                                        <span className="inline-flex items-center gap-2 text-slate-700 dark:text-slate-300">
                                            <BadgeCheck className="size-4 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden />
                                            {f.label}
                                        </span>
                                        <span className="font-semibold tabular-nums text-emerald-700 dark:text-emerald-300">+{f.points}</span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    </motion.div>
                </div>
            </section>

            {/* Namuna timeline */}
            <section className="py-12 sm:py-16" aria-labelledby="sample-title">
                <div className="grid gap-10 lg:grid-cols-[1fr_1.3fr]">
                    <motion.div {...reveal}>
                        <h2 id="sample-title" className="text-2xl font-semibold tracking-tight sm:text-3xl">
                            Xaridor nimani ko‘radi
                        </h2>
                        <p className="mt-3 text-slate-600 dark:text-slate-400">
                            Har bir tashrif — qaysi ustaxona, qaysi usta, qachon bajarilgan va qachon kiritilgan. Kartani bosing — ishlar ro‘yxati, ishonch bali
                            tushuntirishi ochiladi.
                        </p>
                        <ul className="mt-6 space-y-3 text-sm text-slate-700 dark:text-slate-300">
                            <li className="flex gap-2">
                                <History className="size-5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden /> Kelib chiqishi ko‘rinadi: ustaxona, usta, sanalar
                            </li>
                            <li className="flex gap-2">
                                <KeyRound className="size-5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden /> Davlat raqami maskalangan, egasining ismi va telefoni yo‘q
                            </li>
                            <li className="flex gap-2">
                                <Lock className="size-5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden /> Xatolar o‘chirilmaydi — faqat tuzatish yozuvi bilan to‘g‘rilanadi
                            </li>
                        </ul>
                    </motion.div>
                    <Timeline visits={SAMPLE_VISITS} variant="public" />
                </div>
            </section>

            {/* CTA */}
            <section className="py-12 sm:py-16">
                <motion.div
                    {...reveal}
                    className="relative overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-600 to-emerald-800 px-6 py-10 text-white sm:px-10 sm:py-14"
                >
                    <div aria-hidden className="absolute -top-20 -right-20 size-72 rounded-full bg-white/10 blur-3xl" />
                    <h2 className="relative text-2xl font-semibold tracking-tight sm:text-3xl">Mashinangiz tarixini bugundan boshlang</h2>
                    <p className="relative mt-2 max-w-xl text-emerald-50/90">Ro‘yxatdan o‘tish bepul. VIN kiriting — tarix bo‘lsa, uni darhol ko‘rasiz.</p>
                    <div className="relative mt-6 flex flex-col gap-3 sm:flex-row">
                        <Link
                            href={garage}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-white px-6 font-medium text-emerald-800 hover:bg-emerald-50 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none"
                        >
                            Garajga kirish
                            <ArrowRight className="size-4" aria-hidden />
                        </Link>
                        <a
                            href={workshop}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl px-6 font-medium text-white ring-1 ring-white/40 hover:bg-white/10 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none"
                        >
                            Ustaxona sifatida kirish
                        </a>
                    </div>
                </motion.div>
                <Disclaimer className="mt-8" />
            </section>
        </PublicShell>
    );
}

function Feature({ icon, title, children, tone = 'default', reveal: animate }: { icon: ReactNode; title: string; children: ReactNode; tone?: 'default' | 'danger'; reveal?: boolean }) {
    const body = (
        <Card className="h-full p-5 transition-shadow hover:shadow-md sm:p-6">
            <div
                className={cn(
                    'grid size-11 place-items-center rounded-2xl [&>svg]:size-5',
                    tone === 'danger'
                        ? 'bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-400'
                        : 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400',
                )}
            >
                {icon}
            </div>
            <h3 className="mt-4 font-semibold">{title}</h3>
            <p className="mt-1.5 text-sm text-slate-600 dark:text-slate-400">{children}</p>
        </Card>
    );
    return animate ? <motion.div {...reveal}>{body}</motion.div> : body;
}

function Step({ n, icon, title, children }: { n: number; icon: ReactNode; title: string; children: ReactNode }) {
    return (
        <motion.li {...reveal} transition={{ ...reveal.transition, delay: (n - 1) * 0.06 }}>
            <Card className="h-full p-5 sm:p-6">
                <div className="flex items-center gap-3">
                    <span className="grid size-11 place-items-center rounded-2xl bg-emerald-600 text-white [&>svg]:size-5 dark:bg-emerald-500 dark:text-emerald-950">{icon}</span>
                    <span className="text-sm font-medium text-slate-500 tabular-nums dark:text-slate-400">0{n}</span>
                </div>
                <h3 className="mt-4 font-semibold">{title}</h3>
                <p className="mt-1.5 text-sm text-slate-600 dark:text-slate-400">{children}</p>
            </Card>
        </motion.li>
    );
}

function Level({ level, icon, title, children }: { level: 'high' | 'medium' | 'low'; icon: ReactNode; title: string; children: ReactNode }) {
    const s = TRUST_LEVEL_STYLE[level];
    return (
        <div className={cn('flex gap-4 rounded-2xl p-4 ring-1 ring-inset', s.bg, s.ring)}>
            <span className={cn('mt-0.5 shrink-0 [&>svg]:size-6', s.text)}>{icon}</span>
            <div>
                <p className={cn('font-semibold', s.text)}>{title}</p>
                <p className="mt-0.5 text-sm text-slate-600 dark:text-slate-400">{children}</p>
            </div>
        </div>
    );
}
