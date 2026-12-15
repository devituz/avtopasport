<?php

declare(strict_types=1);

use App\Enums\PlatformRole;
use App\Filament\Admin\Pages\Prices;
use App\Models\User;
use App\Support\Pricing;
use Filament\Facades\Filament;
use Livewire\Livewire;

it('starts free and shows prices on the landing page', function (): void {
    expect(Pricing::all())->toBe(['bank_report' => 0, 'premium' => 0]);

    $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->where('prices.bank_report', 0)->where('prices.premium', 0));
});

it('lets only a super admin change prices', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $moderator = User::factory()->create(['platform_role' => PlatformRole::Moderator]);
    $this->actingAs($moderator);
    expect(Prices::canAccess())->toBeFalse();

    $admin = User::factory()->create(['platform_role' => PlatformRole::SuperAdmin]);
    $this->actingAs($admin);
    expect(Prices::canAccess())->toBeTrue();

    Livewire::test(Prices::class)
        ->fillForm(['bank_report' => 15_000, 'premium' => 29_000, 'access_hours' => 24])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Pricing::all())->toBe(['bank_report' => 15_000, 'premium' => 29_000]);
    $this->get('/')->assertInertia(fn ($page) => $page->where('prices.bank_report', 15_000));
});
