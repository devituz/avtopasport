import { Head, useForm } from '@inertiajs/react';
import { Building2, Clock, Lock, UserRound } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/Components/cn';
import { formatSum } from '@/Components/format';
import { PayButtons, type PayChannel } from '@/Components/PayButtons';
import { PublicShell } from '@/Components/PublicShell';
import { Card, Input } from '@/Components/ui';
import { useT } from '@/lib/i18n';

type Payer = 'person' | 'bank';

interface Props {
    vehicle: { brand: string; model: string; year: number | null };
    prices: { bank_report: number; premium: number };
    hours: number;
    paymeUrls: Record<Payer, string | null>;
    clickUrls: Record<Payer, string | null>;
    action: string;
}

/** Pullik havola: jismoniy shaxs yoki bank/tashkilot to'lab, tarixni `hours` soat ko'radi. */
export default function SharePaywall({ vehicle, prices, hours, paymeUrls, clickUrls, action }: Props) {
    const { t } = useT();
    const [payer, setPayer] = useState<Payer>('person');
    const form = useForm<{ payer: Payer; organization: string; channel: PayChannel | '' }>({ payer: 'person', organization: '', channel: '' });
    const price = payer === 'bank' ? prices.bank_report : prices.premium;
    const title = `${vehicle.brand} ${vehicle.model}${vehicle.year ? ` · ${vehicle.year}` : ''}`;

    const choose = (p: Payer) => {
        setPayer(p);
        form.setData('payer', p);
    };

    const paid = (channel: PayChannel) => {
        form.transform((d) => ({ ...d, payer, channel }));
        form.post(action, { preserveScroll: true });
    };

    const tab = (p: Payer, icon: React.ReactNode, label: string) => (
        <button
            type="button"
            onClick={() => choose(p)}
            aria-pressed={payer === p}
            className={cn(
                'flex min-h-12 flex-1 items-center justify-center gap-2 rounded-xl px-3 text-sm font-medium transition-colors',
                payer === p ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200',
            )}
        >
            {icon}
            {label}
        </button>
    );

    return (
        <PublicShell>
            <Head title={t('Tarixni ochish')} />
            <Card className="mx-auto max-w-lg p-5 sm:p-7">
                <div className="flex items-center gap-3">
                    <span className="grid size-11 place-items-center rounded-2xl bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">
                        <Lock className="size-5" aria-hidden />
                    </span>
                    <div>
                        <h1 className="text-lg font-semibold">{t('Xizmat tarixini ochish')}</h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">{title}</p>
                    </div>
                </div>

                <div className="mt-6 flex gap-2">
                    {tab('person', <UserRound className="size-4" />, t('Jismoniy shaxs'))}
                    {tab('bank', <Building2 className="size-4" />, t('Bank / tashkilot'))}
                </div>

                {payer === 'bank' && (
                    <div className="mt-4">
                        <Input
                            label={t('Tashkilot nomi')}
                            value={form.data.organization}
                            onChange={(e) => form.setData('organization', e.target.value)}
                            error={form.errors.organization}
                            placeholder={t('Masalan: Agrobank')}
                        />
                    </div>
                )}

                <div className="mt-6 rounded-2xl bg-slate-50 p-4 text-center dark:bg-slate-800/60">
                    <p className="text-3xl font-semibold tabular-nums">{formatSum(price)}</p>
                    <p className="mt-1 inline-flex items-center gap-1 text-sm text-slate-600 dark:text-slate-400">
                        <Clock className="size-4" aria-hidden />
                        {t('To‘lovdan keyin :hours soat ochiq', { hours })}
                    </p>
                </div>

                <div className="mt-6">
                    <PayButtons paymeUrl={paymeUrls[payer]} clickUrl={clickUrls[payer]} processing={form.processing} onPaid={paid} />
                    {form.errors.channel && <p className="mt-2 text-sm text-rose-600">{form.errors.channel}</p>}
                </div>
            </Card>
        </PublicShell>
    );
}
