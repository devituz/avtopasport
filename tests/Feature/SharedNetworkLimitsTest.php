<?php

declare(strict_types=1);

use App\Filament\Workshop\Pages\Auth\Login as WorkshopLogin;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

// Hakaton zali / ofis: ko'p odam bitta Wi-Fi (bitta IP) orqasida. Limitlar begonalarni bir-biriga bog'lamasligi kerak,
// lekin bitta raqamga parol terib ko'rish (brute force) baribir cheklanadi.

beforeEach(function (): void {
    $this->withoutVite();
    RateLimiter::clear('register|ip|127.0.0.1');
});

it('bitta IP\'dan 10 dan ortiq odam ro\'yxatdan o\'ta oladi (umumiy Wi-Fi)', function (): void {
    for ($i = 0; $i < 12; $i++) {
        auth()->logout();
        $phone = sprintf('+998977%06d', 100 + $i);

        $this->post(route('register'), [
            'name' => "Mehmon {$i}",
            'phone' => $phone,
            'password' => 'yaxshi-parol-123',
            'password_confirmation' => 'yaxshi-parol-123',
        ])->assertStatus(302)->assertSessionHasNoErrors();

        expect(User::query()->where('phone', $phone)->exists())->toBeTrue();
    }
});

it('bitta telefonga ro\'yxatdan o\'tish urinishlari soatiga 5 ta bilan cheklanadi', function (): void {
    $payload = ['name' => 'X', 'phone' => '+998977999999', 'password' => 'qisqa', 'password_confirmation' => 'qisqa'];

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('register'), $payload)->assertStatus(302);
    }

    $this->post(route('register'), $payload)->assertStatus(429);
});

it('xaridor havolasi bitta IP\'dan daqiqasiga 60 dan ko\'p ochila oladi', function (): void {
    for ($i = 0; $i < 80; $i++) {
        $status = $this->get('/s/mavjud-bolmagan-token-'.$i)->getStatusCode();
        expect($status)->not->toBe(429);
    }
});

it('Filament login limiti telefon bo\'yicha: bir odamning xatolari boshqasini bloklamaydi', function (): void {
    Filament::setCurrentPanel('workshop');
    $good = User::factory()->create(['phone' => '+998977000001', 'password' => 'togri-parol-1']);

    // Begona odam bir xil IP'dan 6 marta xato parol teradi.
    for ($i = 0; $i < 6; $i++) {
        Livewire::test(WorkshopLogin::class)
            ->set('data.phone', '+998977000002')
            ->set('data.password', 'notogri')
            ->call('authenticate');
    }

    // Shu IP'dagi boshqa odam muammosiz kiradi.
    Livewire::test(WorkshopLogin::class)
        ->set('data.phone', $good->phone)
        ->set('data.password', 'togri-parol-1')
        ->call('authenticate')
        ->assertHasNoErrors();

    expect(auth()->id())->toBe($good->id);
});

it('Filament login: bitta telefonga 5 tadan ko\'p urinish bloklanadi', function (): void {
    Filament::setCurrentPanel('workshop');
    User::factory()->create(['phone' => '+998977000003', 'password' => 'togri-parol-1']);

    for ($i = 0; $i < 5; $i++) {
        Livewire::test(WorkshopLogin::class)
            ->set('data.phone', '+998977000003')
            ->set('data.password', 'notogri')
            ->call('authenticate');
    }

    // 6-urinish to'g'ri parol bilan ham o'tmaydi — limit ishladi.
    Livewire::test(WorkshopLogin::class)
        ->set('data.phone', '+998977000003')
        ->set('data.password', 'togri-parol-1')
        ->call('authenticate');

    expect(auth()->check())->toBeFalse();
});
