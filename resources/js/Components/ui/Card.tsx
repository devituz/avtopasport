import type { ComponentProps } from 'react';
import { cn } from '../cn';

export function Card({ className, ...rest }: ComponentProps<'div'>) {
    return (
        <div
            className={cn(
                'rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/80 dark:bg-slate-900 dark:ring-slate-800',
                className,
            )}
            {...rest}
        />
    );
}
