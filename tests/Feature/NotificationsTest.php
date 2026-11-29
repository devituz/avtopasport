<?php

declare(strict_types=1);

use App\Actions\Disputes\OpenDispute;
use App\Actions\Disputes\ResolveDispute;
use App\Actions\Ownership\VerifyOwnership;
use App\Enums\DisputeStatus;
use App\Enums\OwnershipStatus;
use App\Enums\VisitStatus;
use App\Models\Ownership;
use App\Models\User;
use App\Notifications\DisputeOpened;
use App\Notifications\DisputeResolved;
use App\Notifications\OwnershipRejected;
use App\Notifications\OwnershipVerified;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/* FR-11: bildirishnomalar Filament qo'ng'irog'ida va garajda ko'rinadi, havola to'g'ri panelga olib boradi. */

/**
 * Filament qo'ng'irog'i (DatabaseNotifications::getNotificationsQuery) aynan shu so'rovni ishlatadi.
 */
function filamentNotificationsOf(User $user): Collection
{
    return $user->notifications()->where('data->format', 'filament')->get();
}

describe('nizo bildirishnomalari', function (): void {
    beforeEach(function (): void {
        ['vehicle' => $this->vehicle, 'owner' => $this->owner] = makeOwnedVehicle();
        ['workshop' => $this->workshop, 'admin' => $this->admin] = makeWorkshop();
        $this->visit = makeVisit(['vehicle_id' => $this->vehicle->getKey(), 'workshop_id' => $this->workshop->getKey()], VisitStatus::Confirmed);
    });

    it('e\'tiroz ochilsa ustaxona adminiga Filament formatida, tenant tashrifiga havola bilan yoziladi', function (): void {
        app(OpenDispute::class)->handle($this->owner, $this->visit, 'Bu ish umuman bajarilmagan edi.');

        $rows = filamentNotificationsOf($this->admin);
        expect($rows)->toHaveCount(1);

        $notification = $rows->first();
        $url = '/workshop/'.$this->workshop->slug.'/visits/'.$this->visit->public_id;

        expect($notification->type)->toBe(DisputeOpened::class)
            ->and($notification->data['type'])->toBe('dispute_opened')
            ->and($notification->data['url'])->toBe($url)
            ->and($notification->data['actions'][0]['url'])->toBe($url)
            ->and($notification->data['body'])->toContain($this->vehicle->brand);

        // Filament o'zi qayta tiklay oladi (qo'ng'iroqdagi ko'rinish).
        $filament = FilamentNotification::fromDatabase($notification);
        expect($filament->getTitle())->toBe('Yangi e‘tiroz')
            ->and($filament->getActions())->toHaveCount(1);
    });

    it('nizo hal qilinsa: ega → garajdagi mashina, ustaxona admini → paneldagi tashrif', function (): void {
        $dispute = app(OpenDispute::class)->handle($this->owner, $this->visit, 'Bu ish umuman bajarilmagan edi.');
        $moderator = User::factory()->moderator()->create();

        app(ResolveDispute::class)->handle($moderator, $dispute, DisputeStatus::Rejected, 'Dalillar yozuvni tasdiqlaydi.');

        $ownerNote = filamentNotificationsOf($this->owner)->firstWhere('type', DisputeResolved::class);
        $adminNote = filamentNotificationsOf($this->admin)->firstWhere('type', DisputeResolved::class);

        expect($ownerNote->data['url'])->toBe('/garage/vehicles/'.$this->vehicle->public_id)
            ->and($adminNote->data['url'])->toBe('/workshop/'.$this->workshop->slug.'/visits/'.$this->visit->public_id)
            ->and($ownerNote->data['body'])->toContain('Dalillar yozuvni tasdiqlaydi.');
    });
});

describe('egalik da\'vosi natijasi', function (): void {
    beforeEach(function (): void {
        ['vehicle' => $this->vehicle, 'owner' => $this->claimant, 'ownership' => $this->ownership]
            = makeOwnedVehicle(status: OwnershipStatus::PendingVerification);
        $this->moderator = User::factory()->moderator()->create();
    });

    it('rad etilsa da\'vogarga sabab bilan OwnershipRejected keladi', function (): void {
        app(VerifyOwnership::class)->handle($this->moderator, $this->ownership, false, 'Texpasport surati o‘qilmaydi');

        $note = filamentNotificationsOf($this->claimant)->sole();

        expect($note->type)->toBe(OwnershipRejected::class)
            ->and($note->data['reason'])->toBe('Texpasport surati o‘qilmaydi')
            ->and($note->data['body'])->toContain('Texpasport surati o‘qilmaydi')
            ->and($note->data['body'])->toContain($this->vehicle->vin)
            ->and($note->data['url'])->toBe('/garage#rejected-claims');
    });

    it('tasdiqlansa OwnershipVerified mashina sahifasiga olib boradi', function (): void {
        app(VerifyOwnership::class)->handle($this->moderator, $this->ownership, true);

        $note = filamentNotificationsOf($this->claimant)->sole();

        expect($note->type)->toBe(OwnershipVerified::class)
            ->and($note->data['url'])->toBe('/garage/vehicles/'.$this->vehicle->public_id);
    });

    it('garajda "Rad etilgan da\'volar": faqat o\'ziniki, oxirgi 30 kun, qayta da\'vo qilinmaganlar', function (): void {
        app(VerifyOwnership::class)->handle($this->moderator, $this->ownership, false, 'VIN hujjatga mos emas');

        // Boshqa foydalanuvchining rad etilgan da'vosi ko'rinmaydi.
        ['ownership' => $foreign] = makeOwnedVehicle(status: OwnershipStatus::PendingVerification);
        app(VerifyOwnership::class)->handle($this->moderator, $foreign, false, 'Begona');

        // 30 kundan eski rad etish ko'rinmaydi.
        ['ownership' => $old] = makeOwnedVehicle(owner: $this->claimant, status: OwnershipStatus::PendingVerification);
        app(VerifyOwnership::class)->handle($this->moderator, $old, false, 'Eski');
        Ownership::query()->whereKey($old->getKey())->update(['verified_at' => now()->subDays(31)]);

        // Qayta da'vo qilingan mashinaning eski rad etilishi ko'rinmaydi.
        ['vehicle' => $retried, 'ownership' => $first] = makeOwnedVehicle(owner: $this->claimant, status: OwnershipStatus::PendingVerification);
        app(VerifyOwnership::class)->handle($this->moderator, $first, false, 'Birinchi urinish');
        Ownership::factory()->create([
            'vehicle_id' => $retried->getKey(),
            'user_id' => $this->claimant->getKey(),
            'status' => OwnershipStatus::PendingVerification,
        ]);

        $this->actingAs($this->claimant)
            ->get(route('garage'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Garage/Index')
                ->has('rejectedClaims', 1)
                ->where('rejectedClaims.0.reason', 'VIN hujjatga mos emas')
                ->where('rejectedClaims.0.vehicle.vin', $this->vehicle->vin)
                ->where('rejectedClaims.0.vehicle.brand', $this->vehicle->brand)
                ->whereType('rejectedClaims.0.rejected_at', 'string'));
    });
});

describe('garaj qo\'ng\'irog\'i (Inertia)', function (): void {
    beforeEach(function (): void {
        ['vehicle' => $this->vehicle, 'owner' => $this->claimant, 'ownership' => $this->ownership]
            = makeOwnedVehicle(status: OwnershipStatus::PendingVerification);
        app(VerifyOwnership::class)->handle(User::factory()->moderator()->create(), $this->ownership, false, 'Hujjat aniq emas');
    });

    it('o\'qilmaganlar soni va oxirgi bildirishnomalar ulashiladi (eski format ham o\'qiladi)', function (): void {
        // Eski (Filament formatisiz) yozuv: `message` va url'siz.
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\WorkshopVerified',
            'notifiable_type' => 'user',
            'notifiable_id' => $this->claimant->getKey(),
            'data' => json_encode(['type' => 'workshop_verified', 'title' => 'Eski', 'message' => 'Eski matn']),
            'read_at' => now(),
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $this->actingAs($this->claimant)
            ->get(route('garage'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('notifications.unread', 1)
                ->has('notifications.items', 2)
                ->where('notifications.items.0.title', 'Egalik da‘vosi rad etildi')
                ->where('notifications.items.0.url', '/garage#rejected-claims')
                ->where('notifications.items.0.read_at', null)
                ->where('notifications.items.1.body', 'Eski matn')
                ->where('notifications.items.1.url', null));
    });

    it('POST /garage/notifications/read: id bilan bittasi, idsiz hammasi; begona yozuvga tegmaydi', function (): void {
        $stranger = User::factory()->create();
        ['ownership' => $foreign] = makeOwnedVehicle(owner: $stranger, status: OwnershipStatus::PendingVerification);
        app(VerifyOwnership::class)->handle(User::factory()->moderator()->create(), $foreign, false, 'Begona');
        $foreignId = $stranger->notifications()->value('id');

        // Ikkinchi bildirishnoma.
        ['ownership' => $second] = makeOwnedVehicle(owner: $this->claimant, status: OwnershipStatus::PendingVerification);
        app(VerifyOwnership::class)->handle(User::factory()->moderator()->create(), $second, true);

        expect($this->claimant->unreadNotifications()->count())->toBe(2);
        $oneId = $this->claimant->notifications()->latest()->value('id');

        $this->actingAs($this->claimant)
            ->from(route('garage'))
            ->post(route('notifications.read'), ['id' => $oneId])
            ->assertRedirect(route('garage'));
        expect($this->claimant->unreadNotifications()->count())->toBe(1);

        // Begona id — hech narsa o'zgarmaydi.
        $this->post(route('notifications.read'), ['id' => $foreignId])->assertRedirect();
        expect($stranger->unreadNotifications()->count())->toBe(1);

        $this->post(route('notifications.read'))->assertRedirect();
        expect($this->claimant->unreadNotifications()->count())->toBe(0)
            ->and($stranger->unreadNotifications()->count())->toBe(1);
    });

    it('mehmon o\'qilgan qila olmaydi', function (): void {
        $this->post(route('notifications.read'))->assertRedirect(route('login'));
    });
});

it('migratsiya eski yozuvlarni Filament formatiga o\'tkazadi va havolani tiklaydi', function (): void {
    ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
    ['workshop' => $workshop, 'admin' => $admin] = makeWorkshop();
    $visit = makeVisit(['vehicle_id' => $vehicle->getKey(), 'workshop_id' => $workshop->getKey()], VisitStatus::Confirmed);

    $legacy = static function (User $user, string $class, array $data): string {
        $id = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $id,
            'type' => $class,
            'notifiable_type' => 'user',
            'notifiable_id' => $user->getKey(),
            'data' => json_encode($data),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    };

    $opened = $legacy($admin, DisputeOpened::class, [
        'type' => 'dispute_opened', 'title' => 'Yangi e‘tiroz', 'message' => 'Matn', 'visit_public_id' => $visit->public_id, 'dispute_public_id' => 'x',
    ]);
    $confirmed = $legacy($owner, 'App\\Notifications\\VisitConfirmed', [
        'type' => 'visit_confirmed', 'title' => 'Tasdiqlandi', 'message' => 'Matn 2', 'visit_public_id' => $visit->public_id, 'vehicle_public_id' => $vehicle->public_id,
    ]);

    $migration = require database_path('migrations/2026_11_29_100000_upgrade_notifications_to_filament_format.php');
    $migration->up();
    $migration->up(); // idempotent

    $openedData = json_decode((string) DB::table('notifications')->where('id', $opened)->value('data'), true);
    $confirmedData = json_decode((string) DB::table('notifications')->where('id', $confirmed)->value('data'), true);

    expect($openedData['format'])->toBe('filament')
        ->and($openedData['body'])->toBe('Matn')
        ->and($openedData['message'])->toBe('Matn')
        ->and($openedData['url'])->toBe('/workshop/'.$workshop->slug.'/visits/'.$visit->public_id)
        ->and($confirmedData['url'])->toBe('/garage/vehicles/'.$vehicle->public_id)
        ->and(filamentNotificationsOf($admin))->toHaveCount(1);
});

describe('o\'zbekcha sanalar', function (): void {
    it('Carbon lotin yozuvida: "28-noyabr", "3 soat avval"', function (): void {
        $date = Carbon::create(2026, 11, 28, 10);

        expect(mb_strtolower($date->translatedFormat('j-F')))->toBe('28-noyabr')
            ->and(Carbon::now()->subHours(3)->diffForHumans())->toBe('3 soat avval');
    });

    it('DatePicker global sozlamasi: uz, native emas, d.m.Y, hafta dushanbadan', function (): void {
        $picker = DatePicker::make('visit_date');

        expect($picker->getLocale())->toBe('uz')
            ->and($picker->isNative())->toBeFalse()
            ->and($picker->getDisplayFormat())->toBe('d.m.Y')
            ->and($picker->getFirstDayOfWeek())->toBe(1);
    });

    it('panel sahifalariga dayjs o\'zbekcha lokali ulanadi (ikkala panel)', function (string $path): void {
        $this->get($path)
            ->assertOk()
            ->assertSee('__avtopasportUz', false)
            ->assertSee('Noyabr', false);
    })->with(['/admin/login', '/workshop/login']);
});
