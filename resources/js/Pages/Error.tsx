import { Head, Link } from '@inertiajs/react';
import { Ban, Clock, Compass, RefreshCw, ServerCrash, Wrench, type LucideIcon } from 'lucide-react';
import { motion } from 'motion/react';
import { PublicShell } from '@/Components/PublicShell';
import { buttonClass } from '@/Components/ui/Button';
import { tk, useLocale, useT } from '@/lib/i18n';

interface Props {
    status: number;
    /** Sessiya bor va foydalanuvchi kirgan — "Garajga qaytish" ko'rsatiladi. */
    authenticated?: boolean;
    /** 429 uchun: "22 daqiqadan" kabi tayyor matn. */
    retryAfter?: string | null;
}

const PAGES: Record<number, { icon: LucideIcon; title: string; text: string }> = {
    403: {
        icon: Ban,
        title: tk('Bu sahifaga ruxsat yo‘q'),
        text: tk('Bu sahifani ko‘rish uchun sizda ruxsat yo‘q. Agar boshqa akkaunt bilan kirgan bo‘lsangiz, to‘g‘ri akkauntga o‘ting.'),
    },
    404: {
        icon: Compass,
        title: tk('Sahifa topilmadi'),
        text: tk('Manzil noto‘g‘ri yozilgan yoki sahifa ko‘chirilgan bo‘lishi mumkin. Havolani tekshirib, qaytadan urinib ko‘ring.'),
    },
    419: {
        icon: RefreshCw,
        title: tk('Sahifa eskirdi'),
        text: tk('Sahifa uzoq vaqt ochiq turgani uchun xavfsizlik kaliti eskirdi. Sahifani yangilab, amalni qaytadan bajaring.'),
    },
    429: {
        icon: Clock,
        title: tk('Juda ko‘p urinish'),
        text: tk('Qisqa vaqt ichida juda ko‘p so‘rov yuborildi. Birozdan keyin qayta urinib ko‘ring.'),
    },
    500: {
        icon: ServerCrash,
        title: tk('Serverda xatolik yuz berdi'),
        text: tk('Kutilmagan xatolik. Biz bundan xabardormiz — birozdan keyin qayta urinib ko‘ring.'),
    },
    503: {
        icon: Wrench,
        title: tk('Texnik ishlar olib borilmoqda'),
        text: tk('Xizmat vaqtincha ishlamayapti. Tez orada qaytamiz — birozdan keyin sahifani yangilang.'),
    },
};

/**
 * Yagona xato sahifasi (403, 404, 419, 429, 500, 503). Server: App\Support\ErrorPage.
 * Umumiy (shared) proplarga tayanmaydi — sessiyasiz so'rovda (masalan 503) ham chiqadi.
 */
export default function ErrorPage({ status, authenticated = false, retryAfter = null }: Props) {
    const { t } = useT();
    const { locale } = useLocale();
    const home = locale === 'ru' ? '/ru' : '/';
    const page = PAGES[status] ?? PAGES[500];
    const Icon = page.icon;
    const text = status === 429 && retryAfter ? t('Qisqa vaqt ichida juda ko‘p so‘rov yuborildi. :time keyin qayta urinib ko‘ring.', { time: retryAfter }) : t(page.text);
    const canRetry = status === 419 || status === 429 || status === 500 || status === 503;

    return (
        <PublicShell>
            <Head title={`${t(page.title)} · ${status}`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <motion.section
                data-error-page={status}
                initial={{ opacity: 0, y: 8 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.22 }}
                className="mx-auto flex max-w-md flex-col items-center py-12 text-center sm:py-20"
            >
                <div className="grid size-16 place-items-center rounded-3xl bg-slate-100 text-slate-500 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-400 dark:ring-slate-800">
                    <Icon className="size-7" aria-hidden />
                </div>
                <p className="mt-6 text-sm font-medium text-slate-500 tabular-nums dark:text-slate-400">{status}</p>
                <h1 className="mt-1 text-2xl font-semibold tracking-tight">{t(page.title)}</h1>
                <p className="mt-3 text-slate-600 dark:text-slate-400">{text}</p>
                <div className="mt-8 flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
                    {authenticated ? (
                        <Link href="/garage" className={buttonClass('primary', 'md')}>
                            {t('Garajga qaytish')}
                        </Link>
                    ) : (
                        <Link href={home} className={buttonClass('primary', 'md')}>
                            {t('Bosh sahifa')}
                        </Link>
                    )}
                    {canRetry ? (
                        <button type="button" onClick={() => window.location.reload()} className={buttonClass('secondary', 'md')}>
                            {t('Sahifani yangilash')}
                        </button>
                    ) : (
                        authenticated && (
                            <Link href={home} className={buttonClass('secondary', 'md')}>
                                {t('Bosh sahifa')}
                            </Link>
                        )
                    )}
                </div>
            </motion.section>
        </PublicShell>
    );
}
