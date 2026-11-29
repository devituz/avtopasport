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

final class AuthController extends Controller
{
    public function showLogin(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        /** @var array{phone: string, password: string} $credentials */
        $credentials = $request->only(['phone', 'password']);
        // Nusxalangan parol chetidagi probel/yangi qatorga chidamli (avval aynan o'zi tekshiriladi).
        $credentials['password'] = PasteTolerantPassword::resolve((string) $credentials['phone'], (string) $credentials['password']);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'phone' => "Telefon raqami yoki parol noto'g'ri.",
            ]);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('garage'));
    }

    public function showRegister(): Response
    {
        return Inertia::render('Auth/Register');
    }

    public function register(RegisterRequest $request, LinkPendingInvites $linkInvites): RedirectResponse
    {
        /** @var User $user */
        $user = DB::transaction(static function () use ($request, $linkInvites): User {
            $user = User::query()->create([
                'name' => (string) $request->validated('name'),
                'phone' => (string) $request->validated('phone'),
                'password' => (string) $request->validated('password'),
            ]);

            // FR-4.4: shu telefonga yuborilgan ustaxona takliflarini ulash.
            $linkInvites->handle($user);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        $message = "Xush kelibsiz, {$user->name}! Hisobingiz yaratildi.";

        // FR-4.4: taklif orqali ustaxonaga ulangan yangi usta buni darhol bilsin (aks holda panel faqat profil varag'ida).
        $joined = $user->workshops()->wherePivot('active', true)->orderBy('workshops.name')->pluck('workshops.name');

        if ($joined->isNotEmpty()) {
            $message .= ' Siz «'.$joined->implode('», «').'» ustaxonasiga xodim sifatida qo‘shildingiz — ustaxona paneli: Profil → Panellar.';
        }

        return redirect()->route('garage')->with('success', $message);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
