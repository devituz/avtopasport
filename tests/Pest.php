<?php

declare(strict_types=1);

use App\Enums\OwnershipStatus;
use App\Enums\VehicleStatus;
use App\Enums\VisitStatus;
use App\Enums\WorkshopRole;
use App\Enums\WorkshopStatus;
use App\Models\Ownership;
use App\Models\ServiceEvidence;
use App\Models\ServiceItem;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Models\WorkshopMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature testlar va DB talab qiladigan Unit testlar (tests/Unit/Db) Laravel ilovasini
| ishga tushiradi; baza SQLite :memory: (lokal) yoki PostgreSQL (CI, `make test-pg`) bo'lishi mumkin.
| Toza Unit testlar (VinValidator, PlateMasker) ilovasiz ishlaydi.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function (): void {
        isolateEvidenceDisk();
    })
    ->afterEach(function (): void {
        cleanupEvidenceDisk();
    })
    ->in('Feature', 'Unit/Db');

/*
|--------------------------------------------------------------------------
| Dalillar diskini izolyatsiya qilish
|--------------------------------------------------------------------------
|
| `evidence` diski (tashrif dalillari + texpasport hujjatlari) har test uchun konteynerning /tmp ostidagi
| alohida ildizga yo'naltiriladi — testlar loyihaning storage/app/private/evidence katalogiga hech narsa
| yozmaydi. Storage::fake() ishlatilmaydi: u storage/framework/testing ostiga (bind-mount, macOS virtiofs)
| yozadi va bir xil nomli katalogni qayta yaratishda beqaror.
|
*/

function isolateEvidenceDisk(): string
{
    $root = sys_get_temp_dir().'/ap-evidence-'.bin2hex(random_bytes(8));

    Storage::set('evidence', Storage::build([
        'driver' => 'local',
        'root' => $root,
        'visibility' => 'private',
        'serve' => false,
        'throw' => true,
        'report' => false,
    ]));

    $GLOBALS['__ap_evidence_root'] = $root;

    return $root;
}

function cleanupEvidenceDisk(): void
{
    $root = $GLOBALS['__ap_evidence_root'] ?? null;
    unset($GLOBALS['__ap_evidence_root']);

    if (is_string($root) && str_starts_with($root, sys_get_temp_dir().'/ap-evidence-')) {
        File::deleteDirectory($root);
    }

    // Livewire fayl yuklash testlari vaqtinchalik fayllarni shu soxta diskka yozadi (validatsiyadan o'tmaganlari qoladi).
    $livewireTmp = storage_path('framework/testing/disks/tmp-for-tests');

    if (is_dir($livewireTmp)) {
        File::deleteDirectory($livewireTmp);
    }
}

/*
|--------------------------------------------------------------------------
| Yordamchi funksiyalar
|--------------------------------------------------------------------------
*/

/**
 * Ustaxona va unga aktiv a'zo qilingan foydalanuvchi.
 */
function memberOf(Workshop $workshop, WorkshopRole $role = WorkshopRole::Mechanic, ?User $user = null): User
{
    $user ??= User::factory()->create();

    WorkshopMember::factory()->create([
        'workshop_id' => $workshop->getKey(),
        'user_id' => $user->getKey(),
        'role' => $role,
        'active' => true,
    ]);

    return $user;
}

/**
 * @return array{workshop: Workshop, admin: User, mechanic: User}
 */
function makeWorkshop(WorkshopStatus $status = WorkshopStatus::Verified): array
{
    $workshop = Workshop::factory()->create([
        'status' => $status,
        'verified_at' => $status === WorkshopStatus::Verified ? now() : null,
    ]);

    return [
        'workshop' => $workshop,
        'admin' => memberOf($workshop, WorkshopRole::Admin),
        'mechanic' => memberOf($workshop, WorkshopRole::Mechanic),
    ];
}

/**
 * Joriy egasi bor mashina.
 *
 * @return array{vehicle: Vehicle, owner: User, ownership: Ownership}
 */
function makeOwnedVehicle(?User $owner = null, OwnershipStatus $status = OwnershipStatus::Active): array
{
    $owner ??= User::factory()->create();

    $vehicle = Vehicle::factory()->create([
        'status' => $status === OwnershipStatus::Active ? VehicleStatus::Verified : VehicleStatus::Claimed,
        'created_by_user_id' => $owner->getKey(),
    ]);

    $ownership = Ownership::factory()->create([
        'vehicle_id' => $vehicle->getKey(),
        'user_id' => $owner->getKey(),
        'status' => $status,
    ]);

    return ['vehicle' => $vehicle, 'owner' => $owner, 'ownership' => $ownership];
}

/**
 * Tashrifni draft holatida yaratib (ish/dalil bilan), keyin model orqali kerakli holatga ketma-ket o'tkazadi.
 * Model guard'lari tasdiqlangan tashrifga ish/dalil qo'shishga ruxsat bermaydi — shuning uchun shu tartib.
 *
 * @param  array<string, mixed>  $attributes
 */
function makeVisit(
    array $attributes = [],
    VisitStatus $status = VisitStatus::Draft,
    bool $withItem = true,
    bool $withEvidence = false,
    ?User $confirmer = null,
): ServiceVisit {
    $finalAttributes = array_intersect_key($attributes, array_flip(['confirmed_at', 'owner_ack_at', 'self_confirmed']));
    $createAttributes = array_diff_key($attributes, $finalAttributes);

    /** @var ServiceVisit $visit */
    $visit = ServiceVisit::factory()->create(array_merge(['status' => VisitStatus::Draft], $createAttributes));

    if ($withItem) {
        ServiceItem::factory()->create(['service_visit_id' => $visit->getKey()]);
    }

    if ($withEvidence) {
        ServiceEvidence::factory()->create(['service_visit_id' => $visit->getKey()]);
    }

    if ($status === VisitStatus::Draft) {
        return $visit->refresh();
    }

    $visit->update(['status' => VisitStatus::Submitted, 'submitted_at' => now()]);

    if ($status === VisitStatus::Submitted) {
        return $visit->refresh();
    }

    $visit->update([
        'status' => VisitStatus::Confirmed,
        'confirmed_at' => $finalAttributes['confirmed_at'] ?? now(),
        'confirmed_by_user_id' => ($confirmer ?? User::factory()->create())->getKey(),
        'self_confirmed' => $finalAttributes['self_confirmed'] ?? false,
    ]);

    if (array_key_exists('owner_ack_at', $finalAttributes)) {
        $visit->update(['owner_ack_at' => $finalAttributes['owner_ack_at']]);
    }

    if ($status === VisitStatus::Disputed) {
        $visit->update(['status' => VisitStatus::Disputed]);
    }

    return $visit->refresh();
}

/**
 * Tashrif uchun xizmat ishlari (CreateVisit / UpdateDraftVisit formatida).
 *
 * @return list<array<string, mixed>>
 */
function visitItems(int $count = 1): array
{
    return array_map(static fn (int $i): array => [
        'category' => 'engine_oil',
        'action' => 'replaced',
        'description' => "Moy almashtirildi #{$i}",
        'part_name' => 'Motor moyi 5W-30',
        'quantity' => 4,
        'price' => 250_000,
    ], range(1, $count));
}

/**
 * Audit jurnalini "buzish"ni simulyatsiya qilish: PostgreSQL'da append-only trigger to'g'ridan-to'g'ri
 * UPDATE/DELETE'ni rad etadi, shuning uchun callback davomida foydalanuvchi triggerlari o'chiriladi
 * (DB superuser/egasi hujumini taqlid qiladi). SQLite'da trigger yo'q — callback shunchaki bajariladi.
 */
function tamperAuditLogs(Closure $callback): mixed
{
    if (DB::getDriverName() !== 'pgsql') {
        return $callback();
    }

    DB::statement('ALTER TABLE audit_logs DISABLE TRIGGER USER');

    try {
        return $callback();
    } finally {
        DB::statement('ALTER TABLE audit_logs ENABLE TRIGGER USER');
    }
}

/**
 * DB xatosi kutilgan operatsiyani savepoint ichida bajaradi. PostgreSQL'da xato bergan so'rov butun
 * tranzaksiyani "aborted" (25P02) holatiga o'tkazadi; savepoint'ga qaytish RefreshDatabase'ning tashqi
 * tranzaksiyasini tirik qoldiradi, shunda testda keyingi so'rovlar ishlaydi.
 */
function inSavepoint(Closure $callback): Closure
{
    return static fn (): mixed => DB::transaction($callback);
}
