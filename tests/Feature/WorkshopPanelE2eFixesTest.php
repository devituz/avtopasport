<?php

declare(strict_types=1);

use App\Actions\Workshops\ChangeMemberRole;
use App\Enums\DisputeStatus;
use App\Enums\VisitStatus;
use App\Enums\WorkshopRole;
use App\Enums\WorkshopStatus;
use App\Exceptions\DomainException;
use App\Filament\Workshop\Pages\FindVehicle as FindVehiclePage;
use App\Filament\Workshop\Resources\Disputes\Pages\ViewDispute;
use App\Filament\Workshop\Resources\Members\Pages\ListMembers;
use App\Filament\Workshop\Resources\ServiceVisits\Pages\ListServiceVisits;
use App\Filament\Workshop\Resources\ServiceVisits\Pages\ViewServiceVisit;
use App\Filament\Workshop\Resources\Vehicles\VehicleResource;
use App\Filament\Workshop\Support\VehicleHistory;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\ServiceEvidence;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePlate;
use App\Models\Workshop;
use App\Models\WorkshopMember;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

/*
 * E2E (tests/e2e/roles-workshop.mjs) saralashida topilgan haqiqiy ilova xatolari — Workshop paneli.
 */

function actInWorkshop(Workshop $workshop, User $user): void
{
    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('workshop'));
    Filament::setTenant($workshop);
}

/* ------------------------------------------------------------------ FR-6.3: o'z yozuvlari grant'siz ham */

describe('FR-6.3 — o\'z ustaxonasi yozuvlari tarix yopiq bo\'lsa ham ko\'rinadi', function (): void {
    beforeEach(function (): void {
        ['vehicle' => $this->vehicle] = makeOwnedVehicle();
        ['workshop' => $this->home, 'mechanic' => $this->mechanic] = makeWorkshop();
        ['workshop' => $this->other] = makeWorkshop();

        $this->own = makeVisit(['vehicle_id' => $this->vehicle->getKey(), 'workshop_id' => $this->home->getKey(), 'odometer_km' => 18_200], VisitStatus::Confirmed);
        $this->ownDraft = makeVisit(['vehicle_id' => $this->vehicle->getKey(), 'workshop_id' => $this->home->getKey(), 'odometer_km' => 19_900]);
        $this->foreign = makeVisit(['vehicle_id' => $this->vehicle->getKey(), 'workshop_id' => $this->other->getKey(), 'odometer_km' => 36_900], VisitStatus::Confirmed);
    });

    it('VehicleHistory::ownVisits faqat shu ustaxonaniki (qoralama bilan), boshqasiniki yo\'q', function (): void {
        $ids = VehicleHistory::ownVisits($this->vehicle, $this->home)->modelKeys();

        expect($ids)->toEqualCanonicalizing([$this->own->getKey(), $this->ownDraft->getKey()])
            ->and(VehicleHistory::allowed($this->vehicle, $this->home))->toBeFalse();
    });

    it('FindVehicle: "Tarix yopiq" + "Bizning yozuvlar" (o\'z probegi), boshqa ustaxona yozuvi yo\'q', function (): void {
        $this->actingAs($this->mechanic)
            ->get("/workshop/{$this->home->slug}/find-vehicle?q={$this->vehicle->vin}")
            ->assertOk()
            ->assertSee('Tarix yopiq')
            ->assertSee('Bizning yozuvlar')
            ->assertSee('18 200 km')
            ->assertSee('19 900 km')
            ->assertDontSee('36 900')
            ->assertDontSee($this->other->name)
            ->assertDontSee('Xizmat tarixi');
    });

    it('FindVehicle: o\'z yozuvi yo\'q ustaxonada "Bizning yozuvlar" bo\'limi chiqmaydi', function (): void {
        ['workshop' => $third, 'mechanic' => $m] = makeWorkshop();

        $this->actingAs($m)
            ->get("/workshop/{$third->slug}/find-vehicle?q={$this->vehicle->vin}")
            ->assertOk()
            ->assertSee('Tarix yopiq')
            ->assertDontSee('Bizning yozuvlar')
            ->assertDontSee('18 200')
            ->assertDontSee('36 900');
    });

    it('Mashinalar → Ko\'rish: o\'z yozuvlari ro\'yxati, boshqa ustaxonaniki yo\'q', function (): void {
        $this->actingAs($this->mechanic)
            ->get("/workshop/{$this->home->slug}/vehicles/{$this->vehicle->public_id}")
            ->assertOk()
            ->assertSee('Tarix yopiq')
            ->assertSee('Bizning yozuvlar')
            ->assertSee('18 200')
            ->assertSee("/workshop/{$this->home->slug}/visits/{$this->own->public_id}", false)
            ->assertDontSee('36 900')
            ->assertDontSee($this->other->name);
    });
});

/* ------------------------------------------------------------------ Pasport yaratish: band VIN va check-digit */

describe('FindVehicle → yangi pasport', function (): void {
    beforeEach(function (): void {
        ['workshop' => $this->workshop, 'mechanic' => $this->mechanic] = makeWorkshop();
        actInWorkshop($this->workshop, $this->mechanic);
        $this->data = ['brand' => 'Chevrolet', 'model' => 'Cobalt', 'year' => 2020, 'color' => 'Oq'];
    });

    it('band VIN — maydon ostida aniq xabar, umumiy "Amal bajarilmadi" emas, dublikat yo\'q', function (): void {
        ['vehicle' => $taken] = makeOwnedVehicle();

        Livewire::test(FindVehiclePage::class)
            ->set('q', 'ZZZ999')
            ->call('search')
            ->callAction('createVehicle', data: [...$this->data, 'vin' => strtolower($taken->vin)])
            ->assertHasFormErrors(['vin' => FindVehiclePage::VIN_TAKEN_MESSAGE])
            ->assertNotNotified('Amal bajarilmadi');

        expect(Vehicle::query()->where('vin', $taken->vin)->count())->toBe(1);
    });

    it('band davlat raqami ham maydon ostida rad etiladi', function (): void {
        ['vehicle' => $other] = makeOwnedVehicle();
        VehiclePlate::factory()->create(['vehicle_id' => $other->getKey(), 'plate' => '01A777BC', 'valid_to' => null]);

        Livewire::test(FindVehiclePage::class)
            ->set('q', 'ZZZ999')
            ->call('search')
            ->callAction('createVehicle', data: [...$this->data, 'vin' => 'XWBJA69V9KA000777', 'plate' => '01 a 777 bc'])
            ->assertHasFormErrors(['plate']);

        expect(Vehicle::query()->where('vin', 'XWBJA69V9KA000777')->exists())->toBeFalse();
    });

    it('Shimoliy Amerika VIN, nazorat belgisi mos emas → yaratiladi, lekin ogohlantirish bilan (FR-2.1)', function (): void {
        // 1HGCM82633A004352 — to'g'ri; 9-belgini buzamiz.
        $vin = '1HGCM82623A004352';

        Livewire::test(FindVehiclePage::class)
            ->set('q', $vin)
            ->call('search')
            ->callAction('createVehicle', data: [...$this->data, 'vin' => $vin])
            ->assertHasNoFormErrors()
            ->assertNotified('Pasport yaratildi — VIN ni tekshiring');

        expect(Vehicle::query()->where('vin', $vin)->exists())->toBeTrue();
    });

    it('nazorat belgisi tekshirilmaydigan VIN (XWB…) — oddiy muvaffaqiyat xabari', function (): void {
        Livewire::test(FindVehiclePage::class)
            ->set('q', 'XWBJA69V0KA000888')
            ->call('search')
            ->callAction('createVehicle', data: [...$this->data, 'vin' => 'XWBJA69V0KA000888'])
            ->assertHasNoFormErrors()
            ->assertNotified('Pasport yaratildi');
    });
});

/* ------------------------------------------------------------------ Tashrif ko'rish: dalil miniatyuralari, tuzatish havolasi */

describe('tashrif ko\'rish sahifasi', function (): void {
    beforeEach(function (): void {
        ['workshop' => $this->workshop, 'admin' => $this->admin] = makeWorkshop();
    });

    it('rasm dalillari <img> miniatyura (evidence.show orqali), PDF uchun rasm yo\'q', function (): void {
        $visit = makeVisit(['workshop_id' => $this->workshop->getKey()]);
        $photo = ServiceEvidence::factory()->create(['service_visit_id' => $visit->getKey()]);
        $pdf = ServiceEvidence::factory()->create(['service_visit_id' => $visit->getKey(), 'mime' => 'application/pdf', 'original_name' => 'chek.pdf']);

        $html = $this->actingAs($this->admin)
            ->get("/workshop/{$this->workshop->slug}/visits/{$visit->public_id}")
            ->assertOk()
            ->getContent();

        $photoUrl = route('evidence.show', ['evidence' => $photo->public_id]);
        $pdfUrl = route('evidence.show', ['evidence' => $pdf->public_id]);

        expect($html)->toMatch('~<img[^>]+src="'.preg_quote(e($photoUrl), '~').'"~')
            ->and($html)->not->toMatch('~<img[^>]+src="'.preg_quote(e($pdfUrl), '~').'"~')
            ->and($html)->toContain(e($pdfUrl));
    });

    it('asl yozuvda tuzatish yozuviga havola bor, "Tuzatish kiritish" tugmasi esa yashirin', function (): void {
        $original = makeVisit(['workshop_id' => $this->workshop->getKey()], VisitStatus::Confirmed);
        $correction = makeVisit(['workshop_id' => $this->workshop->getKey(), 'vehicle_id' => $original->vehicle_id, 'amends_visit_id' => $original->getKey()]);

        $this->actingAs($this->admin)
            ->get("/workshop/{$this->workshop->slug}/visits/{$original->public_id}")
            ->assertOk()
            ->assertSee("/workshop/{$this->workshop->slug}/visits/{$correction->public_id}", false)
            ->assertSee('Tuzatish yozuvini ko‘rish');

        actInWorkshop($this->workshop, $this->admin);

        Livewire::test(ViewServiceVisit::class, ['record' => $original->public_id])
            ->assertActionHidden('createCorrection');

        $other = makeVisit(['workshop_id' => $this->workshop->getKey()], VisitStatus::Confirmed);

        Livewire::test(ViewServiceVisit::class, ['record' => $other->public_id])
            ->assertActionVisible('createCorrection');
    });
});

/* ------------------------------------------------------------------ Tashriflar jadvali: anomaliya filtri */

it('Tashriflar jadvali: "Probeg anomaliyasi" filtri faqat anomaliyali yozuvlarni qoldiradi', function (): void {
    ['workshop' => $workshop, 'admin' => $admin] = makeWorkshop();
    $anomaly = makeVisit(['workshop_id' => $workshop->getKey(), 'odometer_anomaly' => true]);
    $normal = makeVisit(['workshop_id' => $workshop->getKey(), 'odometer_anomaly' => false]);

    actInWorkshop($workshop, $admin);

    Livewire::test(ListServiceVisits::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$anomaly, $normal])
        ->filterTable('odometer_anomaly', true)
        ->assertCanSeeTableRecords([$anomaly])
        ->assertCanNotSeeTableRecords([$normal]);
});

/* ------------------------------------------------------------------ TZ 2.3: rolni o'zgartirish */

describe('ChangeMemberRole', function (): void {
    beforeEach(function (): void {
        ['workshop' => $this->workshop, 'admin' => $this->admin, 'mechanic' => $this->mechanic] = makeWorkshop();
        $this->member = WorkshopMember::query()->where('workshop_id', $this->workshop->getKey())->where('user_id', $this->mechanic->getKey())->sole();
        $this->adminMember = WorkshopMember::query()->where('workshop_id', $this->workshop->getKey())->where('user_id', $this->admin->getKey())->sole();
    });

    it('usta → admin → usta, har o\'zgarish audit\'ga yoziladi; bir xil rol — o\'zgarishsiz', function (): void {
        app(ChangeMemberRole::class)->handle($this->admin, $this->member, WorkshopRole::Admin);

        expect($this->member->fresh()->role)->toBe(WorkshopRole::Admin)
            ->and($this->mechanic->roleIn($this->workshop))->toBe(WorkshopRole::Admin);

        app(ChangeMemberRole::class)->handle($this->admin, $this->member, WorkshopRole::Mechanic);
        app(ChangeMemberRole::class)->handle($this->admin, $this->member, WorkshopRole::Mechanic);

        $logs = AuditLog::query()->where('action', 'workshop.member_role_changed')->where('entity_id', $this->member->getKey())->get();

        expect($this->member->fresh()->role)->toBe(WorkshopRole::Mechanic)
            ->and($logs)->toHaveCount(2);
    });

    it('o\'z rolini o\'zgartirib bo\'lmaydi; usta rol o\'zgartira olmaydi; ikkinchi admin birinchisini usta qila oladi', function (): void {
        expect(fn () => app(ChangeMemberRole::class)->handle($this->admin, $this->adminMember, WorkshopRole::Mechanic))
            ->toThrow(DomainException::class, 'O‘z rolingizni')
            ->and(fn () => app(ChangeMemberRole::class)->handle($this->mechanic, $this->adminMember, WorkshopRole::Mechanic))
            ->toThrow(DomainException::class, 'faqat ustaxona admini');

        expect($this->adminMember->fresh()->role)->toBe(WorkshopRole::Admin);

        $second = memberOf($this->workshop, WorkshopRole::Admin);
        app(ChangeMemberRole::class)->handle($second, $this->adminMember, WorkshopRole::Mechanic);

        expect($this->adminMember->fresh()->role)->toBe(WorkshopRole::Mechanic)
            ->and($this->admin->roleIn($this->workshop))->toBe(WorkshopRole::Mechanic);
    });

    it('kutilayotgan taklifning (ro\'yxatdan o\'tmagan) roli ham o\'zgaradi', function (): void {
        $invite = WorkshopMember::factory()->create([
            'workshop_id' => $this->workshop->getKey(),
            'user_id' => null,
            'invited_phone' => '+998931112233',
            'role' => WorkshopRole::Mechanic,
            'active' => true,
        ]);

        app(ChangeMemberRole::class)->handle($this->admin, $invite, WorkshopRole::Admin);

        expect($invite->fresh()->role)->toBe(WorkshopRole::Admin);
    });

    it('Xodimlar jadvali: "Rolni o\'zgartirish" amali (o\'z qatorida yo\'q)', function (): void {
        actInWorkshop($this->workshop, $this->admin);

        Livewire::test(ListMembers::class)
            ->assertTableActionVisible('changeRole', $this->member)
            ->assertTableActionHidden('changeRole', $this->adminMember)
            ->callTableAction('changeRole', $this->member, data: ['role' => WorkshopRole::Admin->value])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Rol o‘zgartirildi');

        expect($this->member->fresh()->role)->toBe(WorkshopRole::Admin);
    });
});

/* ------------------------------------------------------------------ Nizo: javob bir marta */

it('javob berilgan nizoda "Javob yozish" yashirin (policy respond faqat open)', function (): void {
    ['workshop' => $workshop, 'admin' => $admin] = makeWorkshop();
    $visit = makeVisit(['workshop_id' => $workshop->getKey()], VisitStatus::Disputed);
    $dispute = Dispute::factory()->create(['service_visit_id' => $visit->getKey(), 'status' => DisputeStatus::Open]);

    expect(Gate::forUser($admin)->allows('respond', $dispute))->toBeTrue();

    actInWorkshop($workshop, $admin);
    Livewire::test(ViewDispute::class, ['record' => $dispute->public_id])->assertActionVisible('respond');

    $dispute->update(['status' => DisputeStatus::WorkshopResponded, 'workshop_response' => 'Ish bajarilgan, dalolatnoma bor.']);

    expect(Gate::forUser($admin)->allows('respond', $dispute->fresh()))->toBeFalse();
    Livewire::test(ViewDispute::class, ['record' => $dispute->public_id])->assertActionHidden('respond');
});

/* ------------------------------------------------------------------ FR-4.2/4.3: ustaxona holati banneri */

it('panelda ustaxona holati banneri: pending/suspended/blocked — bor, verified — yo\'q', function (WorkshopStatus $status, ?string $text): void {
    ['workshop' => $workshop, 'admin' => $admin] = makeWorkshop($status);

    $response = $this->actingAs($admin)->get("/workshop/{$workshop->slug}")->assertOk();

    if ($text === null) {
        $response->assertDontSee('ap-status-banner', false);
    } else {
        $response->assertSee('ap-status-banner', false)->assertSee($text);
    }
})->with([
    'pending' => [WorkshopStatus::Pending, 'Ustaxona tekshiruvda'],
    'suspended' => [WorkshopStatus::Suspended, 'Ustaxona faoliyati to‘xtatilgan'],
    'blocked' => [WorkshopStatus::Blocked, 'Ustaxona bloklangan'],
    'verified' => [WorkshopStatus::Verified, null],
]);

/* ------------------------------------------------------------------ Global qidiruv: davlat raqami */

it('global qidiruv: joriy va eski davlat raqami bo\'yicha, faqat ruxsat etilgan mashinalar', function (): void {
    ['workshop' => $workshop, 'mechanic' => $mechanic] = makeWorkshop();
    $ours = Vehicle::factory()->create(['created_by_workshop_id' => $workshop->getKey()]);
    VehiclePlate::factory()->create(['vehicle_id' => $ours->getKey(), 'plate' => '01T206QA', 'valid_from' => now()->subYear(), 'valid_to' => now()->subMonth()]);
    VehiclePlate::factory()->create(['vehicle_id' => $ours->getKey(), 'plate' => '40E123KA', 'valid_to' => null]);

    ['vehicle' => $foreign] = makeOwnedVehicle();
    VehiclePlate::factory()->create(['vehicle_id' => $foreign->getKey(), 'plate' => '01T999QA', 'valid_to' => null]);

    actInWorkshop($workshop, $mechanic);

    $titles = static fn (string $q): array => VehicleResource::getGlobalSearchResults($q)->map(static fn ($r): string => (string) $r->title)->all();

    expect($titles('40E123KA'))->toHaveCount(1)
        ->and($titles('40E123KA')[0])->toContain($ours->vin)
        ->and($titles('01T206QA'))->toHaveCount(1)
        ->and($titles('01T999QA'))->toBe([]);
});

it('Xodimlar jadvali: kutilayotgan taklif qatorida taklif qilingan telefon ko\'rinadi', function (): void {
    ['workshop' => $workshop, 'admin' => $admin] = makeWorkshop();
    WorkshopMember::factory()->create([
        'workshop_id' => $workshop->getKey(),
        'user_id' => null,
        'invited_phone' => '+998937654321',
        'role' => WorkshopRole::Mechanic,
        'active' => true,
    ]);

    actInWorkshop($workshop, $admin);

    Livewire::test(ListMembers::class)
        ->loadTable()
        ->assertSee('Taklif yuborilgan (ro‘yxatdan o‘tmagan)')
        ->assertSee('+998 93 765 43 21');
});
