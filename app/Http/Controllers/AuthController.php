<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Workshops\LinkPendingInvites;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Support\PasteTolerantPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final class AuthController extends Controller
{
    public function showLogin(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function login(LoginRequest $request): SymfonyResponse
    {
        /** @var array{phone: string, password: string} $credentials */
        $credentials = $request->only(['phone', 'password']);
        // Nusxalangan parol chetidagi probel/yangi qatorga chidamli (avval aynan o'zi tekshiriladi).
        $credentials['password'] = PasteTolerantPassword::resolve((string) $credentials['phone'], (string) $credentials['password']);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'phone' => __("Telefon raqami yoki parol noto'g'ri."),
            ]);
        }

        $request->session()->regenerate();

        // Profilda til tanlanmagan bo'lsa — hozirgi (cookie/brauzer) tilini eslab qolamiz.
        $user = $request->user();
        if ($user instanceof User && $user->locale === null) {
            $user->forceFill(['locale' => app()->getLocale()])->save();
        }

        return $this->redirectIntended($request, route('garage'));
    }

    public function showRegister(Request $request): Response
    {
        // Ustaxona login sahifasidan kelgan: hisob yaratilgach ustaxona ro'yxatiga qaytsin.
        // Faqat ma'lum qiymat qabul qilinadi (ixtiyoriy URL emas — open redirect bo'lmasin).
        if ($request->query('next') === 'workshop') {
            $request->session()->put('url.intended', url('/workshop/new'));
        }

        return Inertia::render('Auth/Register');
    }

    public function register(RegisterRequest $request, LinkPendingInvites $linkInvites): SymfonyResponse
    {
        /** @var User $user */
        $user = DB::transaction(static function () use ($request, $linkInvites): User {
            $user = User::query()->create([
                'name' => (string) $request->validated('name'),
                'phone' => (string) $request->validated('phone'),
                'password' => (string) $request->validated('password'),
            ]);
            // Ro'yxatdan o'tgan paytdagi interfeys tili (SetLocale) profilga yoziladi.
            $user->forceFill(['locale' => app()->getLocale()])->save();

            // FR-4.4: shu telefonga yuborilgan ustaxona takliflarini ulash.
            $linkInvites->handle($user);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        $message = __('Xush kelibsiz, :name! Hisobingiz yaratildi.', ['name' => $user->name]);

        // FR-4.4: taklif orqali ustaxonaga ulangan yangi usta buni darhol bilsin (aks holda panel faqat profil varag'ida).
        $joined = $user->workshops()->wherePivot('active', true)->orderBy('workshops.name')->pluck('workshops.name');

        if ($joined->isNotEmpty()) {
            $message .= ' '.__('Siz «:workshops» ustaxonasiga xodim sifatida qo‘shildingiz — ustaxona paneli: Profil → Panellar.', ['workshops' => $joined->implode('», «')]);
        }

        $request->session()->flash('success', $message);

        // /workshop/new dan kelgan bo'lsa (Filament auth yoki ?next=workshop) — o'sha yerga, aks holda garajga.
        return $this->redirectIntended($request, route('garage'));
    }

    /**
     * `url.intended` ga qaytarish. Filament panellari (/workshop, /admin) Inertia sahifasi emas —
     * Inertia XHR'i ularni modal ichida ochib qo'ymasin, to'liq sahifa o'tishi (409 + X-Inertia-Location) kerak.
     */
    private function redirectIntended(Request $request, string $default): SymfonyResponse
    {
        $target = (string) $request->session()->pull('url.intended', $default);
        $path = (string) parse_url($target, PHP_URL_PATH);

        if (preg_match('#^/(workshop|admin)(/|$)#', $path) === 1) {
            return Inertia::location($target);
        }

        return redirect()->to($target);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
