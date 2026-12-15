{{-- Yangi ustaxona egasi: avval hisob yaratadi, keyin avtomatik /workshop/new ga qaytadi (AuthController::showRegister ?next=workshop). --}}
<p style="text-align:center;margin-top:1rem;font-size:.875rem;color:var(--gray-500)">
    {{ __('Hisobingiz yo‘qmi?') }}
    <a
        href="{{ route('register', ['next' => 'workshop']) }}"
        style="font-weight:600;color:var(--primary-600);text-decoration:underline;text-underline-offset:2px"
    >{{ __('Ro‘yxatdan o‘tish') }}</a>
</p>
<p style="text-align:center;margin-top:.25rem;font-size:.75rem;color:var(--gray-400)">
    {{ __('Hisob yaratilgach, ustaxonangizni ro‘yxatdan o‘tkazish sahifasi ochiladi.') }}
</p>
