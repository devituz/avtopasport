import { useId } from 'react';
import { cn } from './cn';

export function Logo({ className, withText = true }: { className?: string; withText?: boolean }) {
    const gid = `ap-logo-${useId().replace(/:/g, '')}`;
    return (
        <span className={cn('inline-flex items-center gap-2 font-semibold tracking-tight text-slate-900 dark:text-white', className)}>
            <svg viewBox="0 0 32 32" className="size-8" aria-hidden>
                <defs>
                    <linearGradient id={gid} x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0" stopColor="#34d399" />
                        <stop offset="1" stopColor="#059669" />
                    </linearGradient>
                </defs>
                <rect width="32" height="32" rx="9" fill={`url(#${gid})`} />
                <path d="M16 6.5 8.5 9.5v6.2c0 4.6 3.2 8.4 7.5 9.8 4.3-1.4 7.5-5.2 7.5-9.8V9.5L16 6.5Z" fill="#fff" fillOpacity=".95" />
                <path d="m12.3 16.2 2.6 2.6 4.9-5.2" fill="none" stroke="#059669" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" />
            </svg>
            {withText && <span className="text-lg">AvtoPasport</span>}
        </span>
    );
}

export default Logo;
