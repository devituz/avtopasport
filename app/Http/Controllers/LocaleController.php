<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Til almashtirgich (UZ | RU): cookie (1 yil) + kirgan foydalanuvchida `users.locale`.
 */
final class LocaleController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        /** @var array{locale: string} $data */
        $data = $request->validate([
            'locale' => ['required', 'string', Rule::in(SetLocale::supported())],
        ]);
        $locale = $data['locale'];

        $user = $request->user();
        if ($user instanceof User && $user->locale !== $locale) {
            $user->forceFill(['locale' => $locale])->save();
        }

        SetLocale::queueCookie($locale);
        SetLocale::apply($locale);

        $previous = url()->previous();
        $path = '/'.ltrim((string) parse_url($previous, PHP_URL_PATH), '/');
        $sameHost = parse_url($previous, PHP_URL_HOST) === null
            || parse_url($previous, PHP_URL_HOST) === $request->getHost();

        if (! $sameHost) {
            return redirect()->route('home');
        }

        // Landing: tilning o'z manzili (`/` yoki `/ru`).
        if ($path === '/' || $path === '/ru') {
            return redirect()->route($locale === 'ru' ? 'home.ru' : 'home');
        }

        // `?lang=` qolib ketsa, keyingi sahifada tanlov bekor bo'lib qolardi.
        parse_str((string) parse_url($previous, PHP_URL_QUERY), $query);
        unset($query['lang']);
        $fragment = parse_url($previous, PHP_URL_FRAGMENT);

        return redirect()->to($path.($query === [] ? '' : '?'.http_build_query($query)).(is_string($fragment) ? '#'.$fragment : ''));
    }
}
