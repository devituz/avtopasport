<?php

declare(strict_types=1);

use App\Filament\Workshop\Resources\ServiceVisits\Pages\CreateServiceVisit;
use App\Models\ServiceItem;
use App\Support\JobTemplates;
use Filament\Facades\Filament;
use Livewire\Livewire;

it('finds the closest templates even with typos, cyrillic or russian words', function (string $query, string $expected): void {
    app()->setLocale('uz');

    expect(array_key_first(JobTemplates::search($query)))->toBe($expected);
})->with([
    ['moy filtr', 'oil_filter'],
    ['kolodka old', 'front_pads'],
    ['kolotka', 'front_pads'],
    ['grm', 'timing_belt'],
    ['akumlyator', 'battery'],
    ['масло', 'oil_filter'],
    ['колодки задние', 'rear_pads'],
    ['razval', 'alignment'],
    ['antifris', 'coolant'],
    ['shrus', 'cv_joint'],
]);

it('always returns something closest and fills fields from a template', function (): void {
    expect(JobTemplates::search('zzzqqq'))->not->toBeEmpty()
        ->and(JobTemplates::search(''))->not->toBeEmpty()
        ->and(JobTemplates::get('oil_filter'))->toMatchArray(['category' => 'engine_oil', 'action' => 'replaced'])
        ->and(JobTemplates::get('nope'))->toBeNull();
});

it('usta faqat tayyor ishni tanlab tashrif saqlaydi — qolgan maydonlar o‘zi to‘ladi', function (): void {
    ['workshop' => $workshop, 'mechanic' => $mechanic] = makeWorkshop();
    ['vehicle' => $vehicle] = makeOwnedVehicle();
    $this->actingAs($mechanic);
    Filament::setCurrentPanel(Filament::getPanel('workshop'));
    Filament::setTenant($workshop);

    $component = Livewire::withQueryParams(['vehicle' => $vehicle->public_id])
        ->test(CreateServiceVisit::class)
        ->fillForm(['visit_date' => today()->toDateString(), 'odometer_km' => 87_500]);

    $key = array_key_first($component->get('data.items'));

    $component->set("data.items.{$key}.template", 'front_pads')
        ->assertSet("data.items.{$key}.category", 'brakes')
        ->assertSet("data.items.{$key}.action", 'replaced')
        ->call('create')
        ->assertHasNoFormErrors();

    $item = ServiceItem::query()->sole();
    expect($item->category->value)->toBe('brakes')
        ->and($item->description)->toBe('Old tormoz kolodkalari almashtirildi')
        ->and($item->part_name)->toBe('Old tormoz kolodkalari')
        ->and($item->next_service_km)->toBe(30_000);
});
