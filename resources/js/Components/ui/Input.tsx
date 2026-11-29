import { forwardRef, useId, type ComponentProps } from 'react';
import { cn } from '../cn';

type InputProps = ComponentProps<'input'> & { label?: string; error?: string; hint?: string };

export const Input = forwardRef<HTMLInputElement, InputProps>(function Input({ label, error, hint, className, id, ...rest }, ref) {
    const autoId = useId();
    const inputId = id ?? autoId;
    const describedBy = error ? `${inputId}-error` : hint ? `${inputId}-hint` : undefined;

    return (
        <div className="space-y-1.5">
            {label && (
                <label htmlFor={inputId} className="block text-sm font-medium text-slate-700 dark:text-slate-300">
                    {label}
                </label>
            )}
            <input
                ref={ref}
                id={inputId}
                aria-invalid={error ? true : undefined}
                aria-describedby={describedBy}
                className={cn(
                    'block min-h-11 w-full rounded-xl bg-white px-3.5 text-base text-slate-900 ring-1 outline-none transition placeholder:text-slate-400',
                    'focus:ring-2 dark:bg-slate-900 dark:text-slate-100 sm:text-sm',
                    // cn = oddiy clsx (tailwind-merge yo'q): ziddiyatli ring ranglari ikkalasi qolmasin — shartli.
                    error ? 'ring-rose-500 focus:ring-rose-500 dark:ring-rose-500' : 'ring-slate-300 focus:ring-emerald-500 dark:ring-slate-700',
                    className,
                )}
                {...rest}
            />
            {error ? (
                <p id={`${inputId}-error`} className="text-sm text-rose-600 dark:text-rose-400">
                    {error}
                </p>
            ) : hint ? (
                <p id={`${inputId}-hint`} className="text-xs text-slate-500 dark:text-slate-400">
                    {hint}
                </p>
            ) : null}
        </div>
    );
});
