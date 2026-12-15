import { Head, useForm } from '@inertiajs/react';
import { Landmark, Send } from 'lucide-react';
import type { FormEvent } from 'react';
import { formatSum } from '@/Components/format';
import { PublicShell } from '@/Components/PublicShell';
import { Button, Card, Input, PhoneInput } from '@/Components/ui';
import { route } from '@/lib/route';
import { useT } from '@/lib/i18n';

/** Bank / lizing / sug'urta: havolasiz, VIN bo'yicha hisobot so'rash. */
export default function ReportRequest({ price }: { price: number }) {
    const { t } = useT();
    const form = useForm({ vin: '', organization: '', contact_name: '', phone: '', purpose: 'loan' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('report.store'));
    };
    const purposes: [string, string][] = [
        ['loan', t('Kredit garovi')],
        ['leasing', t('Lizing')],
        ['insurance', t('Sug‘urta')],
        ['other', t('Boshqa')],
    ];

    return (
        <PublicShell>
            <Head title={t('Hisobot so‘rash')} />
            <Card className="mx-auto max-w-lg p-5 sm:p-7">
                <div className="flex items-center gap-3">
                    <Landmark className="size-6 text-emerald-600" aria-hidden />
                    <div>
                        <h1 className="text-lg font-semibold">{t('Bank, lizing, sug‘urta uchun hisobot')}</h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            {t('1 VIN — 1 hisobot')} · {price > 0 ? formatSum(price) : t('Bepul (pilot)')}
                        </p>
                    </div>
                </div>
                <form onSubmit={submit} className="mt-6 space-y-4" noValidate>
                    <Input label="VIN" value={form.data.vin} onChange={(e) => form.setData('vin', e.target.value.toUpperCase())} error={form.errors.vin} maxLength={17} className="font-mono" />
                    <Input label={t('Tashkilot nomi')} value={form.data.organization} onChange={(e) => form.setData('organization', e.target.value)} error={form.errors.organization} placeholder={t('Masalan: Agrobank')} />
                    <Input label={t('Ism va familiya')} value={form.data.contact_name} onChange={(e) => form.setData('contact_name', e.target.value)} error={form.errors.contact_name} />
                    <PhoneInput label={t('Telefon raqami')} value={form.data.phone} onChange={(phone) => form.setData('phone', phone)} error={form.errors.phone} />
                    <label className="block text-sm font-medium">
                        {t('Maqsad')}
                        <select
                            value={form.data.purpose}
                            onChange={(e) => form.setData('purpose', e.target.value)}
                            className="mt-1 block min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-900"
                        >
                            {purposes.map(([v, l]) => (
                                <option key={v} value={v}>
                                    {l}
                                </option>
                            ))}
                        </select>
                    </label>
                    <Button type="submit" size="lg" className="w-full" disabled={form.processing} icon={<Send className="size-4" />}>
                        {t('So‘rov yuborish')}
                    </Button>
                </form>
            </Card>
        </PublicShell>
    );
}
