import { Link, useForm } from '@inertiajs/react';
import { LogIn } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button, Input } from '@/Components/ui';
import GuestLayout from '@/Layouts/GuestLayout';
import { formatPhoneInput } from '@/lib/phone';
import { route } from '@/lib/route';
import { PasswordInput } from '@/lib/PasswordInput';

export default function Login() {
    const form = useForm({ phone: '+998 ', password: '', remember: true });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('login'), { onFinish: () => form.reset('password') });
    };

    return (
        <GuestLayout
            title="Kirish"
            heading="Xush kelibsiz"
            subheading="Telefon raqamingiz va parolingiz bilan kiring. Bitta hisob garaj, ustaxona va admin panellarida ishlaydi."
            footer={
                <>
                    Hisobingiz yo‘qmi?{' '}
                    <Link href={route('register')} className="font-medium text-emerald-700 hover:underline dark:text-emerald-400">
                        Ro‘yxatdan o‘ting
                    </Link>
                </>
            }
        >
            <form onSubmit={submit} className="space-y-4" noValidate>
                <Input
                    label="Telefon raqami"
                    type="tel"
                    inputMode="tel"
                    autoComplete="tel"
                    autoFocus
                    value={form.data.phone}
                    onChange={(e) => form.setData('phone', formatPhoneInput(e.target.value))}
                    error={form.errors.phone}
                    className="font-mono tracking-wide tabular-nums"
                    placeholder="+998 90 123 45 67"
                />
                <PasswordInput
                    label="Parol"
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
                    Meni eslab qol
                </label>
                <Button type="submit" size="lg" className="w-full" disabled={form.processing} icon={<LogIn className="size-4" />}>
                    {form.processing ? 'Kirilmoqda…' : 'Kirish'}
                </Button>
            </form>
        </GuestLayout>
    );
}
