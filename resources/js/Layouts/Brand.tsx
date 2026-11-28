import { Link } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { cn } from '@/Components/cn';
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
            <span className="grid size-9 place-items-center rounded-xl bg-gradient-to-br from-emerald-500 to-emerald-700 text-white shadow-sm shadow-emerald-600/30">
                <ShieldCheck className="size-5" aria-hidden />
            </span>
            <span className="text-lg">
                Avto<span className="text-emerald-600 dark:text-emerald-400">Pasport</span>
            </span>
        </Link>
    );
}
