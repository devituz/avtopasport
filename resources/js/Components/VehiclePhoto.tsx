import { motion } from 'motion/react';
import { Car, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { VehiclePhotoUrls } from '../types';
import { t, useT } from '@/lib/i18n';
import { cn } from './cn';

/** `alt` matni: "Chevrolet Cobalt 2019 rasmi". */
export function vehiclePhotoAlt(v: { brand: string; model: string; year: number }): string {
    return t(':vehicle rasmi', { vehicle: `${v.brand} ${v.model} ${v.year}` });
}

/**
 * Mashina thumbnail'i: rasm bo'lsa — `object-cover`, bo'lmasa (yoki yuklanmasa) — yashil mashina ikonkasi.
 * O'lcham va burchak `className` orqali beriladi (masalan `size-14 rounded-2xl`).
 */
export function VehicleThumb({
    photo,
    alt,
    className,
    iconClassName = 'size-7',
}: {
    photo?: VehiclePhotoUrls | null;
    alt: string;
    className?: string;
    iconClassName?: string;
}) {
    const [failed, setFailed] = useState(false);
    const src = photo?.thumb;

    useEffect(() => setFailed(false), [src]);

    if (src && !failed) {
        return (
            <span className={cn('block shrink-0 overflow-hidden bg-slate-100 ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700', className)}>
                <img src={src} alt={alt} loading="lazy" decoding="async" onError={() => setFailed(true)} className="size-full object-cover" />
            </span>
        );
    }

    return (
        <span
            className={cn(
                'grid shrink-0 place-items-center bg-gradient-to-br from-emerald-500 to-emerald-700 text-white shadow-lg shadow-emerald-600/25',
                className,
            )}
            aria-hidden
        >
            <Car className={iconClassName} />
        </span>
    );
}

/**
 * Bitta rasm uchun to'liq ekran ko'rinishi (Escape / fon bosilsa yopiladi).
 * Chiqish animatsiyasi yo'q (AnimatePresence emas): yopilish animatsiya kadrlariga bog'liq bo'lmasin — fon tab / headless'da
 * kadrlar to'xtab, yopilgan oyna sahifa ustida qolib ketmasin (Dialog'dagi kabi sabab).
 */
export function PhotoLightbox({ src, alt, open, onClose }: { src: string | null | undefined; alt: string; open: boolean; onClose: () => void }) {
    const { t } = useT();
    const closeRef = useRef<HTMLButtonElement>(null);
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
        closeRef.current?.focus();
        return () => {
            document.removeEventListener('keydown', onKey);
            document.body.style.overflow = overflow;
            previous?.focus?.();
        };
    }, [open]);

    if (!open || !src) return null;

    return (
        <motion.div
            role="dialog"
            aria-modal="true"
            aria-label={alt}
            className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/90 p-4"
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            transition={{ duration: 0.15 }}
            onClick={onClose}
        >
            <img src={src} alt={alt} className="max-h-full max-w-full rounded-xl object-contain" onClick={(e) => e.stopPropagation()} />
            <button
                ref={closeRef}
                type="button"
                onClick={onClose}
                aria-label={t('Yopish')}
                className="absolute top-[max(1rem,env(safe-area-inset-top))] right-4 grid size-11 place-items-center rounded-full bg-white/10 text-white hover:bg-white/20 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none"
            >
                <X className="size-5" />
            </button>
        </motion.div>
    );
}
