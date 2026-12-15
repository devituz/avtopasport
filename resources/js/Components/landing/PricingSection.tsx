import { motion } from 'motion/react';
import { Landmark, ShieldCheck, UserRound, Wrench } from 'lucide-react';
import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n';
import { formatSum } from '../format';
import { Card } from '../ui/Card';
import { reveal, sectionY } from './sample';

export interface Prices {
    bank_report: number;
    premium: number;
}

/**
 * Kim to'laydi: ustaxona va ega — bepul; bank / lizing / sug'urta — 1 VIN hisobot; xaridor — ixtiyoriy Premium.
 * Narxlar super admin «Narxlar» sahifasidan; 0 — «Bepul (pilot)».
 */
export function PricingSection({ prices, contact }: { prices: Prices; contact?: string | null }) {
    const { t } = useT();
    const price = (value: number) => (value > 0 ? formatSum(value) : t('Bepul (pilot)'));

    return (
        <section className={sectionY} aria-labelledby="pricing-title">
            <motion.div {...reveal} className="max-w-2xl">
                <p className="text-sm font-semibold text-emerald-700 dark:text-emerald-400">{t('Narxlar')}</p>
                <h2 id="pricing-title" className="mt-2 text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
                    {t('Ustaxona va egasi uchun — bepul. Tarixdan foyda ko‘radiganlar to‘laydi')}
                </h2>
            </motion.div>
            <div className="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Plan icon={<Wrench />} title={t('Ustaxona')} price={t('Bepul')} text={t('Har bir yozuv — bepul vitrina: mijoz tarixdan sizni topadi va qaytib keladi.')} />
                <Plan icon={<UserRound />} title={t('Mashina egasi')} price={t('Bepul')} text={t('Tarix, eslatmalar va xaridorga havola yoki QR.')} />
                <Plan
                    icon={<Landmark />}
                    title={t('Bank, lizing, sug‘urta')}
                    price={price(prices.bank_report)}
                    unit={prices.bank_report > 0 ? t('1 VIN — 1 hisobot') : undefined}
                    text={t('Garovdagi yoki sug‘urtalanadigan mashinaning tasdiqlangan taʼmir tarixi va probegi.')}
                    highlight
                    footer={contact ? t('Ulanish: :contact', { contact }) : undefined}
                    href="/hisobot"
                    cta={t('Hisobot so‘rash')}
                />
                <Plan icon={<ShieldCheck />} title={t('Xaridor — Premium')} price={price(prices.premium)} text={t('Ulashilgan havolani ochish — to‘lovdan keyin tarix belgilangan muddat ochiq.')} />
            </div>
        </section>
    );
}

function Plan({ icon, title, price, unit, text, highlight = false, footer, href, cta }: { icon: ReactNode; title: string; price: string; unit?: string; text: string; highlight?: boolean; footer?: string; href?: string; cta?: string }) {
    return (
        <motion.div {...reveal}>
            <Card className={highlight ? 'h-full p-5 ring-2 ring-emerald-500 sm:p-6' : 'h-full p-5 sm:p-6'}>
                <div className="flex items-center gap-2 text-emerald-700 dark:text-emerald-400 [&_svg]:size-5">
                    {icon}
                    <h3 className="font-semibold text-slate-900 dark:text-slate-50">{title}</h3>
                </div>
                <p className="mt-3 text-2xl font-semibold tabular-nums">{price}</p>
                {unit && <p className="text-xs text-slate-500 dark:text-slate-400">{unit}</p>}
                <p className="mt-2 text-sm text-slate-600 dark:text-slate-400">{text}</p>
                {href && cta && (
                    <a href={href} className="mt-4 inline-flex min-h-10 items-center rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                        {cta}
                    </a>
                )}
                {footer && <p className="mt-3 text-sm font-medium text-emerald-700 dark:text-emerald-400">{footer}</p>}
            </Card>
        </motion.div>
    );
}
