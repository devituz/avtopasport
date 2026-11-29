import { Link, usePage } from '@inertiajs/react';
import { LogIn, Car } from 'lucide-react';
import { MotionConfig } from 'motion/react';
import type { ReactNode } from 'react';
import { useT } from '@/lib/i18n';
import { cn } from './cn';
import { LocaleSwitcher } from './LocaleSwitcher';
import { Logo } from './Logo';
import { ThemeToggle } from './ThemeToggle';
import { Toaster } from 'sonner';
import { useIsDark } from '@/lib/theme';

type SharedAuth = { auth?: { user?: { name?: string } | null } };

/**
 * Ommaviy sahifalar qobig'i (landing, xaridor hisoboti, QR): shaffof blur sarlavha, kontent, footer.
 */
export function PublicShell({ children, actions, className, wide = false }: { children: ReactNode; actions?: ReactNode; className?: string; wide?: boolean }) {
    const props = usePage().props as SharedAuth;
    const user = props.auth?.user ?? null;
    const width = wide ? 'max-w-6xl' : 'max-w-3xl';
    const { t, locale } = useT();
    const dark = useIsDark();
    const home = locale === 'ru' ? '/ru' : '/';
    const accountLabel = user ? t('Garaj') : t('Kirish');

    return (
        <MotionConfig reducedMotion="user">
            <div className="flex min-h-dvh flex-col bg-slate-50 text-slate-900 antialiased print:min-h-0 print:bg-white dark:bg-slate-950 dark:text-slate-100">
                <a
                    href="#main"
                    className="sr-only z-50 rounded-xl bg-white px-4 py-2 focus:not-sr-only focus:fixed focus:top-3 focus:left-3 dark:bg-slate-900"
                >
                    {t('Asosiy mazmunga o‘tish')}
                </a>
                <header className="sticky top-0 z-40 border-b border-slate-200/60 bg-white/70 pt-[env(safe-area-inset-top)] backdrop-blur-xl print:hidden dark:border-slate-800/60 dark:bg-slate-950/70">
                    <div className={cn('mx-auto flex h-16 items-center justify-between gap-1 px-3 sm:gap-3 sm:px-6', width)}>
                        <Link href={home} className="min-w-0 shrink rounded-xl focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none" aria-label={t('AvtoPasport bosh sahifa')}>
                            {/* 360–379px: matn yashiriladi, til almashtirgich va tugmalar sig'sin. */}
                            <Logo className="max-[379px]:[&>span:last-child]:hidden" />
                        </Link>
                        <div className="flex shrink-0 items-center gap-0.5 sm:gap-1">
                            {actions}
                            <LocaleSwitcher />
                            <ThemeToggle />
                            <Link
                                href={user ? '/garage' : '/login'}
                                aria-label={accountLabel}
                                className="inline-flex min-h-11 min-w-11 items-center justify-center rounded-xl px-0 text-sm font-medium sm:px-3 text-slate-700 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:text-slate-300 dark:hover:bg-slate-800"
                            >
                                {user ? <Car className="size-5 sm:hidden" aria-hidden /> : <LogIn className="size-5 sm:hidden" aria-hidden />}
                                <span className="max-sm:sr-only">{accountLabel}</span>
                            </Link>
                        </div>
                    </div>
                </header>
                <main id="main" className={cn('mx-auto w-full flex-1 px-4 py-6 sm:px-6 sm:py-10 print:max-w-none print:px-0 print:py-0', width, className)}>
                    {children}
                </main>
                <footer className="border-t border-slate-200/70 pb-[env(safe-area-inset-bottom)] print:mt-6 print:break-inside-avoid dark:border-slate-800/70">
                    <div className={cn('mx-auto flex flex-col gap-2 px-4 py-6 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:text-slate-400', width)}>
                        <Logo className="text-sm [&_svg]:size-6" />
                        <p>
                            {t('Avtomobil xizmat tarixining raqamli pasporti')} · © {new Date().getFullYear()}
                        </p>
                    </div>
                </footer>
                <Toaster position="top-center" richColors closeButton theme={dark ? 'dark' : 'light'} />
            </div>
        </MotionConfig>
    );
}

export default PublicShell;
