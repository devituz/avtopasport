<?php

declare(strict_types=1);

use App\Actions\Evidence\StoreEvidence;
use App\Enums\EvidenceType;
use App\Enums\VisitStatus;
use App\Filament\Workshop\Resources\ServiceVisits\Pages\CreateServiceVisit;
use App\Models\ServiceEvidence;
use App\Models\ServiceItem;
use App\Models\ServiceVisit;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Ustaxona panelidagi "Yangi tashrif" wizard'i orqali uchidan-uchiga: forma → CreateVisit → StoreEvidence.
| Regressiya himoyasi: FileUpload (storeFiles(false)) holati TemporaryUploadedFile bo'lib handleRecordCreation'ga
| yetib borishi va dalil private diskka yozilishi shart.
*/

beforeEach(function (): void {
    ['workshop' => $this->workshop, 'mechanic' => $this->mechanic] = makeWorkshop();
    ['vehicle' => $this->vehicle] = makeOwnedVehicle();

    $this->actingAs($this->mechanic);
    Filament::setCurrentPanel(Filament::getPanel('workshop'));
    Filament::setTenant($this->workshop);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function visitWizardData(array $overrides = []): array
{
    return array_merge([
        'visit_date' => today()->toDateString(),
        'odometer_km' => 45_200,
        'workshop_note' => 'Keyingi moy almashtirish 55 000 km da.',
        'items' => [[
            'category' => 'engine_oil',
            'action' => 'replaced',
            'description' => 'Motor moyi va filtri almashtirildi',
            'part_name' => 'Motor moyi 5W-30',
            'part_number' => null,
            'quantity' => 4,
            'price' => 250_000,
        ]],
    ], $overrides);
}

it('usta wizard orqali suratli tashrif yaratadi: draft, ish va dalil (sha256, fayl diskda)', function (): void {
    $photo = UploadedFile::fake()->image('a.jpg', 1200, 800);

    Livewire::withQueryParams(['vehicle' => $this->vehicle->public_id])
        ->test(CreateServiceVisit::class)
        ->fillForm(visitWizardData(['photos' => [$photo]]))
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertHasNoErrors();

    $visit = ServiceVisit::query()->sole();

    expect($visit->status)->toBe(VisitStatus::Draft)
        ->and($visit->workshop_id)->toBe($this->workshop->getKey())
        ->and($visit->vehicle_id)->toBe($this->vehicle->getKey())
        ->and($visit->created_by_user_id)->toBe($this->mechanic->getKey())
        ->and($visit->odometer_km)->toBe(45_200);

    $item = ServiceItem::query()->sole();

    expect($item->service_visit_id)->toBe($visit->getKey())
        ->and($item->category->value)->toBe('engine_oil')
        ->and($item->action->value)->toBe('replaced')
        ->and($item->part_name)->toBe('Motor moyi 5W-30');

    $evidence = ServiceEvidence::query()->sole();
    $disk = Storage::disk(StoreEvidence::DISK);

    expect($evidence->service_visit_id)->toBe($visit->getKey())
        ->and($evidence->type)->toBe(EvidenceType::Photo)
        ->and($evidence->disk)->toBe(StoreEvidence::DISK)
        ->and($evidence->mime)->toBe('image/jpeg')
        ->and($evidence->original_name)->toBe('a.jpg')
        ->and($evidence->uploaded_by_user_id)->toBe($this->mechanic->getKey())
        ->and($evidence->path)->toStartWith('visits/'.$visit->public_id.'/')
        ->and($evidence->path)->toEndWith('.jpg')
        ->and($evidence->sha256)->toMatch('/^[0-9a-f]{64}$/');

    $disk->assertExists($evidence->path);

    $bytes = (string) $disk->get($evidence->path);

    expect(hash('sha256', $bytes))->toBe($evidence->sha256)
        ->and(strlen($bytes))->toBe($evidence->size)
        // Rasm qayta kodlangan (EXIF yo'q) va haqiqiy JPEG.
        ->and(getimagesizefromstring($bytes))->toMatchArray([0 => 1200, 1 => 800, 'mime' => 'image/jpeg']);
});

it('surat va chek (PDF) birga yuklanadi: turlar to\'g\'ri ajratiladi', function (): void {
    $pdf = UploadedFile::fake()->createWithContent('chek.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");

    Livewire::withQueryParams(['vehicle' => $this->vehicle->public_id])
        ->test(CreateServiceVisit::class)
        ->fillForm(visitWizardData([
            'photos' => [UploadedFile::fake()->image('old.png', 640, 480), UploadedFile::fake()->image('orqa.jpg', 640, 480)],
            'receipts' => [$pdf],
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $visit = ServiceVisit::query()->sole();
    $evidence = $visit->evidence()->orderBy('id')->get();

    expect($evidence)->toHaveCount(3)
        ->and($evidence->where('type', EvidenceType::Photo)->pluck('mime')->sort()->values()->all())->toBe(['image/jpeg', 'image/png'])
        ->and($evidence->where('type', EvidenceType::Receipt)->sole()->mime)->toBe('application/pdf');

    foreach ($evidence as $row) {
        Storage::disk(StoreEvidence::DISK)->assertExists($row->path);
        expect($row->sha256)->toBe(hash('sha256', (string) Storage::disk(StoreEvidence::DISK)->get($row->path)));
    }
});

it('dalilsiz ham tashrif yaratiladi, diskka hech narsa yozilmaydi', function (): void {
    Livewire::withQueryParams(['vehicle' => $this->vehicle->public_id])
        ->test(CreateServiceVisit::class)
        ->fillForm(visitWizardData())
        ->call('create')
        ->assertHasNoFormErrors();

    expect(ServiceVisit::query()->sole()->status)->toBe(VisitStatus::Draft)
        ->and(ServiceEvidence::query()->count())->toBe(0)
        ->and(Storage::disk(StoreEvidence::DISK)->allFiles())->toBe([]);
});

it('ruxsat etilmagan turdagi fayl (surat o\'rniga PDF) forma xatosi beradi, tashrif yaratilmaydi', function (): void {
    $pdf = UploadedFile::fake()->createWithContent('chek.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");

    Livewire::withQueryParams(['vehicle' => $this->vehicle->public_id])
        ->test(CreateServiceVisit::class)
        ->fillForm(visitWizardData(['photos' => [$pdf]]))
        ->call('create')
        ->assertHasFormErrors(['photos']);

    expect(ServiceVisit::query()->count())->toBe(0)
        ->and(Storage::disk(StoreEvidence::DISK)->allFiles())->toBe([]);
});
