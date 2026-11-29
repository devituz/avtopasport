import { motion } from 'motion/react';
import { FileWarning, Gauge, MessageCircleWarning, TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n';
import { formatKm } from '../format';
import { Photo } from './Photo';
import { PHOTOS } from './photos';
import { reveal, sectionY } from './sample';

/** Ishlatilgan mashina bozoridagi muammo: odometr surati + uchta aniq muammo + platformaning javobi. */
export function ProblemSection() {
    const { t } = useT();
    return (
        <section className={sectionY} aria-labelledby="problem-title">
            <div className="grid items-center gap-10 lg:grid-cols-2 lg:gap-16">
                <motion.figure {...reveal} className="relative">
                    <Photo
                        photo={PHOTOS.odometer}
                        sizes="(min-width: 1152px) 552px, (min-width: 1024px) 48vw, 100vw"
                        className="aspect-[4/3] overflow-hidden rounded-3xl bg-slate-900 ring-1 ring-slate-900/5 dark:ring-white/10"
                        imgClassName="object-[40%_center]"
                    />
                    {/* Namuna: probeg kamaygan yozuv qanday belgilanadi */}
                    <figcaption className="mt-3 rounded-2xl bg-white p-3 text-sm shadow-sm ring-1 ring-slate-200/80 sm:absolute sm:bottom-5 sm:left-5 sm:mt-0 sm:max-w-xs sm:bg-white/95 sm:shadow-lg sm:ring-slate-900/5 sm:backdrop-blur dark:bg-slate-900 dark:ring-slate-800 sm:dark:bg-slate-900/95 sm:dark:ring-white/10">
                        <p className="flex items-center gap-1.5 font-semibold text-rose-700 dark:text-rose-300">
                            <TriangleAlert className="size-4" aria-hidden /> {t('Probeg anomaliyasi')}
                        </p>
                        <p className="mt-1 text-slate-600 tabular-nums dark:text-slate-300">
                            {formatKm(61_200)} → {formatKm(58_300)}. {t('Yangi yozuv oldingisidan kam — qizil belgi bilan ko‘rsatiladi.')}
                        </p>
                        <p className="mt-1 text-xs text-slate-400">{t('Namuna')}</p>
                    </figcaption>
                </motion.figure>

                <motion.div {...reveal}>
                    <p className="text-sm font-semibold text-rose-600 dark:text-rose-400">{t('Muammo')}</p>
                    <h2 id="problem-title" className="mt-2 text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
                        {t('Ishlatilgan mashina sotib olayotganda tarixni bilmaysiz')}
                    </h2>
                    <p className="mt-4 text-lg text-pretty text-slate-600 dark:text-slate-400">
                        {t('Sotuvchi mashinani biladi, xaridor esa faqat ko‘rib turganini. Halol ega mashinasini arzon sotadi, xaridor tavakkal qiladi.')}
                    </p>
                    <ul className="mt-8 space-y-5">
                        <Problem icon={<Gauge />} title={t('Probeg buraladi')}>
                            {t('Odometr ko‘rsatkichini tekshirishning oddiy yo‘li yo‘q. Qog‘oz servis daftarchasiga istalgan raqamni yozish mumkin.')}
                        </Problem>
                        <Problem icon={<FileWarning />} title={t('Tarix tarqoq')}>
                            {t('Ta’mirlar turli ustaxonalarda bo‘ladi, cheklar yo‘qoladi. Yangi egaga hech narsa yetib bormaydi.')}
                        </Problem>
                        <Problem icon={<MessageCircleWarning />} title={t('Faqat so‘z qoladi')}>
                            {t('“Urilmagan, moyi vaqtida almashgan” — buni na isbotlab, na rad etib bo‘ladi.')}
                        </Problem>
                    </ul>
                </motion.div>
            </div>
        </section>
    );
}

function Problem({ icon, title, children }: { icon: ReactNode; title: string; children: ReactNode }) {
    return (
        <li className="flex gap-4">
            <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-rose-50 text-rose-600 ring-1 ring-rose-600/10 [&>svg]:size-5 dark:bg-rose-500/10 dark:text-rose-400 dark:ring-rose-400/20">
                {icon}
            </span>
            <div>
                <h3 className="font-semibold">{title}</h3>
                <p className="mt-1 text-slate-600 dark:text-slate-400">{children}</p>
            </div>
        </li>
    );
}

export default ProblemSection;
