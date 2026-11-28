import { Moon, Sun } from 'lucide-react';
import { cn } from '@/Components/cn';
import { useTheme } from '@/lib/theme';

export function ThemeToggle({ className }: { className?: string }) {
    const { dark, toggle } = useTheme();

    return (
        <button
            type="button"
            onClick={toggle}
            aria-label={dark ? "Yorug' rejimga o'tish" : "Qorong'i rejimga o'tish"}
            title={dark ? "Yorug' rejim" : "Qorong'i rejim"}
            className={cn(
                'grid size-11 place-items-center rounded-xl text-slate-600 transition-colors hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:text-slate-300 dark:hover:bg-slate-800',
                className,
            )}
        >
            {dark ? <Sun className="size-5" /> : <Moon className="size-5" />}
        </button>
    );
}
