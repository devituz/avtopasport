import { Car, Search, Store } from 'lucide-react';
import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n';

/** Hero ostidagi tezkor yo'nalish: har rol "Qanday ishlaydi"dagi o'z qadamiga o'tadi. */
export function AudienceNav() {
    const { t } = useT();
    return (
        <nav aria-label={t('Kimlar uchun')} className="flex flex-wrap items-center gap-2 pt-6 sm:pt-8">
            <span className="w-full text-sm text-slate-500 sm:mr-1 sm:w-auto dark:text-slate-400">{t('Siz kimsiz?')}</span>
            <Chip href="#ega" icon={<Car />}>
                {t('Mashina egasi')}
            </Chip>
            <Chip href="#ustaxona" icon={<Store />}>
                {t('Ustaxona')}
            </Chip>
            <Chip href="#xaridor" icon={<Search />}>
                {t('Xaridor')}
            </Chip>
        </nav>
    );
}

function Chip({ href, icon, children }: { href: string; icon: ReactNode; children: ReactNode }) {
    return (
        <a
            href={href}
            className="inline-flex min-h-11 items-center gap-2 rounded-full bg-white px-4 max-sm:[&>svg]:hidden text-sm font-medium text-slate-700 ring-1 ring-slate-200 transition-colors hover:bg-emerald-50 hover:text-emerald-800 hover:ring-emerald-600/30 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:bg-slate-900 dark:text-slate-300 dark:ring-slate-800 dark:hover:bg-emerald-500/10 dark:hover:text-emerald-300 [&>svg]:size-4 [&>svg]:text-emerald-600 dark:[&>svg]:text-emerald-400"
        >
            {icon}
            {children}
        </a>
    );
}

export default AudienceNav;
