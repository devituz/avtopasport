import { Info } from 'lucide-react';
import { useT } from '@/lib/i18n';
import { cn } from './cn';

/** TZ 1.2.6 — halollik: platforma "to'liq tarix"ni kafolatlamaydi. */
export function Disclaimer({ className }: { className?: string }) {
    const { t } = useT();
    return (
        <aside
            role="note"
            className={cn(
                'flex gap-3 rounded-2xl bg-slate-50 p-4 text-sm text-slate-600 ring-1 ring-slate-200 dark:bg-slate-900/60 dark:text-slate-400 dark:ring-slate-800',
                className,
            )}
        >
            <Info className="mt-0.5 size-5 shrink-0 text-slate-400" aria-hidden />
            <div className="space-y-1">
                <p className="font-medium text-slate-800 dark:text-slate-200">{t('Platformada qayd etilgan tarix')}</p>
                <p>
                    {t(
                        'Bu hisobotda faqat AvtoPasport platformasida ustaxonalar tomonidan qayd etilgan yozuvlar ko‘rsatilgan. Platforma mashinaning to‘liq tarixini kafolatlamaydi: boshqa joyda bajarilgan ishlar bu yerda bo‘lmasligi mumkin. Xarid qilishdan oldin mashinani mustaqil ko‘rikdan o‘tkazing.',
                    )}
                </p>
            </div>
        </aside>
    );
}

export default Disclaimer;
