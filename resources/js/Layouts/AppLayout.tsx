import { Head, Link, router, usePage } from '@inertiajs/react';
import { Car, LayoutDashboard, LogOut, Moon, Plus, Sun, UserRound, Wrench } from 'lucide-react';
import { motion, MotionConfig, useReducedMotion } from 'motion/react';
import { useState, type ReactNode } from 'react';
import { Toaster } from 'sonner';
import { cn } from '@/Components/cn';
import { Sheet } from '@/Components/ui';
import { formatPhone } from '@/lib/phone';
import { isCurrentRoute, route } from '@/lib/route';
import { useIsDark, useTheme } from '@/lib/theme';
import { useFlashToasts } from '@/lib/useFlashToasts';
import { Brand } from './Brand';
import { ThemeToggle } from '@/Components/ThemeToggle';
import { NotificationBell } from '@/Components/NotificationBell';
import { LocaleSwitcher } from '@/Components/LocaleSwitcher';
import { tk, useT } from '@/lib/i18n';

const ROLE_LABEL: Record<string, string> = {
    admin: tk('Ustaxona admini'),
    mechanic: tk('Usta'),
    user: tk('Foydalanuvchi'),
    moderator: tk('Moderator'),
    super_admin: tk('Super admin'),
};

export default function AppLayout({ title, children, header }: { title: string; children: ReactNode; header?: ReactNode }) {
    useFlashToasts();
    const { t } = useT();
    const reduce = useReducedMotion();
    const { auth, pendingTransfers } = usePage().props;
    const user = auth.user;
    const [profileOpen, setProfileOpen] = useState(false);
    const dark = useIsDark();

    const garageActive = isCurrentRoute('garage') || isCurrentRoute('vehicles.show');
    const createActive = isCurrentRoute('vehicles.create');

    return (
        <MotionConfig reducedMotion="user">
        <div className="min-h-dvh pb-[calc(5rem+env(safe-area-inset-bottom))] md:pb-10 print:pb-0">
            <Head title={title} />

            <header className="sticky top-0 z-40 border-b print:hidden border-slate-200/70 bg-white/75 pt-[env(safe-area-inset-top)] backdrop-blur-xl dark:border-slate-800/70 dark:bg-slate-950/70">
                <div className="mx-auto flex h-16 max-w-5xl items-center justify-between gap-2 px-4 max-[359px]:px-3">
                    {/* Tor ekranda (<400px) logo matni yashiriladi — til almashtirgich va tugmalar sig'sin. */}
                    <Brand href={route('garage')} className="min-w-0" textClassName="max-[399px]:sr-only" />

                    <nav aria-label={t('Asosiy menyu')} className="hidden items-center gap-1 md:flex">
                        <NavLink href={route('garage')} active={garageActive} icon={<Car className="size-4" />}>
                            {t('Garaj')}
                            {pendingTransfers > 0 && <CountBadge value={pendingTransfers} />}
                        </NavLink>
                        <NavLink href={route('vehicles.create')} active={createActive} icon={<Plus className="size-4" />}>
                            {t('Mashina qo‘shish')}
                        </NavLink>
                    </nav>

                    <div className="flex shrink-0 items-center gap-1">
                        {user && <NotificationBell />}
                        <LocaleSwitcher />
                        <ThemeToggle className="hidden md:grid" />
                        <button
                            type="button"
                            onClick={() => setProfileOpen(true)}
                            className="hidden min-h-11 items-center gap-2 rounded-xl px-2 text-sm font-medium text-slate-700 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none md:inline-flex dark:text-slate-200 dark:hover:bg-slate-800"
                            aria-haspopup="dialog"
                        >
                            <Avatar name={user?.name ?? ''} />
                            <span className="max-w-40 truncate">{user?.name}</span>
                        </button>
                        <ThemeToggle className="md:hidden" />
                    </div>
                </div>
            </header>

            {header}

            <motion.main
                key={title}
                initial={reduce ? false : { opacity: 0, y: 8 }}
                animate={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.2, ease: 'easeOut' }}
                className="mx-auto w-full max-w-5xl px-4 py-6 sm:py-8"
            >
                {children}
            </motion.main>

            {/* Mobil pastki tab bar */}
            <nav
                aria-label={t('Pastki menyu')}
                className="fixed inset-x-0 bottom-0 z-40 border-t border-slate-200/70 bg-white/85 pb-[env(safe-area-inset-bottom)] backdrop-blur-xl md:hidden print:hidden dark:border-slate-800/70 dark:bg-slate-950/85"
            >
                <div className="mx-auto grid h-16 max-w-md grid-cols-3">
                    <TabLink href={route('garage')} active={garageActive} label={t('Garaj')} icon={<Car className="size-5" />} badge={pendingTransfers} />
                    <TabLink href={route('vehicles.create')} active={createActive} label={t('Qo‘shish')} icon={<Plus className="size-5" />} primary />
                    <button
                        type="button"
                        onClick={() => setProfileOpen(true)}
                        className="flex flex-col items-center justify-center gap-0.5 text-xs font-medium text-slate-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-inset dark:text-slate-400"
                        aria-haspopup="dialog"
                    >
                        <UserRound className="size-5" />
                        {t('Profil')}
                    </button>
                </div>
            </nav>

            <ProfileSheet open={profileOpen} onClose={() => setProfileOpen(false)} />
            <Toaster position="top-center" richColors closeButton theme={dark ? 'dark' : 'light'} />
        </div>
        </MotionConfig>
    );
}

function ProfileSheet({ open, onClose }: { open: boolean; onClose: () => void }) {
    const { auth } = usePage().props;
    const user = auth.user;
    const { dark, toggle } = useTheme();
    const { t } = useT();
    const [loggingOut, setLoggingOut] = useState(false);

    if (!user) return null;

    const isModerator = user.platform_role === 'moderator' || user.platform_role === 'super_admin';

    return (
        <Sheet open={open} onClose={onClose} title={t('Profil')}>
            <div className="flex items-center gap-3">
                <Avatar name={user.name} large />
                <div className="min-w-0">
                    <div className="truncate font-semibold text-slate-900 dark:text-white">{user.name}</div>
                    <div className="font-mono text-sm tracking-wide text-slate-500 tabular-nums dark:text-slate-400">{formatPhone(user.phone)}</div>
                    {user.platform_role !== 'user' && (
                        <div className="mt-1 text-xs font-medium text-emerald-700 dark:text-emerald-400">{t(ROLE_LABEL[user.platform_role] ?? user.platform_role)}</div>
                    )}
                </div>
            </div>

            {(user.workshops.length > 0 || isModerator) && (
                <div className="mt-5 space-y-2">
                    <div className="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">{t('Panellar')}</div>
                    {user.workshops.map((w) => (
                        <a key={w.slug} href={`/workshop/${w.slug}`} className={panelLinkClass}>
                            <span className="grid size-9 place-items-center rounded-lg bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">
                                <Wrench className="size-4" />
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block truncate font-medium">{w.name}</span>
                                <span className="block text-xs text-slate-500 dark:text-slate-400">{t(ROLE_LABEL[w.role] ?? w.role)}</span>
                            </span>
                        </a>
                    ))}
                    {isModerator && (
                        <a href="/admin" className={panelLinkClass}>
                            <span className="grid size-9 place-items-center rounded-lg bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300">
                                <LayoutDashboard className="size-4" />
                            </span>
                            <span className="flex-1 font-medium">{t('Admin panel')}</span>
                        </a>
                    )}
                </div>
            )}

            <div className="mt-5 space-y-2">
                <div className="flex min-h-12 items-center justify-between gap-3 rounded-xl px-3 py-1 text-sm ring-1 ring-slate-200 dark:ring-slate-800">
                    <span className="font-medium text-slate-800 dark:text-slate-100">{t('Interfeys tili')}</span>
                    <LocaleSwitcher />
                </div>
                <button type="button" onClick={toggle} className={panelLinkClass}>
                    <span className="grid size-9 place-items-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        {dark ? <Sun className="size-4" /> : <Moon className="size-4" />}
                    </span>
                    <span className="flex-1 text-left font-medium">{dark ? t('Yorug‘ rejim') : t('Qorong‘i rejim')}</span>
                </button>
                <button
                    type="button"
                    disabled={loggingOut}
                    onClick={() =>
                        router.post(route('logout'), {}, { onStart: () => setLoggingOut(true), onFinish: () => setLoggingOut(false) })
                    }
                    className={cn(panelLinkClass, 'text-rose-700 dark:text-rose-400')}
                >
                    <span className="grid size-9 place-items-center rounded-lg bg-rose-50 dark:bg-rose-500/10">
                        <LogOut className="size-4" />
                    </span>
                    <span className="flex-1 text-left font-medium">{loggingOut ? t('Chiqilmoqda…') : t('Chiqish')}</span>
                </button>
            </div>
        </Sheet>
    );
}

const panelLinkClass =
    'flex min-h-12 w-full items-center gap-3 rounded-xl px-3 py-2 text-sm text-slate-800 ring-1 ring-slate-200 transition hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none disabled:opacity-60 dark:text-slate-100 dark:ring-slate-800 dark:hover:bg-slate-800/60';

function NavLink({ href, active, icon, children }: { href: string; active: boolean; icon: ReactNode; children: ReactNode }) {
    return (
        <Link
            href={href}
            prefetch
            aria-current={active ? 'page' : undefined}
            className={cn(
                'inline-flex min-h-11 items-center gap-2 rounded-xl px-3 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none',
                active
                    ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white',
            )}
        >
            {icon}
            {children}
        </Link>
    );
}

function TabLink({
    href,
    active,
    label,
    icon,
    badge = 0,
    primary = false,
}: {
    href: string;
    active: boolean;
    label: string;
    icon: ReactNode;
    badge?: number;
    primary?: boolean;
}) {
    return (
        <Link
            href={href}
            prefetch
            aria-current={active ? 'page' : undefined}
            className={cn(
                'relative flex flex-col items-center justify-center gap-0.5 text-xs font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-inset',
                active ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-500 dark:text-slate-400',
            )}
        >
            <span
                className={cn(
                    'relative grid place-items-center',
                    primary && 'size-9 rounded-xl bg-emerald-600 text-white shadow-sm shadow-emerald-600/30 dark:bg-emerald-500 dark:text-emerald-950',
                )}
            >
                {icon}
                {badge > 0 && (
                    <span className="absolute -top-1.5 -right-2.5">
                        <CountBadge value={badge} />
                    </span>
                )}
            </span>
            {label}
        </Link>
    );
}

function CountBadge({ value }: { value: number }) {
    return (
        <span className="inline-grid min-w-5 place-items-center rounded-full bg-amber-500 px-1.5 text-[11px] leading-5 font-semibold text-white tabular-nums">
            {value > 9 ? '9+' : value}
        </span>
    );
}

function Avatar({ name, large = false }: { name: string; large?: boolean }) {
    const initials = name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase())
        .join('');

    return (
        <span
            aria-hidden
            className={cn(
                'grid shrink-0 place-items-center rounded-full bg-gradient-to-br from-emerald-400 to-emerald-700 font-semibold text-white',
                large ? 'size-12 text-base' : 'size-8 text-xs',
            )}
        >
            {initials || '?'}
        </span>
    );
}
