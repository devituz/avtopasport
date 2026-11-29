import { Link } from '@inertiajs/react';
import { motion } from 'motion/react';
import { ArrowRight, Check } from 'lucide-react';
import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n';
import { cn } from '../cn';
import { Photo } from './Photo';
import { PHOTOS, type LandingPhoto } from './photos';
import { reveal, sectionY } from './sample';

const PHOTO_SIZES = '(min-width: 1152px) 600px, (min-width: 1024px) 52vw, 100vw';

/**
 * "Qanday ishlaydi" va "kimlar uchun" bitta hikoyada: bitta tarix — uch tomon.
 * Har qadam — haqiqiy surat, shu rol nima qiladi, va shu rol uchun harakat.
 */
export function HowItWorks({ garage, workshop, demo }: { garage: string; workshop: string; demo: string | null }) {
    const { t } = useT();
    return (
        <section className={cn(sectionY, 'scroll-mt-16')} aria-labelledby="how-title" id="qanday-ishlaydi">
            <motion.div {...reveal} className="max-w-2xl">
                <p className="text-sm font-semibold text-emerald-700 dark:text-emerald-400">{t('Qanday ishlaydi')}</p>
                <h2 id="how-title" className="mt-2 text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
                    {t('Bitta tarix, uch tomon')}
                </h2>
                <p className="mt-4 text-lg text-pretty text-slate-600 dark:text-slate-400">
                    {t('Ustaxona yozadi, ega ko‘radi va tasdiqlaydi, xaridor tekshiradi. Har kim faqat o‘ziga kerakli qismini ko‘radi.')}
                </p>
            </motion.div>

            <ol className="mt-10 space-y-14 sm:mt-12 sm:space-y-16 lg:space-y-20">
                <Step
                    n={1}
                    id="ustaxona"
                    role={t('Ustaxona')}
                    title={t('Usta ishni yozadi, admin tasdiqlaydi')}
                    photo={PHOTOS.workshopRecord}
                    inset={PHOTOS.mechanicEngine}
                    action={
                        <a href={workshop} className={actionClass}>
                            {t('Ustaxona sifatida ulanish')} <ArrowRight className="size-4" aria-hidden />
                        </a>
                    }
                >
                    <Point>{t('Mashinani VIN, davlat raqami yoki QR kod orqali topadi.')}</Point>
                    <Point>{t('Bajarilgan ishlar, almashtirilgan qismlar, probeg va dalil suratlari kiritiladi.')}</Point>
                    <Point>{t('Ustaxona admini tasdiqlagach yozuv o‘zgarmaydi. Xato faqat tuzatish yozuvi bilan to‘g‘rilanadi.')}</Point>
                </Step>

                <Step
                    n={2}
                    id="ega"
                    role={t('Mashina egasi')}
                    title={t('Ega tarixni ko‘radi va tasdiqlaydi')}
                    photo={PHOTOS.ownerPhone}
                    flip
                    action={
                        <Link href={garage} prefetch className={actionClass}>
                            {t('Garajga kirish')} <ArrowRight className="size-4" aria-hidden />
                        </Link>
                    }
                >
                    <Point>{t('Yangi tasdiqlangan yozuv haqida bildirishnoma keladi.')}</Point>
                    <Point>{t('Yozuvni “to‘g‘ri” deb tasdiqlaysiz yoki 30 kun ichida e’tiroz bildirasiz.')}</Point>
                    <Point>{t('Boshqa ustaga tarixni 6 xonali kod bilan 24 soatga ochasiz.')}</Point>
                </Step>

                <Step
                    n={3}
                    id="xaridor"
                    role={t('Xaridor')}
                    title={t('Xaridor havola orqali tekshiradi')}
                    photo={PHOTOS.buyerInspect}
                    action={
                        <a href={demo ?? '#namuna'} className={actionClass}>
                            {demo ? t('Namuna hisobotni ochish') : t('Namuna hisobotni ko‘rish')} <ArrowRight className="size-4" aria-hidden />
                        </a>
                    }
                >
                    <Point>{t('Ega 1, 3, 7 yoki 30 kunlik havola yoki QR kod yuboradi.')}</Point>
                    <Point>{t('Probeg grafigi, ishonch bali, ochiq nizolar — hammasi bir sahifada.')}</Point>
                    <Point>{t('Egasining ismi va telefoni ko‘rinmaydi, davlat raqami yashiriladi.')}</Point>
                </Step>
            </ol>
        </section>
    );
}

const actionClass =
    'mt-7 inline-flex min-h-11 items-center gap-2 rounded-xl font-semibold text-emerald-700 underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:text-emerald-400';

function Step({
    n,
    id,
    role,
    title,
    photo,
    inset,
    flip = false,
    action,
    children,
}: {
    n: number;
    id: string;
    role: string;
    title: string;
    photo: LandingPhoto;
    inset?: LandingPhoto;
    flip?: boolean;
    action: ReactNode;
    children: ReactNode;
}) {
    return (
        <li id={id} className="grid scroll-mt-20 items-center gap-8 lg:grid-cols-[1.1fr_1fr] lg:gap-16">
            <motion.div {...reveal} className={cn('relative', flip && 'lg:order-2')}>
                <Photo
                    photo={photo}
                    sizes={PHOTO_SIZES}
                    className="aspect-[4/3] overflow-hidden rounded-3xl bg-slate-200 ring-1 ring-slate-900/5 dark:bg-slate-800 dark:ring-white/10"
                />
                {inset && (
                    <Photo
                        photo={inset}
                        sizes="(min-width: 1024px) 240px, 40vw"
                        className="absolute -bottom-6 -left-2 hidden aspect-[4/3] w-[38%] overflow-hidden rounded-2xl bg-slate-800 shadow-xl ring-4 ring-slate-50 sm:block lg:-left-6 dark:ring-slate-950"
                    />
                )}
            </motion.div>
            <motion.div {...reveal} className={cn(flip && 'lg:order-1')}>
                <p className="flex items-center gap-3 text-sm font-semibold text-slate-500 dark:text-slate-400">
                    <span className="grid size-8 place-items-center rounded-full bg-emerald-600 text-sm text-white tabular-nums dark:bg-emerald-500 dark:text-emerald-950">
                        {n}
                    </span>
                    {role}
                </p>
                <h3 className="mt-4 text-2xl font-semibold tracking-tight text-balance sm:text-3xl">{title}</h3>
                <ul className="mt-5 space-y-3">{children}</ul>
                {action}
            </motion.div>
        </li>
    );
}

function Point({ children }: { children: ReactNode }) {
    return (
        <li className="flex gap-3 text-slate-600 dark:text-slate-400">
            <Check className="mt-0.5 size-5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden />
            <span>{children}</span>
        </li>
    );
}

export default HowItWorks;
