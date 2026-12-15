import { CheckCircle2, CreditCard } from 'lucide-react';
import { useState } from 'react';
import { useT } from '@/lib/i18n';
import { cn } from './cn';
import { Button } from './ui';

export type PayChannel = 'payme' | 'click';

/**
 * Payme / Click tugmalari: bosilsa (ID kiritilgan bo'lsa) haqiqiy to'lov sahifasi yangi oynada ochiladi,
 * so'ng «To'lov qildim» chiqadi. Sayt pulni o'zi tekshirmaydi — admin tasdiqlaydi.
 */
export function PayButtons({
    paymeUrl,
    clickUrl,
    processing,
    onPaid,
}: {
    paymeUrl: string | null;
    clickUrl: string | null;
    processing: boolean;
    onPaid: (channel: PayChannel) => void;
}) {
    const { t } = useT();
    const [channel, setChannel] = useState<PayChannel | null>(null);

    const open = (c: PayChannel, url: string | null) => {
        setChannel(c);
        if (url) window.open(url, '_blank', 'noopener,noreferrer');
    };

    const pill = (active: boolean) =>
        cn(
            'flex min-h-12 flex-1 items-center justify-center gap-2 rounded-xl px-4 text-base font-semibold ring-2 transition-colors focus-visible:ring-emerald-500 focus-visible:outline-none',
            active ? 'ring-emerald-500' : 'ring-slate-200 hover:ring-slate-300 dark:ring-slate-700',
        );

    return (
        <div className="space-y-3">
            <div className="flex gap-3">
                <button type="button" onClick={() => open('payme', paymeUrl)} className={cn(pill(channel === 'payme'), 'bg-[#00CCCC]/10 text-[#008b8b]')}>
                    <CreditCard className="size-5" aria-hidden />
                    Payme
                </button>
                <button type="button" onClick={() => open('click', clickUrl)} className={cn(pill(channel === 'click'), 'bg-[#0073FF]/10 text-[#0057c2]')}>
                    <CreditCard className="size-5" aria-hidden />
                    Click
                </button>
            </div>
            {channel && (
                <Button type="button" size="lg" className="w-full" disabled={processing} onClick={() => onPaid(channel)} icon={<CheckCircle2 className="size-5" />}>
                    {processing ? t('Ochilmoqda…') : t('To‘lov qildim')}
                </Button>
            )}
            <p className="text-xs text-slate-500 dark:text-slate-400">
                {channel ? t('To‘lov qilgach «To‘lov qildim»ni bosing.') : t('To‘lov usulini tanlang.')}
            </p>
        </div>
    );
}
