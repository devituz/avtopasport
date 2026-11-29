import { Head, Link } from '@inertiajs/react';
import { motion } from 'motion/react';
import { Link2Off } from 'lucide-react';
import { PublicShell } from '../../Components/PublicShell';
import { buttonClass } from '../../Components/ui/Button';
import { useT } from '@/lib/i18n';

export default function ShareGone() {
    const { t } = useT();
    return (
        <PublicShell>
            <Head title={t('Havola faol emas')}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <motion.section
                initial={{ opacity: 0, y: 8 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.22 }}
                className="mx-auto flex max-w-md flex-col items-center py-12 text-center sm:py-20"
            >
                <div className="grid size-16 place-items-center rounded-3xl bg-slate-100 text-slate-500 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-400 dark:ring-slate-800">
                    <Link2Off className="size-7" aria-hidden />
                </div>
                <p className="mt-6 text-sm font-medium text-slate-500 tabular-nums dark:text-slate-400">410</p>
                <h1 className="mt-1 text-2xl font-semibold tracking-tight">{t('Havola endi faol emas')}</h1>
                <p className="mt-3 text-slate-600 dark:text-slate-400">
                    {t('Mashina egasi bu havolani bekor qilgan yoki uning muddati tugagan. Xizmat tarixini ko‘rish uchun egasidan yangi havola so‘rang.')}
                </p>
                <Link href="/" className={buttonClass('secondary', 'md', 'mt-8')}>
                    {t('AvtoPasport haqida')}
                </Link>
            </motion.section>
        </PublicShell>
    );
}
