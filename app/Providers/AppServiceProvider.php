<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Ownership;
use App\Models\OwnershipTransfer;
use App\Models\ServiceEvidence;
use App\Models\ServiceItem;
use App\Models\ServiceVisit;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleAccessGrant;
use App\Models\VehiclePlate;
use App\Models\Workshop;
use App\Models\WorkshopMember;
use Filament\Forms\Components\FileUpload;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * Polimorf ustunlar (audit_logs.entity_type, notifications.notifiable_type) klass nomiga bog'lanmasin:
     * model ko'chirilsa yoki nomi o'zgarsa ham eski yozuvlar o'qiladi. Yangi model qo'shilsa — shu yerga ham.
     *
     * @var array<string, class-string<Model>>
     */
    public const MORPH_MAP = [
        'user' => User::class,
        'workshop' => Workshop::class,
        'workshop_member' => WorkshopMember::class,
        'vehicle' => Vehicle::class,
        'vehicle_plate' => VehiclePlate::class,
        'ownership' => Ownership::class,
        'ownership_transfer' => OwnershipTransfer::class,
        'service_visit' => ServiceVisit::class,
        'service_item' => ServiceItem::class,
        'service_evidence' => ServiceEvidence::class,
        'vehicle_access_grant' => VehicleAccessGrant::class,
        'share_link' => ShareLink::class,
        'dispute' => Dispute::class,
        'audit_log' => AuditLog::class,
    ];

    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Policy'lar App\Policies\{Model}Policy nomlash qoidasi bo'yicha avtomatik topiladi.
        // Gate::before ataylab ishlatilmaydi: super admin ham xizmat yozuvlarini o'zgartira olmasligi kerak.

        Model::shouldBeStrict(! $this->app->isProduction());

        Relation::enforceMorphMap(self::MORPH_MAP);

        // Filament JS to'plamida `uz` FilePond lokali yo'q — yuklash maydoni matni lang/uz/filepond.php dan.
        // FilePond labelIdle'ni HTML sifatida chizadi, shuning uchun oddiy satr yetarli.
        FileUpload::configureUsing(static function (FileUpload $component): void {
            $component->placeholder(static fn (): string => (string) __('filepond.label_idle'));
        });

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
