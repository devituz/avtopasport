import { useCallback, useEffect, useState } from 'react';

export type ThemeChoice = 'light' | 'dark' | 'system';

function readStored(): ThemeChoice {
    try {
        const value = localStorage.getItem('theme');
        return value === 'light' || value === 'dark' ? value : 'system';
    } catch {
        return 'system';
    }
}

function systemDark(): boolean {
    return typeof window !== 'undefined' && window.matchMedia('(prefers-color-scheme: dark)').matches;
}

export function applyTheme(choice: ThemeChoice): void {
    const root = document.documentElement;
    const dark = choice === 'dark' || (choice === 'system' && systemDark());
    root.classList.toggle('dark', dark);
    if (choice === 'system') delete root.dataset.theme;
    else root.dataset.theme = choice;
}

/** Yorug'/qorong'i rejim: tanlov localStorage'da (try/catch bilan), "system" — brauzer sozlamasi. */
export function useTheme(): { theme: ThemeChoice; dark: boolean; toggle: () => void } {
    const [theme, setTheme] = useState<ThemeChoice>(() => (typeof window === 'undefined' ? 'system' : readStored()));
    const [dark, setDark] = useState<boolean>(() => typeof document !== 'undefined' && document.documentElement.classList.contains('dark'));

    useEffect(() => {
        applyTheme(theme);
        setDark(document.documentElement.classList.contains('dark'));
        if (theme !== 'system') return;
        const media = window.matchMedia('(prefers-color-scheme: dark)');
        const onChange = () => {
            applyTheme('system');
            setDark(media.matches);
        };
        media.addEventListener('change', onChange);
        return () => media.removeEventListener('change', onChange);
    }, [theme]);

    const toggle = useCallback(() => {
        const next: ThemeChoice = document.documentElement.classList.contains('dark') ? 'light' : 'dark';
        try {
            localStorage.setItem('theme', next);
        } catch {
            // saqlab bo'lmasa ham joriy sessiyada ishlaydi
        }
        setTheme(next);
    }, []);

    return { theme, dark, toggle };
}
