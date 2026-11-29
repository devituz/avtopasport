<?php

declare(strict_types=1);

use App\Actions\Workshops\CreateWorkshop;
use App\Enums\PlatformRole;
use App\Enums\ServiceCategory;
use App\Enums\TrustLevel;
use App\Enums\VisitStatus;
use App\Exceptions\DomainException;
use App\Models\User;
use App\Notifications\VisitConfirmed;
use Illuminate\Support\Facades\App;

/*
 * Filament panellari va domen matnlari: uz (standart) + ru. Kalit — o'zbekcha matn, ru — lang/panels/ru.json.
 */

it('admin paneli ru foydalanuvchiga ruscha: sarlavha, navigatsiya guruhi, til almashtirgich', function (): void {
    $admin = User::factory()->create(['platform_role' => PlatformRole::SuperAdmin]);
    $admin->forceFill(['locale' => 'ru'])->save();

    $this->actingAs($admin)->get('/admin/vehicles')
        ->assertOk()
        ->assertSee('Автомобили')
        ->assertSee('Реестр')
        ->assertSee('Модерация')
        ->assertSee('Русский')
        ->assertSeeHtml('lang="ru"')
        ->assertDontSee('Moderatsiya');
});

it('admin paneli standart (uz) — o\'zbekcha qoladi', function (): void {
    $admin = User::factory()->create(['platform_role' => PlatformRole::SuperAdmin]);

    $this->actingAs($admin)->get('/admin/vehicles')
        ->assertOk()
        ->assertSee('Mashinalar')
        ->assertSee('Moderatsiya')
        ->assertDontSee('Автомобили');
});

it('ustaxona paneli: tashriflar ro\'yxati ru da ruscha, ?lang=ru cookie bilan ham', function (): void {
    ['workshop' => $workshop, 'admin' => $admin] = makeWorkshop();
    makeVisit(['workshop_id' => $workshop->getKey(), 'created_by_user_id' => $admin->getKey()], VisitStatus::Confirmed);

    $this->actingAs($admin)->get("/workshop/{$workshop->slug}/visits?lang=ru")
        ->assertOk()
        ->assertSee('Визиты')
        ->assertSee('Работа')
        ->assertSee('Подтверждён')
        ->assertCookie('locale', 'ru')
        ->assertDontSee('Tashriflar');

    $this->actingAs($admin)->withCookie('locale', 'ru')->get("/workshop/{$workshop->slug}/find-vehicle")
        ->assertOk()
        ->assertSee('VIN или госномер');

    $this->actingAs($admin)->withCookie('locale', 'uz')->get("/workshop/{$workshop->slug}/visits")
        ->assertOk()
        ->assertSee('Tashriflar');
});

it('kirish sahifalarida til almashtirgich bor va POST /locale panelga qaytaradi', function (): void {
    $this->get('/workshop/login')->assertOk()->assertSee('Русский')->assertSee(route('locale.update'), false);
    $this->get('/admin/login')->assertOk()->assertSee('O‘zbekcha');

    $user = User::factory()->create(['platform_role' => PlatformRole::SuperAdmin]);

    $this->actingAs($user)
        ->from('/admin/vehicles')
        ->post('/locale', ['locale' => 'ru'])
        ->assertRedirect('/admin/vehicles');

    expect($user->fresh()?->locale)->toBe('ru');
});

it('enum label\'lari joriy tilda', function (): void {
    expect(VisitStatus::Confirmed->label())->toBe('Tasdiqlangan')
        ->and(TrustLevel::High->label())->toBe('Yuqori ishonch');

    App::setLocale('ru');

    expect(VisitStatus::Confirmed->label())->toBe('Подтверждён')
        ->and(VisitStatus::Draft->label())->toBe('Черновик')
        ->and(TrustLevel::High->label())->not->toBe('Yuqori ishonch');

    foreach (ServiceCategory::cases() as $case) {
        expect($case->label())->toMatch('/\p{Cyrillic}/u');
    }
});

it('DomainException xabari ru da ruscha', function (): void {
    $owner = User::factory()->create();
    App::setLocale('ru');

    expect(fn () => app(CreateWorkshop::class)->handle($owner, ['name' => '  ', 'stir' => '123456789']))
        ->toThrow(DomainException::class, 'Введите название СТО.');
});

it('bildirishnoma oluvchining tilida yoziladi (ru va uz)', function (): void {
    ['vehicle' => $vehicle, 'owner' => $ruOwner] = makeOwnedVehicle();
    $ruOwner->forceFill(['locale' => 'ru'])->save();
    $visit = makeVisit(['vehicle_id' => $vehicle->getKey()], VisitStatus::Confirmed);

    $uzOwner = User::factory()->create();

    // Joriy so'rov tili boshqacha bo'lsa ham — oluvchining tili.
    App::setLocale('uz');
    $ruOwner->notify(new VisitConfirmed($visit));
    App::setLocale('ru');
    $uzOwner->notify(new VisitConfirmed($visit));

    expect($ruOwner->notifications()->first()?->data['title'])->toBe('Новая запись об обслуживании подтверждена')
        ->and($uzOwner->notifications()->first()?->data['title'])->toBe('Yangi xizmat yozuvi tasdiqlandi')
        ->and($ruOwner->notifications()->first()?->data['actions'][0]['label'] ?? null)->not->toBe('Ko‘rish');
});

it('users.locale tanlanmagan (select) modelda ham preferredLocale xatosiz', function (): void {
    $user = User::factory()->create();
    $user->forceFill(['locale' => 'ru'])->save();

    $partial = User::query()->select(['id', 'name'])->findOrFail($user->getKey());

    expect($partial->preferredLocale())->toBe('uz')
        ->and($partial->locale)->toBeNull()
        ->and($user->fresh()?->preferredLocale())->toBe('ru')
        ->and(User::factory()->make()->preferredLocale())->toBe('uz');
});
