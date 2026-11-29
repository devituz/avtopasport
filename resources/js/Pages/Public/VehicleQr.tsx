import { Head, Link } from '@inertiajs/react';
import { motion } from 'motion/react';
import { ArrowRight, Car, Link as LinkIcon, ShieldCheck } from 'lucide-react';
import { PublicShell } from '../../Components/PublicShell';
import { buttonClass } from '../../Components/ui/Button';
import { Card } from '../../Components/ui/Card';
import { useT } from '@/lib/i18n';

interface Props {
    vehicle: { public_id: string; brand: string; model: string; year: number | null };
    owner_url: string | null;
}

export default function VehicleQr({ vehicle, owner_url }: Props) {
    const { t } = useT();
    const title = `${vehicle.brand} ${vehicle.model}`;

    return (
        <PublicShell>
            <Head title={title}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <motion.div initial={{ opacity: 0, y: 8 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.22 }} className="mx-auto max-w-md py-6 sm:py-12">
                <Card className="overflow-hidden">
                    <div className="relative bg-gradient-to-br from-emerald-500 to-emerald-700 px-6 py-8 text-white">
                        <div className="absolute -top-10 -right-10 size-40 rounded-full bg-white/10 blur-2xl" aria-hidden />
                        <div className="grid size-12 place-items-center rounded-2xl bg-white/15 ring-1 ring-white/25">
                            <Car className="size-6" aria-hidden />
                        </div>
                        <p className="mt-5 text-sm font-medium text-emerald-50/90">{t('AvtoPasport’da ro‘yxatdan o‘tgan')}</p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">{title}</h1>
                        {vehicle.year && <p className="mt-0.5 text-emerald-50/90 tabular-nums">{vehicle.year}</p>}
                    </div>
                    <div className="space-y-4 p-6">
                        <p className="flex gap-3 text-slate-700 dark:text-slate-300">
                            <ShieldCheck className="mt-0.5 size-5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden />
                            {t('Bu mashinaning ustaxonalarda qayd etilgan xizmat tarixi bor. Maxfiylik uchun QR kod tarixni o‘zi ochmaydi.')}
                        </p>
                        <p className="flex gap-3 text-slate-700 dark:text-slate-300">
                            <LinkIcon className="mt-0.5 size-5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden />
                            {t('Tarixni ko‘rish uchun mashina egasidan ulashish havolasini so‘rang.')}
                        </p>
                        {owner_url ? (
                            <Link href={owner_url} className={buttonClass('primary', 'lg', 'w-full')}>
                                {t('Mashinamni ochish')}
                                <ArrowRight className="size-4" aria-hidden />
                            </Link>
                        ) : (
                            <Link href="/" className={buttonClass('secondary', 'lg', 'w-full')}>
                                {t('AvtoPasport qanday ishlaydi')}
                            </Link>
                        )}
                    </div>
                </Card>
            </motion.div>
        </PublicShell>
    );
}
