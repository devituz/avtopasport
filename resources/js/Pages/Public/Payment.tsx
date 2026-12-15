import { Head, useForm } from '@inertiajs/react';
import { CheckCircle2, Clock, Receipt } from 'lucide-react';
import { formatSum } from '@/Components/format';
import { PayButtons, type PayChannel } from '@/Components/PayButtons';
import { PublicShell } from '@/Components/PublicShell';
import { Card } from '@/Components/ui';
import { route } from '@/lib/route';
import { useT } from '@/lib/i18n';

interface Props {
    request: { public_id: string; number: string; type_label: string; vin: string; organization: string | null; amount: number; status: string; status_label: string };
    payment: Record<string, string | null> | null;
    paymeUrl: string | null;
    clickUrl: string | null;
    supportContact: string | null;
}

/** Bank so'rovi to'lov sahifasi: Payme / Click yoki bank o'tkazmasi → «To'lov qildim» → admin hisobotni yuboradi. */
export default function Payment({ request: r, payment, paymeUrl, clickUrl, supportContact }: Props) {
    const { t } = useT();
    const form = useForm<{ channel: PayChannel | 'transfer' }>({ channel: 'payme' });
    const awaiting = r.status === 'awaiting_payment';

    const paid = (channel: PayChannel | 'transfer') => {
        form.transform(() => ({ channel }));
        form.post(route('pay.paid', r.public_id), { preserveScroll: true });
    };

    const rows: [string, string | null | undefined][] = payment
        ? [
              [t('Qabul qiluvchi'), payment.recipient],
              [t('STIR (INN)'), payment.inn],
              [t('Bank'), payment.bank_name],
              [t('MFO'), payment.mfo],
              [t('Hisob raqami'), payment.account],
              [t('To‘lov maqsadi'), `${r.number} · VIN ${r.vin}`],
          ]
        : [];

    return (
        <PublicShell>
            <Head title={t('To‘lov')} />
            <Card className="mx-auto max-w-lg p-5 sm:p-7">
                <p className="text-sm text-slate-500 dark:text-slate-400">
                    {r.number} · {r.type_label}
                </p>
                <h1 className="mt-1 text-2xl font-semibold tabular-nums">{r.amount > 0 ? formatSum(r.amount) : t('Bepul (pilot)')}</h1>
                <p className="mt-1 font-mono text-sm">{r.vin}</p>
                {r.organization && <p className="text-sm text-slate-600 dark:text-slate-400">{r.organization}</p>}

                <p className="mt-4 inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1 text-sm font-medium dark:bg-slate-800">
                    {awaiting ? <Clock className="size-4" /> : <CheckCircle2 className="size-4 text-emerald-600" />}
                    {r.status_label}
                </p>

                {awaiting && (
                    <div className="mt-6 space-y-6">
                        <PayButtons paymeUrl={paymeUrl} clickUrl={clickUrl} processing={form.processing} onPaid={paid} />
                        {rows.some(([, v]) => v) && (
                            <div>
                                <h2 className="inline-flex items-center gap-1.5 text-sm font-semibold">
                                    <Receipt className="size-4" /> {t('Yoki bank o‘tkazmasi (hisob-faktura)')}
                                </h2>
                                <dl className="mt-2 divide-y divide-slate-100 text-sm dark:divide-slate-800">
                                    {rows
                                        .filter(([, v]) => v)
                                        .map(([k, v]) => (
                                            <div key={k} className="flex justify-between gap-4 py-1.5">
                                                <dt className="text-slate-500">{k}</dt>
                                                <dd className="text-right font-medium break-all">{v}</dd>
                                            </div>
                                        ))}
                                </dl>
                                <button type="button" onClick={() => paid('transfer')} className="mt-2 text-sm font-medium text-emerald-700 hover:underline">
                                    {t('O‘tkazma qildim')}
                                </button>
                            </div>
                        )}
                    </div>
                )}

                {!awaiting && (
                    <p className="mt-4 text-sm text-slate-600 dark:text-slate-400">
                        {t('So‘rov qabul qilindi. Hisobot tayyor bo‘lgach siz bilan bog‘lanamiz.')}
                        {supportContact && ` ${t('Aloqa: :contact', { contact: supportContact })}`}
                    </p>
                )}
            </Card>
        </PublicShell>
    );
}
