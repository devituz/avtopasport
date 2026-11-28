import type { ReactNode } from 'react';
import { cn } from '../cn';

export function Stat({
    label,
    value,
    icon,
    hint,
    tone = 'default',
    className,
}: {
    label: string;
    value: ReactNode;
    icon?: ReactNode;
    hint?: ReactNode;
    tone?: 'default' | 'danger' | 'success';
    className?: string;
}) {
    return (
        <div
            className={cn(
                'rounded-2xl bg-white p-4 ring-1 ring-slate-200/80 dark:bg-slate-900 dark:ring-slate-800',
                tone === 'danger' && 'bg-rose-50/60 ring-rose-200 dark:bg-rose-500/5 dark:ring-rose-500/30',
                className,
            )}
        >
            <div className="flex items-center gap-2 text-xs font-medium text-slate-500 dark:text-slate-400">
                {icon && <span className="[&>svg]:size-4">{icon}</span>}
                {label}
            </div>
            <div
                className={cn(
                    'mt-1.5 text-xl font-semibold tabular-nums text-slate-900 dark:text-slate-50 sm:text-2xl',
                    tone === 'danger' && 'text-rose-700 dark:text-rose-300',
                    tone === 'success' && 'text-emerald-700 dark:text-emerald-300',
                )}
            >
                {value}
            </div>
            {hint && <div className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{hint}</div>}
        </div>
    );
}
