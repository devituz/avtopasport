import { Head, useForm } from '@inertiajs/react';
import { CheckCircle2, Clock } from 'lucide-react';
import { formatSum } from '@/Components/format';
import { PayButtons, type PayChannel } from '@/Components/PayButtons';
import { PublicShell } from '@/Components/PublicShell';
import { Card } from '@/Components/ui';
import { route } from '@/lib/route';
import { useT } from '@/lib/i18n';

interface Props {
    request: { public_id: string; number: string; type_label: string; vin: string; organization: string | null; amount: number; status: string; status_label: string };
    paymeUrl: string | null;
    clickUrl: string | null;
    supportContact: string | null;
}

/** Bank so'rovi to'lov sahifasi: Payme / Click → «To'lov qildim» → admin hisobotni yuboradi. */
export default function Payment({ request: r, paymeUrl, clickUrl, supportContact }: Props) {
    const { t } = useT();
    const form = useForm<{ channel: PayChannel }>({ channel: 'payme' });
    const awaiting = r.status === 'awaiting_payment';

    const paid = (channel: PayChannel) => {
        form.transform(() => ({ channel }));
        form.post(route('pay.paid', r.public_id), { preserveScroll: true });
    };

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
