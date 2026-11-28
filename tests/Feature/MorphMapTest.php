<?php

declare(strict_types=1);

use App\Actions\Ownership\InitiateTransfer;
use App\Enums\PlatformRole;
use App\Filament\Admin\Resources\AuditLogs\AuditLogResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\TransferInitiated;
use App\Providers\AppServiceProvider;
use App\Support\AuditLogger;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

it('barcha modellar morph map\'da qisqa nom bilan ro\'yxatdan o\'tgan', function (): void {
    $models = collect(File::files(app_path('Models')))
        ->map(static fn (SplFileInfo $file): string => 'App\\Models\\'.$file->getBasename('.php'))
        ->filter(static fn (string $class): bool => is_subclass_of($class, Model::class))
        ->values();

    expect($models)->not->toBeEmpty()
        ->and(Relation::requiresMorphMap())->toBeTrue();

    foreach ($models as $class) {
        $alias = (new $class)->getMorphClass();

        expect($alias)->toBe(Str::snake(class_basename($class)))
            ->and(Relation::getMorphedModel($alias))->toBe($class)
            ->and(AppServiceProvider::MORPH_MAP[$alias] ?? null)->toBe($class);
    }
});

it('audit entity_type qisqa nom, entity() munosabati ishlaydi, zanjir butun', function (): void {
    ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();

    $log = AuditLogger::log('test.morph', $vehicle, null, ['x' => 1], $owner);

    expect($log->entity_type)->toBe('vehicle')
        ->and($log->fresh()->entity)->toBeInstanceOf(Vehicle::class)
        ->and($log->fresh()->entity->is($vehicle))->toBeTrue()
        ->and(AuditLogger::verify())->toBeNull();
});

it('eski (to\'liq klass nomli) audit yozuvlari ham o\'qiladi va yorlig\'i bir xil', function (): void {
    ['vehicle' => $vehicle] = makeOwnedVehicle();

    $legacy = AuditLog::factory()->create(['entity_type' => Vehicle::class, 'entity_id' => $vehicle->getKey()]);

    expect($legacy->fresh()->entity?->is($vehicle))->toBeTrue()
        ->and(AuditLogResource::entityLabel(Vehicle::class))->toBe('Mashina')
        ->and(AuditLogResource::entityLabel('vehicle'))->toBe('Mashina')
        ->and(AuditLogResource::entityLabel('service_visit'))->toBe('Tashrif')
        ->and(AuditLogResource::entityLabel('App\\Models\\OwnershipTransfer'))->toBe('Egalik o‘tkazmasi');
});

it('bildirishnomalar notifiable_type = user bilan saqlanadi va o\'qiladi', function (): void {
    ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
    $buyer = User::factory()->create(['phone' => '+998901112233']);

    $transfer = app(InitiateTransfer::class)->handle($owner, $vehicle, $buyer->phone);

    expect(DB::table('notifications')->value('notifiable_type'))->toBe('user')
        ->and($buyer->notifications()->count())->toBe(1)
        ->and($buyer->notifications()->first()->type)->toBe(TransferInitiated::class)
        ->and($buyer->notifications()->first()->data['transfer_public_id'])->toBe($transfer->public_id);
});

it('admin panel audit jurnali sahifasi ochiladi', function (): void {
    ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
    AuditLogger::log('test.morph', $vehicle, null, null, $owner);

    $this->actingAs(User::factory()->create(['platform_role' => PlatformRole::Moderator]))
        ->get('/admin/audit-logs')
        ->assertOk();
});

it('DemoSeeder morph map bilan ishlaydi: barcha audit turlari qisqa nom, zanjir butun', function (): void {
    $this->seed(DemoSeeder::class);

    $types = AuditLog::query()->distinct()->pluck('entity_type');

    expect($types)->not->toBeEmpty()
        ->and($types->reject(static fn (string $t): bool => isset(AppServiceProvider::MORPH_MAP[$t]))->all())->toBe([])
        ->and(DB::table('notifications')->where('notifiable_type', '!=', 'user')->count())->toBe(0)
        ->and(AuditLogger::verify())->toBeNull();
});
