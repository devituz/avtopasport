import { cn } from './cn';

/** Faqat belgi (qalqon + spidometr + tasdiq). Manba: docs/brand/mark.svg */
export function LogoMark({ className }: { className?: string }) {
    return (
        <svg viewBox="0 0 512 512" className={cn('size-8 shrink-0', className)} aria-hidden>
            {/* Qalqon + spidometr + tasdiq: ishonch, probeg, tekshirilgan tarix. Manba: docs/brand/mark.svg */}
            <path d="M256 34c58 34 122 52 178 58 13 1 22 12 22 25v128c0 118-80 200-188 240a36 36 0 0 1-24 0C136 445 56 363 56 245V117c0-13 9-24 22-25 56-6 120-24 178-58z" className="fill-white dark:fill-slate-900" stroke="#059669" strokeWidth="30" strokeLinejoin="round"/>
            <path d="M124.8 269.4A138 138 0 0 1 387.2 269.4" fill="none" stroke="#059669" strokeWidth="30" strokeLinecap="round"/>
            <g fill="none" stroke="#059669" strokeWidth="22" strokeLinecap="round"><path d="M181.5 269.0L162.5 258.0"/><path d="M213.0 237.5L202.0 218.5"/><path d="M256.0 226.0L256.0 204.0"/><path d="M299.0 237.5L310.0 218.5"/><path d="M330.5 269.0L349.5 258.0"/></g>
            <path d="M190 318l52 50 104-122" fill="none" className="stroke-slate-900 dark:stroke-white" strokeWidth="40" strokeLinecap="round" strokeLinejoin="round"/>
        </svg>
    );
}

export function Logo({ className, withText = true }: { className?: string; withText?: boolean }) {
    return (
        <span className={cn('inline-flex items-center gap-2 font-semibold tracking-tight text-slate-900 dark:text-white', className)}>
            <LogoMark />
            {withText && <span className="text-lg">AvtoPasport</span>}
        </span>
    );
}

export default Logo;
