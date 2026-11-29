<?php

declare(strict_types=1);

use App\Actions\Sharing\CreateShareLink;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
});

it('standart til — o\'zbekcha, ru lug\'ati yuklanmaydi', function (): void {
    $this->get('/login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'uz')
            ->where('locales', ['uz', 'ru'])
            ->where('localeUrls.uz', '/login?lang=uz')
            ->where('localeUrls.ru', '/login?lang=ru'));

    expect(app()->getLocale())->toBe('uz');
});

it('/ru — ruscha landing, tarjimalar bilan', function (): void {
    $this->get('/ru')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('locale', 'ru')
            ->where('localeUrls', ['uz' => '/', 'ru' => '/ru'])
            ->where('translations.Kirish', 'Войти')
            ->has('translations.Garaj'));
});

it('/ landing doim o\'zbekcha (Accept-Language ru bo\'lsa ham), cookie ru bo\'lsa /ru ga yo\'naltiradi', function (): void {
    $this->withHeader('Accept-Language', 'ru-RU,ru;q=0.9')
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'uz'));

    $this->withCookie(SetLocale::COOKIE, 'ru')->get('/')->assertRedirect('/ru');
    $this->get('/?lang=ru')->assertRedirect('/ru')->assertCookie(SetLocale::COOKIE, 'ru');
    $this->get('/ru?lang=uz')->assertRedirect('/?lang=uz')->assertCookie(SetLocale::COOKIE, 'uz');
});

it('SetLocale ustuvorligi: prefiks > ?lang > users.locale > cookie > Accept-Language > uz', function (): void {
    $resolve = static function (string $uri, array $cookies = [], array $server = [], ?User $user = null): array {
        $request = Request::create($uri, 'GET', [], $cookies, [], $server);
        if (! isset($server['HTTP_ACCEPT_LANGUAGE'])) {
            $request->headers->remove('Accept-Language');
        }
        if ($user !== null) {
            $request->setUserResolver(static fn () => $user);
        }

        return SetLocale::resolve($request);
    };

    expect($resolve('/ru', ['locale' => 'uz']))->toBe(['ru', 'prefix'])
        ->and($resolve('/garage?lang=ru', ['locale' => 'uz']))->toBe(['ru', 'query'])
        ->and($resolve('/garage?lang=xx'))->toBe(['uz', 'default'])
        ->and($resolve('/garage', ['locale' => 'ru']))->toBe(['ru', 'cookie'])
        ->and($resolve('/garage', [], ['HTTP_ACCEPT_LANGUAGE' => 'ru-RU,ru;q=0.9,en;q=0.8']))->toBe(['ru', 'header'])
        ->and($resolve('/garage', [], ['HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9']))->toBe(['uz', 'header'])
        ->and($resolve('/garage'))->toBe(['uz', 'default']);

    $ru = User::factory()->create();
    $ru->forceFill(['locale' => 'ru'])->save();
    $uz = User::factory()->create();
    $uz->forceFill(['locale' => 'uz'])->save();

    // users.locale cookie va brauzerdan ustun; ?lang esa undan ham ustun.
    expect($resolve('/garage', ['locale' => 'uz'], ['HTTP_ACCEPT_LANGUAGE' => 'uz'], $ru))->toBe(['ru', 'user'])
        ->and($resolve('/garage', ['locale' => 'ru'], [], $uz))->toBe(['uz', 'user'])
        ->and($resolve('/garage?lang=ru', [], [], $uz))->toBe(['ru', 'query']);
});

it('?lang=ru sahifani ruscha ochadi va cookie yozadi', function (): void {
    $this->get('/login?lang=ru')
        ->assertOk()
        ->assertCookie(SetLocale::COOKIE, 'ru')
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'ru')->where('translations.Parol', 'Пароль'));

    $this->withCookie(SetLocale::COOKIE, 'ru')
        ->get('/register')
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'ru'));
});

it('POST /locale — mehmonda cookie, kirganda users.locale ham saqlanadi', function (): void {
    $this->from('/login')
        ->post('/locale', ['locale' => 'ru'])
        ->assertRedirect('/login')
        ->assertCookie(SetLocale::COOKIE, 'ru');

    $user = User::factory()->create();

    $this->actingAs($user)
        ->from('/garage?lang=uz&tab=1')
        ->post('/locale', ['locale' => 'ru'])
        ->assertRedirect('/garage?tab=1')
        ->assertCookie(SetLocale::COOKIE, 'ru');

    expect($user->fresh()?->locale)->toBe('ru');

    // Keyingi so'rovda (cookie'siz ham) profil tili ishlaydi.
    $this->actingAs($user->fresh())
        ->get('/garage')
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'ru'));

    $this->post('/locale', ['locale' => 'de'])->assertSessionHasErrors('locale');
});

it('POST /locale landing\'da tilning o\'z manziliga qaytaradi', function (): void {
    $this->from('/')->post('/locale', ['locale' => 'ru'])->assertRedirect('/ru');
    $this->from('/ru')->post('/locale', ['locale' => 'uz'])->assertRedirect('/');
});

it('login xatosi va validatsiya ruscha', function (): void {
    User::factory()->create(['phone' => '+998901112233', 'password' => 'secret-pass']);

    $this->withCookie(SetLocale::COOKIE, 'ru')
        ->from('/login')
        ->post('/login', ['phone' => '+998901112233', 'password' => 'wrong-pass'])
        ->assertSessionHasErrors(['phone' => 'Неверный номер телефона или пароль.']);

    // O'zbekcha (standart) — o'zgarmagan.
    $this->defaultCookies = [];
    $this->from('/login')
        ->post('/login', ['phone' => '+998901112233', 'password' => 'wrong-pass'])
        ->assertSessionHasErrors(['phone' => 'Telefon raqami yoki parol noto‘g‘ri.']);
});

it('ruscha flash xabar va kirishda til profilga yoziladi', function (): void {
    $user = User::factory()->create(['phone' => '+998901112244', 'password' => 'secret-pass']);

    $this->withCookie(SetLocale::COOKIE, 'ru')
        ->post('/login', ['phone' => '+998901112244', 'password' => 'secret-pass'])
        ->assertRedirect('/garage');

    expect($user->fresh()?->locale)->toBe('ru');

    ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
    $owner->forceFill(['locale' => 'ru'])->save();

    $this->actingAs($owner)
        ->post(route('shares.store', $vehicle->public_id), ['days' => 7])
        ->assertSessionHas('success', 'Ссылка создана. Скопируйте её сейчас — позже она не будет показана.');
});

it('xaridor hisoboti ?lang=ru bilan ruscha, xato sahifasi ham', function (): void {
    ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
    ['token' => $token] = app(CreateShareLink::class)->handle($owner, $vehicle, 7, null);

    $this->get('/s/'.$token.'?lang=ru')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Public/Share')->where('locale', 'ru'));

    $this->withCookie(SetLocale::COOKIE, 'ru')
        ->get('/bu-sahifa-yoq')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('locale', 'ru'));
});

it('ru.json to\'g\'ri JSON va o\'zbekcha kalitlar soni yetarli', function (): void {
    $ru = json_decode((string) file_get_contents(lang_path('ru.json')), true, flags: JSON_THROW_ON_ERROR);

    expect($ru)->toBeArray()
        ->and(count($ru))->toBeGreaterThan(400)
        ->and(__('Kirish', [], 'ru'))->toBe('Войти')
        ->and(trans_choice(':count daqiqadan', 5, ['count' => 5], 'ru'))->toBe('5 минут')
        ->and(trans_choice(':count daqiqadan', 2, ['count' => 2], 'ru'))->toBe('2 минуты')
        ->and(trans_choice(':count daqiqadan', 5, ['count' => 5], 'uz'))->toBe('5 daqiqadan');
});
