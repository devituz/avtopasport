<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Ownership;
use App\Models\OwnershipTransfer;
use App\Models\ReportRequest;
use App\Models\ServiceEvidence;
use App\Models\ServiceItem;
use App\Models\ServiceVisit;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleAccessGrant;
use App\Models\VehiclePlate;
use App\Models\Workshop;
use App\Models\WorkshopContactClick;
use App\Models\WorkshopMember;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Events\LocaleUpdated;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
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
        'workshop_contact_click' => WorkshopContactClick::class,
        'report_request' => ReportRequest::class,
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

        // Filament validatsiya xabarida yorliqni `lcfirst` qiladi: "STIR" → "sTIR 9 ta belgidan…", "VIN" → "vIN maydoni…".
        // Qisqartma bilan boshlanadigan yorliq (birinchi ikki harf katta) o'zgarishsiz qoldiriladi; qolganlari — Filament odati.
        Field::configureUsing(static function (Field $field): void {
            $field->validationAttribute(static function (Field $component): ?string {
                $label = $component->getLabel();

                return is_string($label) && preg_match('/^\p{Lu}{2}/u', $label) === 1 ? $label : null;
            });
        });

        $this->configureDates();

        // Prod: absolute URL'lar faqat APP_URL'dan (proxy header'lari host'ni o'zgartira olmaydi).
        if ($this->app->isProduction()) {
            URL::forceRootUrl((string) config('app.url'));
            URL::forceScheme('https');
        }

        $this->configureRateLimiting();
    }

    /**
     * O'zbekcha (lotin) sanalar: Carbon (`28-noyabr`, `3 soat avval`) va Filament taqvimi (oy/hafta kunlari).
     */
    private function configureDates(): void
    {
        // Carbon'ning `uz` lokali kirillcha — ilova lotin yozuvida.
        $carbonLocale = static fn (string $locale): string => $locale === 'uz' ? 'uz_Latn' : $locale;
        Carbon::setLocale($carbonLocale((string) $this->app->getLocale()));
        Event::listen(LocaleUpdated::class, static function (LocaleUpdated $event) use ($carbonLocale): void {
            Carbon::setLocale($carbonLocale($event->locale));
        });

        // Ikkala panel uchun umumiy: JS taqvim (native emas), hafta dushanbadan.
        DateTimePicker::configureUsing(static function (DateTimePicker $component): void {
            $component->locale('uz')->native(false)->firstDayOfWeek(1);
        });
        DatePicker::configureUsing(static function (DatePicker $component): void {
            $component->displayFormat('d.m.Y');
        });

        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn (): HtmlString => str_starts_with((string) $this->app->getLocale(), 'uz') ? self::dayjsUzbekScript() : new HtmlString(''),
        );
    }

    /**
     * Filament 4 JS to'plamidagi dayjs lokallar ro'yxatida `uz` yo'q (vendor/filament/forms/resources/js/components/
     * date-time-picker.js, `const locales`) — noma'lum lokal `en` ga tushadi va komponent `dayjs.locale(en)` chaqiradi.
     * Ro'yxat modul ichida yopiq, shuning uchun `window.dayjs` o'rnatilgan zahoti `dayjs.locale()` o'raladi: `en`
     * so'ralganda o'rniga o'zbekcha (dayjs `uz-latn` ma'lumotlari) `en` nomi bilan ro'yxatga olinadi. Faqat panel
     * sahifalarida, faqat ilova lokali `uz` bo'lganda ishlaydi.
     */
    private static function dayjsUzbekScript(): HtmlString
    {
        return new HtmlString(<<<'HTML'
            <script>
            (function () {
                var uz = {
                    name: 'en',
                    months: 'Yanvar_Fevral_Mart_Aprel_May_Iyun_Iyul_Avgust_Sentabr_Oktabr_Noyabr_Dekabr'.split('_'),
                    monthsShort: 'Yan_Fev_Mar_Apr_May_Iyun_Iyul_Avg_Sen_Okt_Noy_Dek'.split('_'),
                    weekdays: 'Yakshanba_Dushanba_Seshanba_Chorshanba_Payshanba_Juma_Shanba'.split('_'),
                    weekdaysShort: 'Yak_Dush_Sesh_Chor_Pay_Jum_Shan'.split('_'),
                    weekdaysMin: 'Ya_Du_Se_Cho_Pa_Ju_Sha'.split('_'),
                    weekStart: 1,
                    ordinal: function (n) { return n; },
                    formats: { LT: 'HH:mm', LTS: 'HH:mm:ss', L: 'DD.MM.YYYY', LL: 'D MMMM YYYY', LLL: 'D MMMM YYYY HH:mm', LLLL: 'D MMMM YYYY, dddd HH:mm' },
                    relativeTime: { future: '%s ichida', past: '%s avval', s: 'soniya', m: 'bir daqiqa', mm: '%d daqiqa', h: 'bir soat', hh: '%d soat', d: 'bir kun', dd: '%d kun', M: 'bir oy', MM: '%d oy', y: 'bir yil', yy: '%d yil' }
                };
                function patch(d) {
                    if (!d || typeof d.locale !== 'function' || d.__avtopasportUz) return d;
                    var original = d.locale;
                    d.locale = function (preset, object, isLocal) {
                        if (preset && typeof preset === 'object' && preset.name === 'en') {
                            return original.call(this, uz, object, isLocal);
                        }
                        return original.apply(this, arguments);
                    };
                    d.__avtopasportUz = true;
                    return d;
                }
                var current = patch(window.dayjs);
                try {
                    Object.defineProperty(window, 'dayjs', {
                        configurable: true,
                        get: function () { return current; },
                        set: function (value) { current = patch(value); }
                    });
                } catch (e) {}
            })();
            </script>
            HTML);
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

        // Xaridor havolasi: IP uchun 300/daqiqa. Hakaton zali / ofis bitta Wi-Fi (bitta IP) orqasida bo'lishi mumkin —
        // 60/daq butun zalni bloklardi. Token 32 bayt, taxmin qilib bo'lmaydi; limit faqat ortiqcha yuklamadan himoya.
        RateLimiter::for('share-public', static function (Request $request): Limit {
            return Limit::perMinute(300)->by('share-public|'.$request->ip());
        });

        // Ro'yxatdan o'tish: bitta IP'dan soatiga 100 ta (umumiy Wi-Fi'dagi zal) + bitta telefonga soatiga 5 urinish.
        RateLimiter::for('register', static function (Request $request): array {
            $phone = preg_replace('/\D+/', '', (string) $request->input('phone', '')) ?? '';

            return [
                Limit::perHour(100)->by('register|ip|'.$request->ip()),
                Limit::perHour(5)->by('register|phone|'.$phone),
            ];
        });
    }
}
