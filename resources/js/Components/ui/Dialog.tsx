import { motion } from 'motion/react';
import { X } from 'lucide-react';
import { useEffect, useId, useRef, useState, type ReactNode } from 'react';
import { cn } from '../cn';
import { useT } from '@/lib/i18n';

/** Yopilish animatsiyasi davomiyligi (ms) — shundan keyin oyna DOM'dan olib tashlanadi. */
const EXIT_MS = 200;

/**
 * Modal oyna. `variant="sheet"` — mobilda pastdan chiqadigan panel, desktopda markazda.
 *
 * Yopilish animatsiya kadrlariga (requestAnimationFrame) ham, oyna fokusiga ham bog'liq EMAS: `open=false` bo'lishi
 * bilan oyna bosishlarni to'smaydi (pointer-events-none, aria-hidden), DOM'dan esa taymer bilan olinadi. Ilgari
 * AnimatePresence `exit` animatsiyasi tugashini kutardi — brauzer oynasi fokusda/ko'rinishda bo'lmasa (fon tab,
 * headless) kadrlar to'xtab, yopilgan oyna sahifa ustida qolib ketardi.
 */
export function Dialog({
    open,
    onClose,
    title,
    description,
    children,
    footer,
    variant = 'dialog',
    className,
}: {
    open: boolean;
    onClose: () => void;
    title: string;
    description?: ReactNode;
    children?: ReactNode;
    footer?: ReactNode;
    variant?: 'dialog' | 'sheet';
    className?: string;
}) {
    const titleId = useId();
    const { t } = useT();
    const panelRef = useRef<HTMLDivElement>(null);
    // onClose ko'pincha inline funksiya (har renderda yangi). Effekt unga bog'lansa, oyna ichidagi har bir
    // holat o'zgarishida (masalan har bosilgan klavishda) fokus maydondan panelga qaytib ketadi — natijada
    // yozish uziladi va Enter formani yubormaydi. Shuning uchun oxirgi onClose ref'da saqlanadi.
    const onCloseRef = useRef(onClose);
    useEffect(() => {
        onCloseRef.current = onClose;
    });

    useEffect(() => {
        if (!open) return;
        const previous = document.activeElement as HTMLElement | null;
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') onCloseRef.current();
        };
        document.addEventListener('keydown', onKey);
        const overflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        panelRef.current?.focus();
        return () => {
            document.removeEventListener('keydown', onKey);
            document.body.style.overflow = overflow;
            previous?.focus?.();
        };
    }, [open]);

    // Yopilgandan keyin EXIT_MS davomida DOM'da qoladi (chiqish animatsiyasi uchun), so'ng taymer bilan olinadi.
    // `open` o'zgarishi render paytida ushlanadi — yopilgan zahoti bir kadrga ham DOM'dan chiqib qaytmasin.
    const [prevOpen, setPrevOpen] = useState(open);
    const [lingering, setLingering] = useState(false);
    if (prevOpen !== open) {
        setPrevOpen(open);
        setLingering(!open);
    }

    useEffect(() => {
        if (!lingering) return;
        const timer = window.setTimeout(() => setLingering(false), EXIT_MS);
        return () => window.clearTimeout(timer);
    }, [lingering]);

    const sheet = variant === 'sheet';
    const hidden = sheet ? { y: 40, opacity: 0 } : { scale: 0.97, opacity: 0 };
    const shown = sheet ? { y: 0, opacity: 1 } : { scale: 1, opacity: 1 };

    return (
        <>
            {(open || lingering) && (
                <div
                    data-dialog-state={open ? 'open' : 'closing'}
                    aria-hidden={open ? undefined : true}
                    className={cn(
                        'fixed inset-0 z-50 flex justify-center',
                        sheet ? 'items-end sm:items-center' : 'items-center p-4',
                        !open && 'pointer-events-none',
                    )}
                >
                    <motion.div
                        className="absolute inset-0 bg-slate-950/50 backdrop-blur-sm"
                        initial={{ opacity: 0 }}
                        animate={{ opacity: open ? 1 : 0 }}
                        transition={{ duration: 0.15 }}
                        onClick={onClose}
                    />
                    <motion.div
                        ref={panelRef}
                        role={open ? 'dialog' : undefined}
                        aria-modal={open ? 'true' : undefined}
                        aria-labelledby={titleId}
                        tabIndex={-1}
                        initial={hidden}
                        animate={open ? shown : hidden}
                        transition={{ duration: 0.2, ease: 'easeOut' }}
                        className={cn(
                            'relative w-full max-w-lg bg-white shadow-xl ring-1 ring-slate-200 outline-none dark:bg-slate-900 dark:ring-slate-800',
                            sheet
                                ? 'max-h-[90dvh] overflow-y-auto rounded-t-3xl pb-[max(1.25rem,env(safe-area-inset-bottom))] sm:rounded-2xl'
                                : 'max-h-[90dvh] overflow-y-auto rounded-2xl',
                            className,
                        )}
                    >
                        {sheet && <div className="mx-auto mt-2.5 h-1.5 w-10 rounded-full bg-slate-300 sm:hidden dark:bg-slate-700" />}
                        <div className="flex items-start justify-between gap-4 px-5 pt-5">
                            <div>
                                <h2 id={titleId} className="text-lg font-semibold text-slate-900 dark:text-slate-50">
                                    {title}
                                </h2>
                                {description && <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">{description}</p>}
                            </div>
                            <button
                                type="button"
                                onClick={onClose}
                                aria-label={t('Yopish')}
                                className="-mr-2 -mt-1 grid size-11 shrink-0 place-items-center rounded-xl text-slate-500 dark:text-slate-400 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:hover:bg-slate-800"
                            >
                                <X className="size-5" />
                            </button>
                        </div>
                        <div className="px-5 py-4">{children}</div>
                        {footer && <div className="flex flex-col-reverse gap-2 px-5 pb-5 sm:flex-row sm:justify-end">{footer}</div>}
                    </motion.div>
                </div>
            )}
        </>
    );
}
