import type { ComponentProps } from 'react';
import { cn } from '../cn';

export function Skeleton({ className, ...rest }: ComponentProps<'div'>) {
    return <div aria-hidden className={cn('animate-pulse rounded-xl bg-slate-200/70 dark:bg-slate-800', className)} {...rest} />;
}
