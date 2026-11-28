<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Policy'lar App\Policies\{Model}Policy nomlash qoidasi bo'yicha avtomatik topiladi.
        // Gate::before ataylab ishlatilmaydi: super admin ham xizmat yozuvlarini o'zgartira olmasligi kerak.

        Model::shouldBeStrict(! $this->app->isProduction());

        // Prod: absolute URL'lar faqat APP_URL'dan (proxy header'lari host'ni o'zgartira olmaydi).
        if ($this->app->isProduction()) {
            URL::forceRootUrl((string) config('app.url'));
            URL::forceScheme('https');
        }

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        // Kirish: telefon + IP bo'yicha 5/daqiqa.
        RateLimiter::for('login', static function (Request $request): Limit {
            $phone = preg_replace('/\D+/', '', (string) $request->input('phone', '')) ?? '';

            return Limit::perMinute(5)->by($phone.'|'.$request->ip());
        });

        // Grant kodini kiritish: 10 daqiqada 5 urinish (foydalanuvchi, bo'lmasa IP).
        RateLimiter::for('grant-redeem', static function (Request $request): Limit {
            $key = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinutes(10, 5)->by('grant-redeem|'.$key);
        });

        // Xaridor havolasi: IP uchun 60/daqiqa.
        RateLimiter::for('share-public', static function (Request $request): Limit {
            return Limit::perMinute(60)->by('share-public|'.$request->ip());
        });

        // Ro'yxatdan o'tish: IP uchun 10/soat.
        RateLimiter::for('register', static function (Request $request): Limit {
            return Limit::perHour(10)->by('register|'.$request->ip());
        });
    }
}
