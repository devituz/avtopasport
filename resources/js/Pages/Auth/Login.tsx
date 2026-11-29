import { Link, useForm } from '@inertiajs/react';
import { LogIn } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button, PhoneInput } from '@/Components/ui';
import GuestLayout from '@/Layouts/GuestLayout';
import { route } from '@/lib/route';
import { PasswordInput } from '@/lib/PasswordInput';
import { useT } from '@/lib/i18n';

export default function Login() {
    const { t } = useT();
    const form = useForm({ phone: '', password: '', remember: true });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('login'), { onFinish: () => form.reset('password') });
    };

    return (
        <GuestLayout
            title={t('Kirish')}
            heading={t('Xush kelibsiz')}
            subheading={t('Telefon raqamingiz va parolingiz bilan kiring. Bitta hisob garaj, ustaxona va admin panellarida ishlaydi.')}
            footer={
                <>
                    {t('Hisobingiz yo‘qmi?')}{' '}
                    <Link href={route('register')} className="font-medium text-emerald-700 hover:underline dark:text-emerald-400">
                        {t('Ro‘yxatdan o‘ting')}
                    </Link>
                </>
            }
        >
            <form onSubmit={submit} className="space-y-4" noValidate>
                <PhoneInput
                    label={t('Telefon raqami')}
                    name="phone"
                    enterKeyHint="next"
                    autoFocus
                    value={form.data.phone}
                    onChange={(phone) => form.setData('phone', phone)}
                    error={form.errors.phone}
                />
                <PasswordInput
                    label={t('Parol')}
                    name="password"
                    enterKeyHint="go"
                    autoComplete="current-password"
                    value={form.data.password}
                    onChange={(e) => form.setData('password', e.target.value)}
                    error={form.errors.password}
                />
                <label className="flex min-h-11 cursor-pointer items-center gap-3 text-sm text-slate-700 dark:text-slate-300">
                    <input
                        type="checkbox"
                        checked={form.data.remember}
                        onChange={(e) => form.setData('remember', e.target.checked)}
                        className="size-5 rounded-md border-slate-300 accent-emerald-600"
                    />
                    {t('Meni eslab qol')}
                </label>
                <Button type="submit" size="lg" className="w-full" disabled={form.processing} icon={<LogIn className="size-4" />}>
                    {form.processing ? t('Kirilmoqda…') : t('Kirish')}
                </Button>
            </form>
        </GuestLayout>
    );
}
