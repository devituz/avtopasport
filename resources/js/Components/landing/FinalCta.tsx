import { Link } from '@inertiajs/react';
import { motion } from 'motion/react';
import { ArrowRight, FileSearch, Store } from 'lucide-react';
import { useT } from '@/lib/i18n';
import { Disclaimer } from '../Disclaimer';
import { Photo } from './Photo';
import { PHOTOS } from './photos';
import { reveal } from './sample';

/** Yakuniy chaqiriq (Toshkent ko'chasi fonda) + halollik ogohlantirishi. Suratlar mualliflari: public/images/landing/CREDITS.md. */
export function FinalCta({ garage, workshop, demo }: { garage: string; workshop: string; demo: string | null }) {
    const { t } = useT();
    return (
        <>
            <section className="bleed relative isolate mt-6 overflow-hidden sm:mt-10 bg-slate-950 text-white" aria-labelledby="cta-title">
                <Photo photo={PHOTOS.street} sizes="100vw" className="absolute inset-0 -z-20" imgClassName="object-[center_62%]" />
                <div aria-hidden className="absolute inset-0 -z-10 bg-gradient-to-b from-slate-950/85 via-slate-950/70 to-slate-950/60 sm:bg-gradient-to-r sm:from-slate-950/90 sm:via-slate-950/65 sm:to-slate-950/5" />
                <motion.div {...reveal} className="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-24">
                    <h2 id="cta-title" className="max-w-2xl text-3xl font-semibold tracking-tight text-balance sm:text-5xl">
                        {t('Mashinangiz tarixini bugundan yig‘ing')}
                    </h2>
                    <p className="mt-4 max-w-xl text-lg text-pretty text-slate-200">
                        {t('VIN kiriting. Ustaxona avval qayd etgan tarix bo‘lsa, uni o‘zingizga biriktirasiz — keyingi har bir xizmat shu pasportga yoziladi.')}
                    </p>
                    <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                        <Link
                            href={garage}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-white px-6 font-medium text-emerald-900 hover:bg-emerald-50 focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-emerald-900 focus-visible:outline-none"
                        >
                            {t('Garajga kirish')}
                            <ArrowRight className="size-4" aria-hidden />
                        </Link>
                        <a
                            href={workshop}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-white/5 px-6 font-medium text-white ring-1 ring-white/40 backdrop-blur-sm hover:bg-white/15 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none"
                        >
                            <Store className="size-5" aria-hidden />
                            {t('Ustaxona sifatida ulanish')}
                        </a>
                    </div>
                    {demo && (
                        <a
                            href={demo}
                            className="mt-5 inline-flex min-h-11 items-center gap-2 rounded-lg font-medium text-emerald-200 underline-offset-4 hover:text-white hover:underline focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none"
                        >
                            <FileSearch className="size-5 shrink-0" aria-hidden />
                            <span>
                                {t('Avval namuna hisobotni ko‘ring')}<span className="hidden sm:inline"> — {t('ro‘yxatdan o‘tish shart emas')}</span>
                            </span>
                            <ArrowRight className="size-4 shrink-0" aria-hidden />
                        </a>
                    )}
                </motion.div>
            </section>

            <div className="pt-8 pb-0 sm:pt-10">
                <Disclaimer />
            </div>
        </>
    );
}

export default FinalCta;
