<?php

declare(strict_types=1);

use App\Actions\Disputes\OpenDispute;
use App\Actions\Disputes\ResolveDispute;
use App\Actions\Ownership\AcceptTransfer;
use App\Actions\Ownership\InitiateTransfer;
use App\Actions\Services\AcknowledgeVisit;
use App\Actions\Vehicles\ChangePlate;
use App\Actions\Vehicles\FindVehicle;
use App\Actions\Vehicles\RegisterVehicle;
use App\Enums\DisputeStatus;
use App\Enums\EvidenceType;
use App\Enums\OwnershipStatus;
use App\Enums\PlatformRole;
use App\Enums\VehicleStatus;
use App\Enums\VisitStatus;
use App\Exceptions\DomainException;
use App\Filament\Workshop\Pages\FindVehicle as FindVehiclePage;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Resources\VisitResource;
use App\Models\AuditLog;
use App\Models\ServiceEvidence;
use App\Models\ServiceItem;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePlate;
use App\Support\PlateNormalizer;
use App\Support\SupportContact;
use Database\Seeders\DemoSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;

/*
| QA brauzer sinovida topilgan xatolar uchun regressiya testlari (2026-11-29).
| Band raqamlari: 1 — raqamni egallash, 2 — raqam formati, 3 — narx satrlari, 4 — xato sahifalari,
| 5 — "VIN band" matni, 6 — tekshirilmagan egalikni topshirish, 7 — ack + nizo, 8 — limit xabari,
| 9 — maydon ostidagi xatolar, 10 — VIN nazorat belgisi, 11 — chek rasmi, 12/13 — frontend shartnomasi.
*/

beforeEach(function (): void {
    Notification::fake();
});

/**
 * @return array<string, mixed>
 */
function vehiclePayload(string $vin, ?string $plate = null): array
{
    return ['vin' => $vin, 'brand' => 'Chevrolet', 'model' => 'Cobalt', 'year' => 2020, 'color' => 'Oq', 'plate' => $plate];
}

function givePlate(Vehicle $vehicle, string $plate, ?string $validTo = null, string $validFrom = '2020-01-01'): VehiclePlate
{
    return VehiclePlate::query()->create([
        'vehicle_id' => $vehicle->getKey(),
        'plate' => $plate,
        'valid_from' => $validFrom,
        'valid_to' => $validTo,
    ]);
}

/* ------------------------------------------------------------------ 1. Davlat raqamini egallash */

describe('1. davlat raqamini egallash', function (): void {
    beforeEach(function (): void {
        ['vehicle' => $this->victim, 'owner' => $this->victimOwner] = makeOwnedVehicle();
        givePlate($this->victim, '01A123BC');
        ['vehicle' => $this->squatter, 'owner' => $this->squatterOwner] = makeOwnedVehicle();
    });

    it('ChangePlate boshqa mashinaning joriy raqamini rad etadi va qidiruv haqiqiy mashinani topadi', function (): void {
        expect(fn () => app(ChangePlate::class)->handle($this->squatterOwner, $this->squatter, '01 a 123 bc'))
            ->toThrow(DomainException::class, __(PlateNormalizer::TAKEN_MESSAGE));

        expect($this->squatter->plates()->count())->toBe(0)
            ->and(app(FindVehicle::class)->handle('01A123BC')?->getKey())->toBe($this->victim->getKey());
    });

    it('egasi yangi mashina qo\'shganda band raqamni yoza olmaydi (RegisterVehicle)', function (): void {
        expect(fn () => app(RegisterVehicle::class)->handle($this->squatterOwner, vehiclePayload('XWBJA69V9KA000001', '01A123BC')))
            ->toThrow(DomainException::class, __(PlateNormalizer::TAKEN_MESSAGE));

        expect(Vehicle::query()->where('vin', 'XWBJA69V9KA000001')->exists())->toBeFalse();
    });

    it('usta egasiz pasport yaratganda ham band raqam rad etiladi', function (): void {
        ['workshop' => $workshop, 'mechanic' => $mechanic] = makeWorkshop();

        expect(fn () => app(RegisterVehicle::class)->handle($mechanic, vehiclePayload('XWBJA69V9KA000002', '01-A-123-BC'), $workshop))
            ->toThrow(DomainException::class, __(PlateNormalizer::TAKEN_MESSAGE));

        expect(Vehicle::query()->where('vin', 'XWBJA69V9KA000002')->exists())->toBeFalse();
    });

    it('eski (yopilgan) raqamni boshqa mashina olishi mumkin', function (): void {
        app(ChangePlate::class)->handle($this->victimOwner, $this->victim, '01B777AA');

        $new = app(ChangePlate::class)->handle($this->squatterOwner, $this->squatter, '01A123BC');

        expect($new->plate)->toBe('01A123BC')
            ->and(app(FindVehicle::class)->handle('01A123BC')?->getKey())->toBe($this->squatter->getKey())
            ->and(app(FindVehicle::class)->handle('01B777AA')?->getKey())->toBe($this->victim->getKey());
    });

    it('bazada joriy raqam yagona (partial unique index) va buzilish foydalanuvchi xabariga aylanadi', function (): void {
        $caught = null;

        try {
            DB::transaction(fn () => givePlate($this->squatter, '01A123BC'));
        } catch (UniqueConstraintViolationException $e) {
            $caught = $e;
        }

        expect($caught)->toBeInstanceOf(UniqueConstraintViolationException::class)
            ->and(PlateNormalizer::isActivePlateViolation($caught))->toBeTrue();

        // Yopilgan (tarixiy) yozuvlar cheklanmaydi.
        givePlate($this->squatter, '01A123BC', '2021-01-01');
        expect(VehiclePlate::query()->where('plate', '01A123BC')->count())->toBe(2);
    });

    it('migratsiya mavjud dublikatlarni buzmaydi: eng eskisi joriy qoladi, qolganlari yopiladi', function (): void {
        DB::statement('DROP INDEX '.PlateNormalizer::ACTIVE_UNIQUE_INDEX);

        $second = givePlate($this->squatter, '01A123BC', null, '2024-05-05');
        ['vehicle' => $third] = makeOwnedVehicle();
        $thirdPlate = givePlate($third, '01A123BC', null, '2022-02-02');
        $first = $this->victim->plates()->sole();

        (require database_path('migrations/2026_11_29_000001_add_active_plate_unique_to_vehicle_plates.php'))->up();

        expect($first->fresh()->valid_to)->toBeNull()
            ->and($second->fresh()->valid_to)->not->toBeNull()
            ->and($thirdPlate->fresh()->valid_to)->not->toBeNull()
            ->and(app(FindVehicle::class)->handle('01A123BC')?->getKey())->toBe($this->victim->getKey());

        // Index qaytadan joyida.
        expect(fn () => DB::transaction(fn () => givePlate($third, '01A123BC')))->toThrow(UniqueConstraintViolationException::class);
    });

    it('HTTP: raqam almashtirishda xato toast\'da emas, `plate` maydoni ostida', function (): void {
        $url = route('vehicles.show', $this->squatter);

        $this->actingAs($this->squatterOwner)->from($url)
            ->post(route('vehicles.plate', $this->squatter), ['plate' => '01 A 123 BC'])
            ->assertRedirect($url)
            ->assertSessionHasErrors(['plate' => __(PlateNormalizer::TAKEN_MESSAGE)])
            ->assertSessionMissing('error');
    });

    it('HTTP: mashina qo\'shishda band raqam `plate` maydoni xatosi bo\'ladi, mashina yaratilmaydi', function (): void {
        $this->actingAs($this->squatterOwner)->from(route('vehicles.create'))
            ->post(route('vehicles.store'), vehiclePayload('XWBJA69V9KA000003', '01A123BC'))
            ->assertRedirect(route('vehicles.create'))
            ->assertSessionHasErrors(['plate' => __(PlateNormalizer::TAKEN_MESSAGE)]);

        expect(Vehicle::query()->where('vin', 'XWBJA69V9KA000003')->exists())->toBeFalse();
    });
});

/* ------------------------------------------------------------------ 2. Davlat raqami formati */

describe('2. davlat raqami formati', function (): void {
    it('kirill harfli yoki faqat harfli raqam rad etiladi (jim tashlanmaydi)', function (string $plate): void {
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('vehicles.create'))
            ->post(route('vehicles.store'), vehiclePayload('XWBJA69V9KA000004', $plate))
            ->assertSessionHasErrors(['plate' => __(PlateNormalizer::FORMAT_MESSAGE)]);

        expect(Vehicle::query()->where('vin', 'XWBJA69V9KA000004')->exists())->toBeFalse()
            ->and(VehiclePlate::query()->count())->toBe(0);
    })->with(['01-Ф-123', 'UNDEFINED', '01123', '01А123ВС']);

    it('raqam almashtirishda ham shu qoida', function (string $plate): void {
        ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();

        $this->actingAs($owner)->from(route('vehicles.show', $vehicle))
            ->post(route('vehicles.plate', $vehicle), ['plate' => $plate])
            ->assertSessionHasErrors(['plate' => __(PlateNormalizer::FORMAT_MESSAGE)]);

        expect($vehicle->plates()->count())->toBe(0);
    })->with(['01-Ф-123', 'UNDEFINED', '12345678']);

    it('to\'g\'ri formatlar normallashtirilib saqlanadi', function (string $input, string $stored): void {
        ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();

        $this->actingAs($owner)->post(route('vehicles.plate', $vehicle), ['plate' => $input])->assertSessionHasNoErrors();

        expect($vehicle->currentPlate()?->plate)->toBe($stored);
    })->with([
        ['01 a 123 bc', '01A123BC'],
        ['01 123 ABC', '01123ABC'],
        ['cmd-0012', 'CMD0012'],
    ]);

    it('action darajasida ham noto\'g\'ri format rad etiladi (Filament va boshqa chaqiruvchilar uchun)', function (): void {
        ['workshop' => $workshop, 'mechanic' => $mechanic] = makeWorkshop();

        expect(fn () => app(RegisterVehicle::class)->handle($mechanic, vehiclePayload('XWBJA69V9KA000005', '01-Ф-123'), $workshop))
            ->toThrow(DomainException::class, __(PlateNormalizer::FORMAT_MESSAGE));
    });

    it('Filament ustaxona paneli: pasport yaratish formasi shu qoidani ishlatadi', function (): void {
        ['workshop' => $workshop, 'mechanic' => $mechanic] = makeWorkshop();
        $this->actingAs($mechanic);
        Filament::setCurrentPanel(Filament::getPanel('workshop'));
        Filament::setTenant($workshop);

        $data = ['vin' => 'XWBJA69V9KA000006', 'brand' => 'Chevrolet', 'model' => 'Cobalt', 'year' => 2020, 'color' => 'Oq'];

        Livewire::test(FindVehiclePage::class)
            ->set('q', 'XWBJA69V9KA000006')
            ->call('search')
            ->callAction('createVehicle', data: [...$data, 'plate' => '01-Ф-123'])
            ->assertHasFormErrors(['plate']);

        expect(Vehicle::query()->where('vin', 'XWBJA69V9KA000006')->exists())->toBeFalse();

        Livewire::test(FindVehiclePage::class)
            ->set('q', 'XWBJA69V9KA000006')
            ->call('search')
            ->callAction('createVehicle', data: [...$data, 'plate' => '01 a 123 bc'])
            ->assertHasNoFormErrors();

        expect(Vehicle::query()->where('vin', 'XWBJA69V9KA000006')->sole()->currentPlate()?->plate)->toBe('01A123BC');
    });

    it('factory va demo seed raqamlari qoidadan o\'tadi', function (): void {
        foreach (VehiclePlate::factory()->count(40)->make(['vehicle_id' => 1]) as $plate) {
            expect(PlateNormalizer::isValid($plate->plate))->toBeTrue("factory: {$plate->plate}");
        }

        preg_match_all('/\$this->plate\(\$\w+, \'([^\']+)\'/', (string) file_get_contents((new ReflectionClass(DemoSeeder::class))->getFileName()), $m);

        expect($m[1])->not->toBeEmpty();

        foreach ($m[1] as $plate) {
            expect(PlateNormalizer::isValid(PlateNormalizer::normalize($plate)))->toBeTrue("seed: {$plate}");
        }
    });
});

/* ------------------------------------------------------------------ 3. Narx satrlari va "Jami" */

describe('3. narx satrlari', function (): void {
    beforeEach(function (): void {
        ['vehicle' => $this->vehicle, 'owner' => $this->owner] = makeOwnedVehicle();
        $this->visit = makeVisit(['vehicle_id' => $this->vehicle->getKey()], VisitStatus::Draft, withItem: false);
        ServiceItem::factory()->create(['service_visit_id' => $this->visit->getKey(), 'quantity' => 4, 'price' => 3_200_000]);
        ServiceItem::factory()->create(['service_visit_id' => $this->visit->getKey(), 'quantity' => 1, 'price' => 150_000]);
        ServiceItem::factory()->create(['service_visit_id' => $this->visit->getKey(), 'quantity' => 2, 'price' => null]);
        $this->visit->update(['status' => VisitStatus::Submitted, 'submitted_at' => now()]);
        $this->visit->update(['status' => VisitStatus::Confirmed, 'confirmed_at' => now(), 'confirmed_by_user_id' => User::factory()->create()->getKey()]);
        $this->visit = $this->visit->fresh(VisitResource::RELATIONS);
    });

    it('owner varianti: soni, birlik narxi va satr summasi beriladi, jami = satrlar yig\'indisi', function (): void {
        $data = VisitResource::listFor([$this->visit], VisitResource::VARIANT_OWNER)[0];
        $items = collect($data['items'])->sortByDesc('line_total')->values();

        expect($items[0])->toMatchArray(['quantity' => 4.0, 'unit_price' => 3_200_000, 'price' => 3_200_000, 'line_total' => 12_800_000])
            ->and($items[1])->toMatchArray(['quantity' => 1.0, 'unit_price' => 150_000, 'line_total' => 150_000])
            ->and($items[2])->toMatchArray(['quantity' => 2.0, 'unit_price' => null, 'line_total' => null])
            ->and($data['total_price'])->toBe(12_950_000)
            ->and($data['total_price'])->toBe((int) collect($data['items'])->sum('line_total'));
    });

    it('public (xaridor) variantida narx umuman yo\'q', function (): void {
        $data = VisitResource::listFor([$this->visit], VisitResource::VARIANT_PUBLIC)[0];

        expect($data)->not->toHaveKey('total_price');

        foreach ($data['items'] as $item) {
            expect($item)->not->toHaveKeys(['price', 'unit_price', 'line_total', 'quantity']);
        }
    });

    it('egasi sahifasi shu ma\'lumotni oladi', function (): void {
        $this->actingAs($this->owner)->get(route('vehicles.show', $this->vehicle))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Garage/VehicleShow')
                ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                    ->where('visits.0.total_price', 12_950_000)
                    ->has('visits.0.items.0.line_total')
                    ->has('visits.0.items.0.unit_price')));
    });
});

/* ------------------------------------------------------------------ 4. Xato sahifalari */

describe('4. xato sahifalari', function (): void {
    it('mehmon uchun 404 — o\'zbekcha Inertia sahifa', function (): void {
        $this->get('/bunday-sahifa-yoq')
            ->assertNotFound()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Error')
                ->where('status', 404)
                ->where('authenticated', false));
    });

    it('kirgan foydalanuvchi uchun 404 — "Garajga qaytish" (authenticated=true), umumiy proplar bilan', function (): void {
        $this->actingAs(User::factory()->create())->get('/bunday-sahifa-yoq')
            ->assertNotFound()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Error')
                ->where('status', 404)
                ->where('authenticated', true)
                ->has('auth.user'));

        $this->actingAs(User::factory()->create())->get('/garage/vehicles/01ARZ3NDEKTSV4RRFFQ69G5FAV')
            ->assertNotFound()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Error')
                ->where('status', 404)
                ->where('authenticated', true)
                // Route-model binding xatosi HandleInertiaRequests'dan oldin chiqadi — umumiy proplar baribir bo'lsin.
                ->has('auth.user.name'));
    });

    it('403 — begona mashina sahifasi Inertia xato sahifasini beradi', function (): void {
        ['vehicle' => $vehicle] = makeOwnedVehicle();

        $this->actingAs(User::factory()->create())->get(route('vehicles.show', $vehicle))
            ->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Error')->where('status', 403)->where('authenticated', true));
    });

    it('Inertia (XHR) so\'rovida ham xato sahifasi Inertia javobi bo\'lib keladi', function (): void {
        $version = (string) app(HandleInertiaRequests::class)->version(request());

        $this->get('/bunday-sahifa-yoq', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertNotFound()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'Error')
            ->assertJsonPath('props.status', 404);
    });

    it('Filament panellari yo\'llariga tegilmaydi — mustaqil o\'zbekcha blade sahifa', function (): void {
        $moderator = User::factory()->create(['platform_role' => PlatformRole::Moderator]);

        $response = $this->actingAs($moderator)->get('/admin/bunday-sahifa-yoq')->assertNotFound();

        expect($response->headers->has('X-Inertia'))->toBeFalse();
        $response->assertSee('Sahifa topilmadi')->assertSee('Panelga qaytish')->assertDontSee('data-page=', false);

        $this->actingAs(User::factory()->create())->get('/admin')
            ->assertForbidden()
            ->assertSee('Bu sahifaga ruxsat yo‘q')
            ->assertSee('Garajga qaytish')
            ->assertDontSee('Panelga qaytish')
            ->assertDontSee('data-page=', false);
    });

    it('JSON so\'rovlar Inertia sahifa olmaydi', function (): void {
        $this->getJson('/bunday-sahifa-yoq')->assertNotFound()->assertJsonMissingPath('component');
    });

    it('500: debug o\'chiq bo\'lsa Inertia sahifa, yoqiq bo\'lsa Laravel debug sahifasi qoladi', function (): void {
        Route::middleware('web')->get('/__boom', static fn () => throw new RuntimeException('portlash'));

        config(['app.debug' => false]);
        $this->get('/__boom')
            ->assertStatus(500)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Error')->where('status', 500))
            ->assertDontSee('portlash');

        config(['app.debug' => true]);
        $response = $this->get('/__boom')->assertStatus(500);
        expect((string) $response->getContent())->not->toContain('"component":"Error"')
            ->and((string) $response->getContent())->toContain('portlash');
    });

    it('419, 429 va 503 ham shu sahifa orqali', function (int $status): void {
        Route::middleware('web')->get('/__abort/{code}', static fn (int $code) => abort($code, headers: $code === 429 ? ['Retry-After' => '1300'] : []));

        $this->get("/__abort/{$status}")
            ->assertStatus($status)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Error')
                ->where('status', $status)
                ->where('retryAfter', $status === 429 ? '22 daqiqadan' : null));
    })->with([419, 429, 503]);

    it('bekor qilingan havola (410) avvalgidek o\'z sahifasini beradi', function (): void {
        Route::middleware('web')->get('/__abort/{code}', static fn (int $code) => abort($code));

        $response = $this->get('/__abort/410')->assertStatus(410);
        expect((string) $response->getContent())->not->toContain('"component":"Error"');
    });

    it('blade xato sahifalari o\'zbekcha, mustaqil (Vite\'siz) va inglizcha standart matnsiz', function (int $status, string $title): void {
        $html = view("errors.{$status}")->render();

        expect($html)->toContain($title)
            ->and($html)->toContain('AvtoPasport')
            ->and($html)->toContain('Bosh sahifa')
            ->and($html)->toContain('<style>')
            ->and($html)->not->toContain('/build/')
            ->and($html)->not->toContain(':5173')
            ->and(mb_strtoupper($html))->not->toContain('NOT FOUND')
            ->and(mb_strtoupper($html))->not->toContain('UNAUTHORIZED');
    })->with([
        [403, 'Bu sahifaga ruxsat yo‘q'],
        [404, 'Sahifa topilmadi'],
        [419, 'Sahifa eskirdi'],
        [429, 'Juda ko‘p urinish'],
        [500, 'Serverda xatolik yuz berdi'],
        [503, 'Texnik ishlar olib borilmoqda'],
    ]);
});

/* ------------------------------------------------------------------ 5. "Bu VIN band" matni */

describe('5. VIN band holati', function (): void {
    it('karta matni to\'liq, toast qisqa (takror yo\'q) va mavjud bo\'lmagan da\'vo funksiyasini va\'da qilmaydi', function (): void {
        ['vehicle' => $vehicle] = makeOwnedVehicle();
        $message = SupportContact::vinTakenMessage();

        expect($message)->toContain('«Egalikni topshirish»')
            ->and($message)->toEndWith('murojaat qiling.')
            ->and(mb_strtolower($message))->not->toContain("da'vo");

        $this->actingAs(User::factory()->create())->from(route('vehicles.create'))
            ->post(route('vehicles.store'), vehiclePayload($vehicle->vin))
            ->assertRedirect(route('vehicles.create'))
            ->assertSessionHas('error', __('Bu VIN band.'))
            ->assertSessionHas('vin_conflict.type', 'taken')
            ->assertSessionHas('vin_conflict.message', $message);
    });

    it('SUPPORT_CONTACT berilsa (2)-bandda aloqa ko\'rsatiladi, bo\'sh bo\'lsa yo\'q', function (): void {
        config(['app.support_contact' => '']);
        expect(SupportContact::value())->toBeNull()
            ->and(SupportContact::vinTakenMessage())->not->toContain(':  ');

        config(['app.support_contact' => '@avtopasport_help']);
        expect(SupportContact::vinTakenMessage())->toEndWith('murojaat qiling: @avtopasport_help.');
    });

    it('egasi bor mashinani biriktirishga urinish ham shu matnni beradi', function (): void {
        ['vehicle' => $vehicle] = makeOwnedVehicle();

        expect(fn () => app(RegisterVehicle::class)->handle(User::factory()->create(), vehiclePayload($vehicle->vin)))
            ->toThrow(DomainException::class, SupportContact::vinTakenMessage());
    });

    it('ilova matnlarida "da\'vo yuboring" degan va\'da qolmagan', function (): void {
        $offenders = [];

        foreach ([app_path(), resource_path('js'), resource_path('views')] as $dir) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
                /** @var SplFileInfo $file */
                $text = str_replace(['‘', '’', 'ʻ', '`'], "'", mb_strtolower((string) file_get_contents($file->getPathname())));

                if (preg_match("/da'vo\w*\s+(?:\w+\s+){0,3}yubor/u", $text) === 1) {
                    $offenders[] = $file->getPathname();
                }
            }
        }

        expect($offenders)->toBe([]);
    });
});

/* ------------------------------------------------------------------ 6. Tekshirilmagan egalikni topshirish */

describe('6. egalikni topshirish holatni meros oladi', function (): void {
    it('pending_verification → pending_verification: moderator tekshiruvi chetlab o\'tilmaydi, yangi ega hujjat yuklay oladi', function (): void {
        ['vehicle' => $vehicle, 'owner' => $a, 'ownership' => $old] = makeOwnedVehicle(status: OwnershipStatus::PendingVerification);
        $old->update(['verification_doc_path' => 'ownership/eski-egasi.jpg']);
        $b = User::factory()->create(['phone' => '+998901112233']);

        $transfer = app(InitiateTransfer::class)->handle($a, $vehicle, '+998901112233');
        $new = app(AcceptTransfer::class)->handle($b, $transfer);

        expect($new->status)->toBe(OwnershipStatus::PendingVerification)
            ->and($new->verification_doc_path)->toBeNull()
            ->and($new->verified_at)->toBeNull()
            ->and($old->fresh()->status)->toBe(OwnershipStatus::Ended)
            ->and($vehicle->fresh()->status)->toBe(VehicleStatus::Claimed);

        $this->actingAs($b)->from(route('vehicles.show', $vehicle))
            ->post(route('vehicles.ownership-document', $vehicle), ['document' => UploadedFile::fake()->image('texpasport.jpg', 600, 400)])
            ->assertSessionHas('success');

        expect($new->fresh()->verification_doc_path)->toStartWith('ownership/'.$new->getKey().'-');

        $this->actingAs($b)->get(route('vehicles.show', $vehicle))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('vehicle.ownership.status', OwnershipStatus::PendingVerification->value)
                ->where('vehicle.ownership.has_document', true));
    });

    it('active → active: tasdiqlangan egalik tasdiqlangan holda o\'tadi', function (): void {
        ['vehicle' => $vehicle, 'owner' => $a] = makeOwnedVehicle();
        $b = User::factory()->create(['phone' => '+998901112233']);

        $new = app(AcceptTransfer::class)->handle($b, app(InitiateTransfer::class)->handle($a, $vehicle, '+998901112233'));

        expect($new->status)->toBe(OwnershipStatus::Active)
            ->and($vehicle->fresh()->status)->toBe(VehicleStatus::Verified);
    });
});

/* ------------------------------------------------------------------ 7. "Egasi tasdiqlagan" + "Ochiq nizo" */

describe('7. e\'tiroz egasi tasdig\'ini bekor qiladi', function (): void {
    beforeEach(function (): void {
        ['vehicle' => $this->vehicle, 'owner' => $this->owner] = makeOwnedVehicle();
        ['workshop' => $this->workshop] = makeWorkshop();
        $this->visit = makeVisit(['vehicle_id' => $this->vehicle->getKey(), 'workshop_id' => $this->workshop->getKey()], VisitStatus::Confirmed);
        app(AcknowledgeVisit::class)->handle($this->owner, $this->visit);
    });

    it('OpenDispute owner_ack_at ni tozalaydi, auditda eski qiymat qoladi, ishonch bali qayta hisoblanadi', function (): void {
        $before = $this->visit->fresh()->trust();
        expect($this->visit->fresh()->owner_ack_at)->not->toBeNull()
            ->and($before->flags)->not->toContain('no_owner_ack');

        app(OpenDispute::class)->handle($this->owner, $this->visit, 'Bu ish umuman bajarilmagan edi.');

        $visit = $this->visit->fresh();
        $after = $visit->trust();

        expect($visit->owner_ack_at)->toBeNull()
            ->and($visit->status)->toBe(VisitStatus::Disputed)
            ->and($after->flags)->toContain('no_owner_ack', 'open_dispute')
            ->and($after->score)->toBeLessThan($before->score);

        $log = AuditLog::query()->where('action', 'visit.disputed')->sole();
        expect($log->old_values['owner_ack_at'])->not->toBeNull()
            ->and($log->new_values['owner_ack_at'])->toBeNull();

        $data = VisitResource::listFor([$visit->fresh(VisitResource::RELATIONS)], VisitResource::VARIANT_OWNER)[0];
        expect($data['owner_ack'])->toBeFalse()
            ->and($data['trust']['flags'])->toContain('open_dispute');
    });

    it('nizo rad etilsa ham tasdiq o\'z-o\'zidan qaytmaydi, ega qaytadan tasdiqlashi mumkin', function (): void {
        $dispute = app(OpenDispute::class)->handle($this->owner, $this->visit, 'Bu ish umuman bajarilmagan edi.');
        $moderator = User::factory()->create(['platform_role' => PlatformRole::Moderator]);

        app(ResolveDispute::class)->handle($moderator, $dispute, DisputeStatus::Rejected, 'Dalillar yozuvni tasdiqlaydi.');

        $visit = $this->visit->fresh();
        expect($visit->status)->toBe(VisitStatus::Confirmed)
            ->and($visit->owner_ack_at)->toBeNull();

        app(AcknowledgeVisit::class)->handle($this->owner, $visit);
        expect($this->visit->fresh()->owner_ack_at)->not->toBeNull();
    });
});

/* ------------------------------------------------------------------ 8. Limit xabari */

it('8. limit xabari daqiqa/soniyada, xom soniyalarsiz', function (): void {
    $user = User::factory()->create();
    $headers = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];

    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($user)->post(route('vehicles.store'), [], $headers);
    }

    $response = $this->actingAs($user)->from(route('vehicles.create'))->post(route('vehicles.store'), [], $headers);
    $message = (string) session('error');

    $response->assertRedirect(route('vehicles.create'));
    expect($message)->toStartWith('Juda ko‘p urinish.')
        ->and($message)->toMatch('/ (\d{1,2} soniyadan|\d+ daqiqadan) keyin qayta urinib ko‘ring\.$/u');
});

/* ------------------------------------------------------------------ 9. Xatolar maydon ostida */

describe('9. xatolar maydon ostida', function (): void {
    it('egalikni o\'ziga topshirish — `phone` maydoni xatosi, taklif yaratilmaydi', function (): void {
        ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
        $url = route('vehicles.show', $vehicle);

        $this->actingAs($owner)->from($url)
            ->post(route('transfers.store', $vehicle), ['phone' => $owner->phone])
            ->assertRedirect($url)
            ->assertSessionHasErrors('phone')
            ->assertSessionMissing('error');

        $this->assertDatabaseCount('ownership_transfers', 0);
    });

    it('bir xil raqam — `plate` maydoni xatosi', function (): void {
        ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
        givePlate($vehicle, '01A123BC');

        $this->actingAs($owner)->from(route('vehicles.show', $vehicle))
            ->post(route('vehicles.plate', $vehicle), ['plate' => '01 A 123 BC'])
            ->assertSessionHasErrors(['plate' => 'Bu raqam allaqachon joriy raqam sifatida turibdi.'])
            ->assertSessionMissing('error');

        expect($vehicle->plates()->count())->toBe(1);
    });
});

/* ------------------------------------------------------------------ 10. VIN nazorat belgisi */

it('10. demo VIN (XWB…) qo\'shilganda "nazorat belgisi" ogohlantirishi chiqmaydi, NA VIN xato bo\'lsa chiqadi', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('vehicles.store'), vehiclePayload('XWBJA69V9KA123456'))->assertSessionHas('success');
    expect((string) session('success'))->not->toContain('nazorat');

    $this->actingAs($user)->post(route('vehicles.store'), vehiclePayload('1M8GDM9A0KP042788'))->assertSessionHas('success');
    expect((string) session('success'))->toContain('nazorat belgisi');
});

/* ------------------------------------------------------------------ 11. Chek rasm bo'lsa */

it('11. dalil rasm bo\'lsa turidan qat\'i nazar is_image=true (thumbnail), pdf bo\'lsa false', function (): void {
    ['vehicle' => $vehicle] = makeOwnedVehicle();
    $visit = makeVisit(['vehicle_id' => $vehicle->getKey()]);
    ServiceEvidence::factory()->create(['service_visit_id' => $visit->getKey(), 'type' => EvidenceType::Receipt, 'mime' => 'image/png']);
    ServiceEvidence::factory()->create(['service_visit_id' => $visit->getKey(), 'type' => EvidenceType::Receipt, 'mime' => 'application/pdf']);

    foreach ([VisitResource::VARIANT_OWNER, VisitResource::VARIANT_PUBLIC] as $variant) {
        $evidence = collect(VisitResource::listFor([$visit->fresh(VisitResource::RELATIONS)], $variant)[0]['evidence']);

        expect($evidence->pluck('type')->unique()->all())->toBe(['receipt'])
            ->and($evidence->pluck('is_image')->sort()->values()->all())->toBe([false, true]);
    }

    // Frontend shu bayroqqa qaraydi (turiga emas).
    $card = (string) file_get_contents(resource_path('js/Components/VisitCard.tsx'));
    expect($card)->toContain('isImageEvidence(e) && e.url')
        ->and($card)->not->toContain("e.type === 'photo' && e.url");
});

/* ------------------------------------------------------------------ 12–13. Frontend shartnomasi */

describe('12–13. frontend shartnomasi', function (): void {
    it('ThemeToggle bitta: Layouts nusxasi yo\'q, hamma joy Components/ThemeToggle ni ishlatadi', function (): void {
        expect(file_exists(resource_path('js/Layouts/ThemeToggle.tsx')))->toBeFalse()
            ->and(file_exists(resource_path('js/Components/ThemeToggle.tsx')))->toBeTrue();

        foreach (['Layouts/AppLayout.tsx', 'Layouts/GuestLayout.tsx'] as $file) {
            expect((string) file_get_contents(resource_path("js/{$file}")))->toContain("from '@/Components/ThemeToggle'");
        }
    });

    it('Dialog yopilishi animatsiya tugashini (AnimatePresence exit) kutmaydi', function (): void {
        $dialog = (string) file_get_contents(resource_path('js/Components/ui/Dialog.tsx'));

        expect($dialog)->not->toContain('<AnimatePresence')
            ->and($dialog)->not->toContain('exit=')
            ->and($dialog)->not->toContain('hasFocus')
            ->and($dialog)->toContain('pointer-events-none')
            ->and($dialog)->toContain('window.setTimeout');
    });

    it('xaridor sahifasida "Chop etish" mobilda faqat ikonka (aria-label bilan)', function (): void {
        $share = (string) file_get_contents(resource_path('js/Pages/Public/Share.tsx'));

        expect($share)->toContain("aria-label={t('Chop etish')}")
            ->and($share)->toContain("<span className=\"hidden lg:inline\">{t('Chop etish')}</span>")
            // Telegram WebView'da print ishlamaydi: mobilda "Ulashish", chop etish faqat sm+.
            ->and($share)->toContain('data-share-button')
            ->and($share)->toContain('<span className="hidden sm:contents">');
    });

    it('VIN placeholder to\'ldirilgan qiymatga o\'xshamaydi', function (): void {
        $page = (string) file_get_contents(resource_path('js/Pages/Garage/VehicleCreate.tsx'));

        expect($page)->toContain("placeholder={t('Masalan: XWB…')}")
            ->and($page)->not->toContain('placeholder="XWBJA69V9KA123456"');
    });
});
