import { useId, useLayoutEffect, useRef, type ComponentProps } from 'react';
import { applyPhoneEdit, formatPhoneLocal, PHONE_PREFIX, phoneToE164, phoneValueLocalDigits } from '../../lib/phone';
import { cn } from '../cn';

type PhoneInputProps = Omit<ComponentProps<'input'>, 'value' | 'onChange' | 'type' | 'inputMode'> & {
    label?: string;
    error?: string;
    hint?: string;
    /** Istalgan ko'rinishdagi raqam ("+998901234567", "+998 90 123 45 67", "901234567"). */
    value: string;
    /** "+998901234567" ko'rinishida (bo'sh bo'lsa — ''). */
    onChange: (value: string) => void;
};

/**
 * O'zbekiston telefon raqami: "+998" o'zgarmas prefiks, maydonda faqat 9 ta mahalliy raqam ("90 123 45 67").
 * To'liq raqam yozilsa yoki paste qilinsa ("+998900000030") — mamlakat kodi olib tashlanadi; kursor sakramaydi.
 */
export function PhoneInput({ label, error, hint, value, onChange, className, id, ...rest }: PhoneInputProps) {
    const autoId = useId();
    const inputId = id ?? autoId;
    const ref = useRef<HTMLInputElement>(null);
    const pendingCaret = useRef<number | null>(null);
    const localDigits = phoneValueLocalDigits(value);
    const formatted = formatPhoneLocal(localDigits);
    const describedBy = error ? `${inputId}-error` : hint ? `${inputId}-hint` : undefined;

    // Formatlashdan keyin kursorni "oldidagi raqamlar soni" bo'yicha joyiga qaytaramiz.
    useLayoutEffect(() => {
        const el = ref.current;
        const caret = pendingCaret.current;
        pendingCaret.current = null;
        if (el && caret !== null && document.activeElement === el) {
            try {
                el.setSelectionRange(caret, caret);
            } catch {
                /* ba'zi brauzerlarda type="tel" uchun qo'llab-quvvatlanmasligi mumkin */
            }
        }
    });

    return (
        <div className="space-y-1.5">
            {label && (
                <label htmlFor={inputId} className="block text-sm font-medium text-slate-700 dark:text-slate-300">
                    {label}
                </label>
            )}
            <div
                className={cn(
                    'flex min-h-11 w-full items-center rounded-xl bg-white ring-1 transition focus-within:ring-2 dark:bg-slate-900',
                    error ? 'ring-rose-500 focus-within:ring-rose-500 dark:ring-rose-500' : 'ring-slate-300 focus-within:ring-emerald-500 dark:ring-slate-700',
                )}
                onClick={() => ref.current?.focus()}
            >
                <span
                    aria-hidden
                    className="pl-3.5 font-mono text-base tracking-wide text-slate-500 tabular-nums select-none sm:text-sm dark:text-slate-400"
                >
                    {PHONE_PREFIX}
                </span>
                <input
                    ref={ref}
                    id={inputId}
                    type="tel"
                    inputMode="tel"
                    autoComplete="tel-national"
                    placeholder="90 123 45 67"
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy}
                    value={formatted}
                    onChange={(e) => {
                        const el = e.target;
                        const next = applyPhoneEdit(el.value, el.selectionStart, localDigits, (e.nativeEvent as InputEvent).inputType);
                        // DOM'ni darhol formatlangan qiymatga keltiramiz: raqamlar o'zgarmagan bo'lsa ham (harf, faqat bo'sh joy)
                        // React qayta chizmaydi va kursor oxiriga sakrardi. Qiymat o'zgarsa — layout effect yana joylaydi.
                        if (el.value !== next.formatted) el.value = next.formatted;
                        try {
                            el.setSelectionRange(next.caret, next.caret);
                        } catch {
                            /* ba'zi brauzerlarda type="tel" uchun qo'llab-quvvatlanmasligi mumkin */
                        }
                        pendingCaret.current = next.caret;
                        onChange(phoneToE164(next.digits));
                    }}
                    className={cn(
                        'block min-h-11 w-full min-w-0 flex-1 rounded-r-xl bg-transparent pr-3.5 pl-2 font-mono text-base tracking-wide text-slate-900 tabular-nums outline-none placeholder:text-slate-400 sm:text-sm dark:text-slate-100',
                        className,
                    )}
                    {...rest}
                />
            </div>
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
}
