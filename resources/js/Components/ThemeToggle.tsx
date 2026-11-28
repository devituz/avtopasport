import { Moon, Sun } from 'lucide-react';
import { useTheme } from '@/lib/theme';
import { cn } from './cn';

/**
 * Yagona mavzu almashtirgich (ommaviy sahifalar, kabinet va kirish sahifalari — hammasi shuni ishlatadi).
 * Ikonka JORIY holatni ko'rsatadi: yorug'da quyosh, qorong'ida oy. Bosilganda qarama-qarshisiga o'tadi.
 * Tanlov saqlanmagan bo'lsa brauzer/tizim sozlamasi amal qiladi (lib/theme).
 */
export function ThemeToggle({ className }: { className?: string }) {
    const { dark, toggle } = useTheme();
    const current = dark ? 'Qorong‘i rejim' : 'Yorug‘ rejim';
    const next = dark ? 'Yorug‘ rejimga o‘tish' : 'Qorong‘i rejimga o‘tish';

    return (
        <button
            type="button"
            onClick={toggle}
            data-theme-toggle
            aria-label={`${current}. ${next}`}
            title={next}
            className={cn(
                'grid size-11 place-items-center rounded-xl text-slate-600 transition-colors hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:text-slate-300 dark:hover:bg-slate-800',
                className,
            )}
        >
            {dark ? <Moon className="size-5" aria-hidden /> : <Sun className="size-5" aria-hidden />}
        </button>
    );
}

export default ThemeToggle;
