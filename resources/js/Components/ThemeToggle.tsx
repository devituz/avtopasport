import { Monitor, Moon, Sun } from 'lucide-react';
import { useEffect, useState } from 'react';
import { cn } from './cn';

type Theme = 'light' | 'dark' | 'system';
const KEY = 'theme';

function readTheme(): Theme {
    try {
        const v = window.localStorage.getItem(KEY);
        return v === 'light' || v === 'dark' ? v : 'system';
    } catch {
        return 'system';
    }
}

/** Mavzuni <html> ga qo'llaydi: `.dark` klassi + `data-theme`. app.css'da `@custom-variant dark` shu klassga qarashi kerak. */
export function applyTheme(theme: Theme): void {
    const dark = theme === 'dark' || (theme === 'system' && window.matchMedia?.('(prefers-color-scheme: dark)').matches);
    const root = document.documentElement;
    root.classList.toggle('dark', Boolean(dark));
    root.dataset.theme = dark ? 'dark' : 'light';
    root.style.colorScheme = dark ? 'dark' : 'light';
}

const ORDER: Theme[] = ['light', 'dark', 'system'];
const LABEL: Record<Theme, string> = { light: 'Yorug‘ rejim', dark: 'Qorong‘i rejim', system: 'Tizim rejimi' };

export function ThemeToggle({ className }: { className?: string }) {
    const [theme, setTheme] = useState<Theme>('system');

    useEffect(() => {
        const initial = readTheme();
        setTheme(initial);
        applyTheme(initial);
        const mq = window.matchMedia?.('(prefers-color-scheme: dark)');
        const onChange = () => readTheme() === 'system' && applyTheme('system');
        mq?.addEventListener?.('change', onChange);
        return () => mq?.removeEventListener?.('change', onChange);
    }, []);

    const next = ORDER[(ORDER.indexOf(theme) + 1) % ORDER.length];
    const Icon = theme === 'light' ? Sun : theme === 'dark' ? Moon : Monitor;

    return (
        <button
            type="button"
            onClick={() => {
                setTheme(next);
                try {
                    if (next === 'system') window.localStorage.removeItem(KEY);
                    else window.localStorage.setItem(KEY, next);
                } catch {
                    /* saqlab bo'lmasa ham ishlayveradi */
                }
                applyTheme(next);
            }}
            aria-label={`${LABEL[theme]}. ${LABEL[next]}ga o‘tish`}
            title={LABEL[theme]}
            className={cn(
                'grid size-11 place-items-center rounded-xl text-slate-600 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:text-slate-300 dark:hover:bg-slate-800',
                className,
            )}
        >
            <Icon className="size-5" aria-hidden />
        </button>
    );
}

export default ThemeToggle;
