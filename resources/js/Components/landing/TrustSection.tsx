import { motion } from 'motion/react';
import { BadgeCheck, EyeOff, History, KeyRound, Lock, ShieldAlert, ShieldCheck, ShieldHalf, Timer } from 'lucide-react';
import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n';
import { cn } from '../cn';
import { Timeline } from '../Timeline';
import { TRUST_FACTORS, TRUST_LEVEL_STYLE } from '../trust';
import { Card } from '../ui/Card';
import { Photo } from './Photo';
import { PHOTOS } from './photos';
import { reveal, sampleVisits, sectionY } from './sample';

/** Ishonch: ball qanday hisoblanadi, maxfiylik (ruxsat kodi), xaridor ko'radigan namuna timeline. */
export function TrustSection() {
    const { t } = useT();
    return (
        <>
            {/* Ishonch bali */}
            <section className={sectionY} aria-labelledby="trust-title">
                <div className="grid grid-cols-1 gap-10 lg:grid-cols-2 lg:gap-16 [&>*]:min-w-0">
                    <motion.div {...reveal}>
                        <p className="text-sm font-semibold text-emerald-700 dark:text-emerald-400">{t('Ishonch bali')}</p>
                        <h2 id="trust-title" className="mt-2 text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
                            {t('Qaysi yozuvga ishonish mumkinligini bir qarashda ko‘rasiz')}
                        </h2>
                        <p className="mt-4 text-lg text-pretty text-slate-600 dark:text-slate-400">
                            {t('Har bir tashrif rangli belgi bilan chiqadi. Yozuvlarni bittalab tahlil qilish shart emas — rang qayerga e’tibor berishni aytadi. Ball qanday yig‘ilgani ham yashirilmaydi.')}
                        </p>
                        <div className="mt-8 space-y-3">
                            <Level
                                level="high"
                                icon={<ShieldCheck />}
                                title={t('Yashil · 70 va undan yuqori')}
                                meaning={t('Bu yozuvga tayanish mumkin: tasdiqlarning ko‘pi joyida, probeg va nizo bo‘yicha savol yo‘q.')}
                            >
                                {t('Tasdiqlangan ustaxona, mustaqil tasdiq, dalillar va egasining roziligi bor.')}
                            </Level>
                            <Level
                                level="medium"
                                icon={<ShieldHalf />}
                                title={t('Sariq · 40–69')}
                                meaning={t('Yozuv bor, lekin aniqlashtiring: sotuvchidan chek yoki ustaxonaning o‘zidan so‘rang.')}
                            >
                                {t('Yozuv bor, lekin ba’zi tasdiqlar yoki dalillar yetishmaydi.')}
                            </Level>
                            <Level
                                level="low"
                                icon={<ShieldAlert />}
                                title={t('Qizil · 40 dan past')}
                                meaning={t('Shoshilmang: mashinani mustaqil ustaga ko‘rsating va sotuvchidan izoh so‘rang.')}
                            >
                                {t('Probeg anomaliyasi, ochiq nizo yoki bloklangan ustaxona bo‘lsa, yozuv har doim qizil.')}
                            </Level>
                        </div>
                    </motion.div>
                    <motion.div {...reveal} className="lg:pt-10">
                        <Card className="p-5 sm:p-6">
                            <h3 className="font-semibold">{t('Ball qanday hisoblanadi')}</h3>
                            <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                {t('Har tasdiqlangan tashrifga avtomatik 0–100 ball. Hisob ochiq — har yozuvda nima yetishmagani ko‘rsatiladi.')}
                            </p>
                            <ul className="mt-4 divide-y divide-slate-100 dark:divide-slate-800">
                                {TRUST_FACTORS.map((f) => (
                                    <li key={f.label} className="flex items-center justify-between gap-4 py-3 text-sm">
                                        <span className="inline-flex items-center gap-2 text-slate-700 dark:text-slate-300">
                                            <BadgeCheck className="size-4 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden />
                                            {t(f.label)}
                                        </span>
                                        <span className="font-semibold text-emerald-700 tabular-nums dark:text-emerald-300">+{f.points}</span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    </motion.div>
                </div>
            </section>

            {/* Maxfiylik: ustaga ruxsat */}
            <section className={sectionY} aria-labelledby="privacy-title">
                <div className="grid grid-cols-1 items-center gap-10 lg:grid-cols-[1fr_1.1fr] lg:gap-16 [&>*]:min-w-0">
                    <motion.div {...reveal} className="lg:order-2">
                        <div className="relative">
                            <Photo
                                photo={PHOTOS.ownerWorkshop}
                                sizes="(min-width: 1152px) 600px, (min-width: 1024px) 52vw, 100vw"
                                className="aspect-[4/3] overflow-hidden rounded-3xl bg-slate-200 ring-1 ring-slate-900/5 dark:bg-slate-800 dark:ring-white/10"
                                imgClassName="object-[center_30%]"
                            />
                            {/* Ruxsat kodi — garajdagi haqiqiy UI'ning namunasi */}
                            <div className="mt-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/80 sm:absolute sm:right-5 sm:bottom-5 sm:mt-0 sm:w-80 sm:bg-white/95 sm:shadow-xl sm:ring-slate-900/5 sm:backdrop-blur dark:bg-slate-900 dark:ring-slate-800 sm:dark:bg-slate-900/95 sm:dark:ring-white/10">
                                <p className="flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
                                    <KeyRound className="size-3.5" aria-hidden /> {t('Ustaga ruxsat kodi · namuna')}
                                </p>
                                <p className="mt-2 flex justify-between font-mono text-2xl font-semibold tracking-normal tabular-nums" aria-label={t('Kod: :code', { code: '4 8 1 2 0 7' })}>
                                    {['4', '8', '1', '2', '0', '7'].map((d, i) => (
                                        <span key={i} className="grid h-11 w-9 place-items-center rounded-lg bg-slate-100 dark:bg-slate-800">
                                            {d}
                                        </span>
                                    ))}
                                </p>
                                <p className="mt-2 flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400">
                                    <Timer className="size-3.5" aria-hidden /> {t('Kod 10 daqiqa, ruxsat 24 soat amal qiladi')}
                                </p>
                            </div>
                        </div>
                    </motion.div>
                    <motion.div {...reveal} className="lg:order-1">
                        <p className="text-sm font-semibold text-emerald-700 dark:text-emerald-400">{t('Maxfiylik')}</p>
                        <h2 id="privacy-title" className="mt-2 text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
                            {t('Tarixni kim ko‘rishini siz hal qilasiz')}
                        </h2>
                        <p className="mt-4 text-lg text-pretty text-slate-600 dark:text-slate-400">
                            {t('Usta mashinani topganda faqat marka, model va yilini ko‘radi. Boshqa ustaxonalardagi tarix siz bergan kod bilan ochiladi.')}
                        </p>
                        <ul className="mt-8 space-y-4 text-slate-700 dark:text-slate-300">
                            <Fact icon={<KeyRound />}>{t('Ruxsat — 6 xonali kod yoki QR orqali, faqat bitta ustaxonaga va 24 soatga.')}</Fact>
                            <Fact icon={<EyeOff />}>{t('Xaridor havolasida egasining ismi va telefoni yo‘q, davlat raqami yashirilgan.')}</Fact>
                            <Fact icon={<Lock />}>{t('Havolani istalgan vaqtda bekor qilasiz — u darhol ishlamay qoladi.')}</Fact>
                        </ul>
                    </motion.div>
                </div>
            </section>

            {/* Namuna timeline */}
            <section className={cn('scroll-mt-20', sectionY)} aria-labelledby="sample-title" id="namuna">
                <div className="grid grid-cols-1 gap-10 lg:grid-cols-[1fr_1.3fr] lg:gap-16 [&>*]:min-w-0">
                    <motion.div {...reveal}>
                        <p className="text-sm font-semibold text-emerald-700 dark:text-emerald-400">{t('Namuna hisobot')}</p>
                        <h2 id="sample-title" className="mt-2 text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
                            {t('Xaridor nimani ko‘radi')}
                        </h2>
                        <p className="mt-4 text-lg text-pretty text-slate-600 dark:text-slate-400">
                            {t('Har tashrif: qaysi ustaxona, qaysi usta, qachon bajarilgan va qachon kiritilgan. Kartani bosing — ishlar va ball tushuntirishi ochiladi.')}
                        </p>
                        <ul className="mt-8 space-y-4 text-slate-700 dark:text-slate-300">
                            <Fact icon={<History />}>{t('Kelib chiqishi ko‘rinadi: ustaxona, usta, sanalar.')}</Fact>
                            <Fact icon={<Lock />}>{t('Xatolar o‘chirilmaydi — faqat tuzatish yozuvi bilan to‘g‘rilanadi.')}</Fact>
                        </ul>
                    </motion.div>
                    <Timeline visits={sampleVisits(t)} variant="public" />
                </div>
            </section>
        </>
    );
}

function Level({
    level,
    icon,
    title,
    meaning,
    children,
}: {
    level: 'high' | 'medium' | 'low';
    icon: ReactNode;
    title: string;
    meaning: string;
    children: ReactNode;
}) {
    const { t } = useT();
    const s = TRUST_LEVEL_STYLE[level];
    return (
        <div className={cn('flex gap-4 rounded-2xl p-4 ring-1 ring-inset', s.bg, s.ring)}>
            <span className={cn('mt-0.5 shrink-0 [&>svg]:size-6', s.text)}>{icon}</span>
            <div>
                <p className={cn('font-semibold', s.text)}>{title}</p>
                <p className="mt-0.5 text-sm text-slate-600 dark:text-slate-400">{children}</p>
                <p className="mt-2 text-sm font-medium text-slate-800 dark:text-slate-200">
                    <span className={cn('font-semibold', s.text)}>{t('Siz uchun:')} </span>
                    {meaning}
                </p>
            </div>
        </div>
    );
}

function Fact({ icon, children }: { icon: ReactNode; children: ReactNode }) {
    return (
        <li className="flex gap-3">
            <span className="mt-0.5 shrink-0 text-emerald-600 [&>svg]:size-5 dark:text-emerald-400">{icon}</span>
            <span>{children}</span>
        </li>
    );
}

export default TrustSection;
