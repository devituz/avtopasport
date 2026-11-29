import { Link } from '@inertiajs/react';
import { cn } from '@/Components/cn';
import { LogoMark } from '@/Components/Logo';
import { route } from '@/lib/route';
import { useLocale } from '@/lib/i18n';

export function Brand({ className, href, textClassName }: { className?: string; href?: string; textClassName?: string }) {
    const { locale } = useLocale();
    return (
        <Link
            href={href ?? route(locale === 'ru' ? 'home.ru' : 'home')}
            className={cn(
                'inline-flex items-center gap-2 rounded-xl font-semibold tracking-tight text-slate-900 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:text-white',
                className,
            )}
        >
            <LogoMark className="size-9" />
            <span className={cn('text-lg', textClassName)}>
                Avto<span className="text-emerald-600 dark:text-emerald-400">Pasport</span>
            </span>
        </Link>
    );
}
