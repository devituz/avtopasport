import { Link } from '@inertiajs/react';
import { cn } from '@/Components/cn';
import { LogoMark } from '@/Components/Logo';
import { route } from '@/lib/route';

export function Brand({ className, href }: { className?: string; href?: string }) {
    return (
        <Link
            href={href ?? route('home')}
            className={cn(
                'inline-flex items-center gap-2 rounded-xl font-semibold tracking-tight text-slate-900 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:text-white',
                className,
            )}
        >
            <LogoMark className="size-9" />
            <span className="text-lg">
                Avto<span className="text-emerald-600 dark:text-emerald-400">Pasport</span>
            </span>
        </Link>
    );
}
