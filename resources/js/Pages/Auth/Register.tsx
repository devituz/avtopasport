import { Link, useForm } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button, Input } from '@/Components/ui';
import GuestLayout from '@/Layouts/GuestLayout';
import { formatPhoneInput } from '@/lib/phone';
import { route } from '@/lib/route';
import { PasswordInput } from '@/lib/PasswordInput';

export default function Register() {
    const form = useForm({ name: '', phone: '+998 ', password: '', password_confirmation: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('register'), { onFinish: () => form.reset('password', 'password_confirmation') });
    };

    const tooShort = form.data.password.length > 0 && form.data.password.length < 8;
    const mismatch = form.data.password_confirmation.length > 0 && form.data.password !== form.data.password_confirmation;

    return (
        <GuestLayout
            title="Ro‘yxatdan o‘tish"
            heading="Hisob yaratish"
            subheading="Mashinangiz tarixini bir joyda saqlang, ustaga vaqtinchalik ruxsat bering va xaridorga ishonchli hisobot ulashing."
            footer={
                <>
                    Hisobingiz bormi?{' '}
                    <Link href={route('login')} className="font-medium text-emerald-700 hover:underline dark:text-emerald-400">
                        Kirish
                    </Link>
                </>
            }
        >
            <form onSubmit={submit} className="space-y-4" noValidate>
                <Input
                    label="Ism va familiya"
                    autoComplete="name"
                    autoFocus
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    error={form.errors.name}
                    placeholder="Aziz Karimov"
                />
                <Input
                    label="Telefon raqami"
                    type="tel"
                    inputMode="tel"
                    autoComplete="tel"
                    value={form.data.phone}
                    onChange={(e) => form.setData('phone', formatPhoneInput(e.target.value))}
                    error={form.errors.phone}
                    hint="Ustaxona sizni shu raqam orqali taklif qilgan bo‘lsa, avtomatik ulanasiz."
                    className="font-mono tracking-wide tabular-nums"
                    placeholder="+998 90 123 45 67"
                />
                <PasswordInput
                    label="Parol"
                    autoComplete="new-password"
                    value={form.data.password}
                    onChange={(e) => form.setData('password', e.target.value)}
                    error={form.errors.password ?? (tooShort ? 'Kamida 8 ta belgi.' : undefined)}
                    hint="Kamida 8 ta belgi."
                />
                <PasswordInput
                    label="Parolni takrorlang"
                    autoComplete="new-password"
                    value={form.data.password_confirmation}
                    onChange={(e) => form.setData('password_confirmation', e.target.value)}
                    error={mismatch ? 'Parollar bir xil emas.' : undefined}
                />
                <Button type="submit" size="lg" className="w-full" disabled={form.processing} icon={<UserPlus className="size-4" />}>
                    {form.processing ? 'Yaratilmoqda…' : 'Ro‘yxatdan o‘tish'}
                </Button>
            </form>
        </GuestLayout>
    );
}
