import { Head } from '@inertiajs/react';
import { motion, MotionConfig, useReducedMotion } from 'motion/react';
import type { ReactNode } from 'react';
import { Toaster } from 'sonner';
import { useIsDark } from '@/lib/theme';
import { useFlashToasts } from '@/lib/useFlashToasts';
import { Brand } from './Brand';
import { ThemeToggle } from '@/Components/ThemeToggle';
import { LocaleSwitcher } from '@/Components/LocaleSwitcher';

export default function GuestLayout({
    title,
    heading,
    subheading,
    children,
    footer,
}: {
    title: string;
    heading: string;
    subheading?: ReactNode;
    children: ReactNode;
    footer?: ReactNode;
}) {
    useFlashToasts();
    const reduce = useReducedMotion();
    const dark = useIsDark();

    return (
        <MotionConfig reducedMotion="user">
        <div className="relative isolate flex min-h-dvh flex-col overflow-hidden px-4 pt-[max(1rem,env(safe-area-inset-top))] pb-[max(1.5rem,env(safe-area-inset-bottom))]">
            <Head title={title} />
            <div
                aria-hidden
                className="pointer-events-none absolute inset-x-0 -top-40 -z-10 h-96 bg-[radial-gradient(ellipse_at_top,rgba(16,185,129,0.25),transparent_65%)] blur-2xl dark:bg-[radial-gradient(ellipse_at_top,rgba(16,185,129,0.18),transparent_65%)]"
            />
            <header className="mx-auto flex w-full max-w-md items-center justify-between py-2">
                <Brand />
                <div className="flex items-center gap-1">
                    <LocaleSwitcher />
                    <ThemeToggle />
                </div>
            </header>

            <main className="mx-auto flex w-full max-w-md flex-1 flex-col justify-center py-8">
                <motion.div
                    initial={reduce ? false : { opacity: 0, y: 8 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: 0.22, ease: 'easeOut' }}
                >
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900 sm:text-3xl dark:text-white">{heading}</h1>
                    {subheading && <p className="mt-2 text-sm text-slate-600 dark:text-slate-400">{subheading}</p>}
                    <div className="mt-6 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200/80 sm:p-6 dark:bg-slate-900 dark:ring-slate-800">
                        {children}
                    </div>
                    {footer && <div className="mt-6 text-center text-sm text-slate-600 dark:text-slate-400">{footer}</div>}
                </motion.div>
            </main>
            <Toaster position="top-center" richColors closeButton theme={dark ? 'dark' : 'light'} />
        </div>
        </MotionConfig>
    );
}
