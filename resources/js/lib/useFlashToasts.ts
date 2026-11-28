import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { toast } from 'sonner';

/**
 * Server flash xabarlarini (success/error) toast qilib ko'rsatadi.
 * Har server javobida `flash` yangi obyekt bo'ladi; partial reload (defer) esa eskisini saqlaydi —
 * shuning uchun obyekt havolasi bo'yicha bir marta ko'rsatamiz.
 */
export function useFlashToasts(): void {
    const { flash } = usePage().props;
    const seen = useRef<object | null>(null);

    useEffect(() => {
        if (!flash || seen.current === flash) return;
        seen.current = flash;
        if (flash.success) toast.success(flash.success);
        if (flash.error) toast.error(flash.error);
    }, [flash]);
}
