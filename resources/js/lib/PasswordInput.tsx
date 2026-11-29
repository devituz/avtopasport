import { Eye, EyeOff } from 'lucide-react';
import { useId, useState, type ComponentProps } from 'react';
import { cn } from '@/Components/cn';
import { useT } from '@/lib/i18n';

/** Parol maydoni: ko'rsatish/yashirish tugmasi bilan. */
export function PasswordInput({ label, error, hint, className, ...rest }: ComponentProps<'input'> & { label: string; error?: string; hint?: string }) {
    const id = useId();
    const [visible, setVisible] = useState(false);
    const { t } = useT();

    return (
        <div className="space-y-1.5">
            <label htmlFor={id} className="block text-sm font-medium text-slate-700 dark:text-slate-300">
                {label}
            </label>
            <div className="relative">
                <input
                    id={id}
                    type={visible ? 'text' : 'password'}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${id}-error` : hint ? `${id}-hint` : undefined}
                    className={cn(
                        'block min-h-11 w-full rounded-xl bg-white pr-12 pl-3.5 text-base text-slate-900 ring-1 outline-none transition placeholder:text-slate-400',
                        'focus:ring-2 sm:text-sm dark:bg-slate-900 dark:text-slate-100',
                        error ? 'ring-rose-500 focus:ring-rose-500 dark:ring-rose-500' : 'ring-slate-300 focus:ring-emerald-500 dark:ring-slate-700',
                        className,
                    )}
                    {...rest}
                />
                <button
                    type="button"
                    onClick={() => setVisible((v) => !v)}
                    aria-label={visible ? t('Parolni yashirish') : t("Parolni ko'rsatish")}
                    className="absolute inset-y-0 right-0 grid w-11 place-items-center rounded-r-xl text-slate-500 dark:text-slate-400 hover:text-slate-800 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:hover:text-slate-200"
                >
                    {visible ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                </button>
            </div>
            {error ? (
                <p id={`${id}-error`} className="text-sm text-rose-600 dark:text-rose-400">
                    {error}
                </p>
            ) : hint ? (
                <p id={`${id}-hint`} className="text-xs text-slate-500 dark:text-slate-400">
                    {hint}
                </p>
            ) : null}
        </div>
    );
}
