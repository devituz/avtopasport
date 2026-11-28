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

/** <html> dagi `.dark` klassini kuzatadi — sahifadagi barcha almashtirgichlar va Toaster bir xil holatni ko'radi. */
export function useIsDark(): boolean {
    const [dark, setDark] = useState<boolean>(() => typeof document !== 'undefined' && document.documentElement.classList.contains('dark'));

    useEffect(() => {
        const root = document.documentElement;
        const sync = () => setDark(root.classList.contains('dark'));
        sync();
        const observer = new MutationObserver(sync);
        observer.observe(root, { attributes: true, attributeFilter: ['class'] });
        return () => observer.disconnect();
    }, []);

    return dark;
}

/**
 * Chop etishda har doim yorug' rejim (oq fon, qora matn): chop oldidan `.dark` olib tashlanadi, keyin qaytariladi.
 * Bir marta, ilova ishga tushganda chaqiriladi.
 */
export function installPrintTheme(): void {
    if (typeof window === 'undefined') return;
    let wasDark = false;
    window.addEventListener('beforeprint', () => {
        const root = document.documentElement;
        wasDark = root.classList.contains('dark');
        if (wasDark) root.classList.remove('dark');
    });
    window.addEventListener('afterprint', () => {
        if (wasDark) document.documentElement.classList.add('dark');
        wasDark = false;
        document.documentElement.classList.remove('print-solo');
    });
}

/** Faqat `[data-print-solo]` elementini chop etadi (masalan, QR kod). */
export function printSolo(): void {
    document.documentElement.classList.add('print-solo');
    window.print();
}

/** Yorug'/qorong'i rejim: tanlov localStorage'da (try/catch bilan), "system" — brauzer sozlamasi. */
export function useTheme(): { theme: ThemeChoice; dark: boolean; toggle: () => void } {
    const [theme, setTheme] = useState<ThemeChoice>(() => (typeof window === 'undefined' ? 'system' : readStored()));
    const dark = useIsDark();

    useEffect(() => {
        applyTheme(theme);
        if (theme !== 'system') return;
        const media = window.matchMedia('(prefers-color-scheme: dark)');
        const onChange = () => {
            // Boshqa almashtirgich qo'lda tanlov saqlagan bo'lsa — tizim o'zgarishi uni bosib ketmasin.
            if (readStored() === 'system') applyTheme('system');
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
