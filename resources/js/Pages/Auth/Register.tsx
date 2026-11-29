import { Link, useForm } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button, Input, PhoneInput } from '@/Components/ui';
import GuestLayout from '@/Layouts/GuestLayout';
import { route } from '@/lib/route';
import { PasswordInput } from '@/lib/PasswordInput';
import { useT } from '@/lib/i18n';

export default function Register() {
    const { t } = useT();
    const form = useForm({ name: '', phone: '', password: '', password_confirmation: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('register'), { onFinish: () => form.reset('password', 'password_confirmation') });
    };

    const tooShort = form.data.password.length > 0 && form.data.password.length < 8;
    const mismatch = form.data.password_confirmation.length > 0 && form.data.password !== form.data.password_confirmation;

    return (
        <GuestLayout
            title={t('Ro‘yxatdan o‘tish')}
            heading={t('Hisob yaratish')}
            subheading={t('Mashinangiz tarixini bir joyda saqlang, ustaga vaqtinchalik ruxsat bering va xaridorga ishonchli hisobot ulashing.')}
            footer={
                <>
                    {t('Hisobingiz bormi?')}{' '}
                    <Link href={route('login')} className="font-medium text-emerald-700 hover:underline dark:text-emerald-400">
                        {t('Kirish')}
                    </Link>
                </>
            }
        >
            <form onSubmit={submit} className="space-y-4" noValidate>
                <Input
                    label={t('Ism va familiya')}
                    name="name"
                    enterKeyHint="next"
                    autoComplete="name"
                    autoFocus
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    error={form.errors.name}
                    placeholder={t('Aziz Karimov')}
                />
                <PhoneInput
                    label={t('Telefon raqami')}
                    name="phone"
                    enterKeyHint="next"
                    value={form.data.phone}
                    onChange={(phone) => form.setData('phone', phone)}
                    error={form.errors.phone}
                    hint={t('Ustaxona sizni shu raqam orqali taklif qilgan bo‘lsa, avtomatik ulanasiz.')}
                />
                <PasswordInput
                    label={t('Parol')}
                    name="password"
                    enterKeyHint="next"
                    autoComplete="new-password"
                    value={form.data.password}
                    onChange={(e) => form.setData('password', e.target.value)}
                    error={form.errors.password ?? (tooShort ? t('Kamida 8 ta belgi.') : undefined)}
                    hint={t('Kamida 8 ta belgi.')}
                />
                <PasswordInput
                    label={t('Parolni takrorlang')}
                    name="password_confirmation"
                    enterKeyHint="go"
                    autoComplete="new-password"
                    value={form.data.password_confirmation}
                    onChange={(e) => form.setData('password_confirmation', e.target.value)}
                    error={mismatch ? t('Parollar bir xil emas.') : undefined}
                />
                <Button type="submit" size="lg" className="w-full" disabled={form.processing} icon={<UserPlus className="size-4" />}>
                    {form.processing ? t('Yaratilmoqda…') : t('Ro‘yxatdan o‘tish')}
                </Button>
            </form>
        </GuestLayout>
    );
}
