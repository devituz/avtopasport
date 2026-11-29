import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n';

/** Landing oxiridagi tezkor havolalar (umumiy footer PublicShell'da: logo va © yil). */
export function LandingLinks({ garage, workshop, login, demo }: { garage: string; workshop: string; login: string; demo: string | null }) {
    const { t } = useT();
    return (
        <nav aria-label={t('Tezkor havolalar')} className="mt-10 border-t border-slate-200/70 py-5 dark:border-slate-800/70">
            <ul className="-mx-3 flex flex-wrap gap-x-1 gap-y-1 text-sm">
                <Item>
                    <Link href={login} className={linkClass}>
                        {t('Kirish')}
                    </Link>
                </Item>
                <Item>
                    <Link href={garage} className={linkClass}>
                        {t('Garaj')}
                    </Link>
                </Item>
                <Item>
                    <a href={workshop} className={linkClass}>
                        {t('Ustaxona sifatida ulanish')}
                    </a>
                </Item>
                {demo && (
                    <Item>
                        <a href={demo} className={linkClass}>
                            {t('Namuna hisobot')}
                        </a>
                    </Item>
                )}
                <Item>
                    <a href="#qanday-ishlaydi" className={linkClass}>
                        {t('Qanday ishlaydi')}
                    </a>
                </Item>
            </ul>
        </nav>
    );
}

const linkClass =
    'inline-flex min-h-11 items-center rounded-lg px-3 font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white';

function Item({ children }: { children: ReactNode }) {
    return <li>{children}</li>;
}

export default LandingLinks;
