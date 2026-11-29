<?php

declare(strict_types=1);

use App\Enums\PlatformRole;
use App\Enums\VisitStatus;
use App\Enums\WorkshopRole;
use App\Filament\Workshop\Pages\FindVehicle as FindVehiclePage;
use App\Filament\Workshop\Tenancy\RegisterWorkshop;
use App\Filament\Workshop\Widgets\MonthlyVisitsChart;
use App\Http\Resources\VisitResource;
use App\Models\Dispute;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\WorkshopMember;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Livewire\Livewire;

/*
 * E2E (tests/e2e/lifecycle.mjs — noldan kelgan foydalanuvchilarning to'liq hayotiy sikli) saralashida
 * topilgan ilova xatolari.
 */

describe('FR-4.4 — taklif orqali ro\'yxatdan o\'tgan usta ustaxonaga ulanganini darhol biladi', function (): void {
    it('ro\'yxatdan o\'tish xabarida ulangan ustaxona nomi bor', function (): void {
        ['workshop' => $workshop, 'admin' => $admin] = makeWorkshop();
        WorkshopMember::query()->create([
            'workshop_id' => $workshop->getKey(),
            'user_id' => null,
            'invited_phone' => '+998971234567',
            'role' => WorkshopRole::Mechanic,
            'active' => true,
            'invited_by' => $admin->getKey(),
        ]);

        $this->post('/register', ['name' => 'Jasur Qosimov', 'phone' => '97 123 45 67', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertRedirect('/garage')
            ->assertSessionHas('success', fn (string $m): bool => str_contains($m, 'Xush kelibsiz, Jasur Qosimov!')
                && str_contains($m, '«'.$workshop->name.'»')
                && str_contains($m, 'Profil → Panellar'));

        $user = User::query()->where('phone', '+998971234567')->firstOrFail();
        expect(WorkshopMember::query()->where('workshop_id', $workshop->getKey())->where('user_id', $user->getKey())->value('active'))->toBeTrue();
    });

    it('taklifsiz oddiy ro\'yxatdan o\'tishda ustaxona haqida gap yo\'q', function (): void {
        $this->post('/register', ['name' => 'Dilshod Ergashev', 'phone' => '97 765 43 21', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertRedirect('/garage')
            ->assertSessionHas('success', 'Xush kelibsiz, Dilshod Ergashev! Hisobingiz yaratildi.');
    });

    it('tasdiq kutayotgan (faolsiz) admin taklifi "qo\'shildingiz" deb aytilmaydi', function (): void {
        ['workshop' => $workshop, 'admin' => $admin] = makeWorkshop();
        WorkshopMember::query()->create([
            'workshop_id' => $workshop->getKey(),
            'user_id' => null,
            'invited_phone' => '+998971112233',
            'role' => WorkshopRole::Admin,
            'active' => true,
            'invited_by' => $admin->getKey(),
        ]);

        $this->post('/register', ['name' => 'Admin Nomzod', 'phone' => '97 111 22 33', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertSessionHas('success', 'Xush kelibsiz, Admin Nomzod! Hisobingiz yaratildi.');
    });
});

it('Oylik tashriflar grafigi: y o\'qi butun sonlar (bo\'sh ustaxonada 0.2, 0.4… emas)', function (): void {
    $widget = new MonthlyVisitsChart;
    $options = (fn (): array => $this->getOptions())->call($widget);

    expect(data_get($options, 'scales.y.ticks.precision'))->toBe(0)
        ->and(data_get($options, 'scales.y.beginAtZero'))->toBeTrue()
        ->and(data_get($options, 'scales.y.suggestedMax'))->toBeGreaterThanOrEqual(1);
});

describe('FR-3.6 — oldingi egasining nizo matni yangi egaga ko\'rinmaydi', function (): void {
    beforeEach(function (): void {
        ['vehicle' => $this->vehicle, 'owner' => $this->previous] = makeOwnedVehicle();
        ['workshop' => $workshop] = makeWorkshop();
        $this->visit = makeVisit(['vehicle_id' => $this->vehicle->getKey(), 'workshop_id' => $workshop->getKey()], VisitStatus::Confirmed);
        $this->dispute = Dispute::factory()->responded()->create([
            'service_visit_id' => $this->visit->getKey(),
            'opened_by_user_id' => $this->previous->getKey(),
            'reason' => 'Dilshod: tormoz kolodkalari almashtirilmagan, tel 97 123 45 67',
        ]);
        $this->current = User::factory()->create();
    });

    $payload = function (User $viewer): array {
        $request = Request::create('/garage');
        $request->setUserResolver(static fn (): User => $viewer);

        return VisitResource::listFor(
            ServiceVisit::query()->with(VisitResource::RELATIONS)->whereKey($this->visit->getKey())->get(),
            VisitResource::VARIANT_OWNER,
            $request,
        )[0]['dispute'];
    };

    it('nizoni ochgan egasi o\'z matnini ko\'radi', function () use ($payload): void {
        $d = $payload->call($this, $this->previous);

        expect($d['reason'])->toContain('tormoz kolodkalari')
            ->and($d['opened_by_previous_owner'])->toBeFalse();
    });

    it('yangi ega: matn null, holat/ustaxona javobi saqlanadi', function () use ($payload): void {
        $d = $payload->call($this, $this->current);

        expect($d['reason'])->toBeNull()
            ->and($d['opened_by_previous_owner'])->toBeTrue()
            ->and($d['status'])->toBe('workshop_responded')
            ->and($d['workshop_response'])->not->toBeNull()
            ->and(json_encode($d))->not->toContain('97 123 45 67');
    });

    it('moderator matnni ko\'radi (TZ §4)', function () use ($payload): void {
        $moderator = User::factory()->create(['platform_role' => PlatformRole::Moderator]);

        expect($payload->call($this, $moderator)['reason'])->toContain('tormoz kolodkalari');
    });
});

describe('validatsiya xabarlarida qisqartma yorliq buzilmaydi ("sTIR", "vIN" emas)', function (): void {
    it('ustaxona ro\'yxatdan o\'tkazish: STIR 8 raqam → "STIR 9 ta belgidan…"', function (): void {
        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel(Filament::getPanel('workshop'));

        $component = Livewire::test(RegisterWorkshop::class)
            ->fillForm(['name' => 'Sinov', 'stir' => '12345678', 'phone' => '+998712345678', 'city' => 'Toshkent', 'address' => 'Manzil 1'])
            ->call('register')
            ->assertHasFormErrors(['stir']);

        $message = (string) collect($component->errors()->get('data.stir'))->first();
        expect($message)->toStartWith('STIR ')->not->toContain('sTIR');
    });

    it('yangi pasport: VIN bo\'sh → "VIN maydoni…"; oddiy yorliq (Marka) Filament odatiday', function (): void {
        ['workshop' => $workshop, 'mechanic' => $mechanic] = makeWorkshop();
        $this->actingAs($mechanic);
        Filament::setCurrentPanel(Filament::getPanel('workshop'));
        Filament::setTenant($workshop);

        $component = Livewire::test(FindVehiclePage::class)
            ->set('q', 'ZZZ999')
            ->call('search')
            ->callAction('createVehicle', data: ['vin' => '', 'brand' => '', 'model' => 'X', 'year' => 2020, 'color' => 'Oq'])
            ->assertHasFormErrors(['vin', 'brand']);

        $errors = collect($component->errors()->toArray())->flatten()->implode(' | ');
        expect($errors)->toContain('VIN maydoni')->not->toContain('vIN')
            ->and($errors)->toContain('marka maydoni');
    });
});
