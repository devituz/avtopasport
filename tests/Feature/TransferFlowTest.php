<?php

declare(strict_types=1);

use App\Actions\Access\IssueGrantCode;
use App\Actions\Access\RedeemGrantCode;
use App\Actions\Ownership\AcceptTransfer;
use App\Actions\Ownership\CancelTransfer;
use App\Actions\Ownership\DeclineTransfer;
use App\Actions\Ownership\InitiateTransfer;
use App\Actions\Sharing\CreateShareLink;
use App\Actions\Sharing\ResolveShareLink;
use App\Enums\OwnershipStatus;
use App\Enums\TransferStatus;
use App\Exceptions\DomainException;
use App\Models\AuditLog;
use App\Models\Ownership;
use App\Models\OwnershipTransfer;
use App\Models\ServiceVisit;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\VehicleAccessGrant;
use App\Notifications\TransferInitiated;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    Notification::fake();
    ['vehicle' => $this->vehicle, 'owner' => $this->owner, 'ownership' => $this->ownership] = makeOwnedVehicle();
    $this->buyer = User::factory()->create(['phone' => '+998901112233']);
});

function initiate(object $test, string $phone = '+998901112233'): OwnershipTransfer
{
    return app(InitiateTransfer::class)->handle($test->owner, $test->vehicle, $phone);
}

it('ega taklif yuboradi: initiated, 72 soat, qabul qiluvchiga notification', function (): void {
    $transfer = initiate($this, '90 111 22 33');

    expect($transfer->status)->toBe(TransferStatus::Initiated)
        ->and($transfer->to_phone)->toBe('+998901112233')
        ->and($transfer->to_user_id)->toBe($this->buyer->getKey())
        ->and($transfer->expires_at->between(now()->addHours(71), now()->addHours(73)))->toBeTrue();

    Notification::assertSentTo($this->buyer, TransferInitiated::class);
});

it('to\'liq oqim: qabul qilingandan keyin yangi ega, eski egalik tugaydi', function (): void {
    $transfer = initiate($this);

    $ownership = app(AcceptTransfer::class)->handle($this->buyer, $transfer);
    $this->vehicle->refresh();

    expect($ownership->status)->toBe(OwnershipStatus::Active)
        ->and($ownership->user_id)->toBe($this->buyer->getKey())
        ->and($this->vehicle->currentOwner()?->getKey())->toBe($this->buyer->getKey())
        ->and($this->vehicle->ownersCount())->toBe(2)
        ->and($this->ownership->fresh()->status)->toBe(OwnershipStatus::Ended)
        ->and($this->ownership->fresh()->ended_at)->not->toBeNull()
        ->and($transfer->fresh()->status)->toBe(TransferStatus::Accepted)
        ->and($transfer->fresh()->decided_at)->not->toBeNull();
});

it('qabul qilinganda eski egasining share link va grant\'lari bekor qilinadi', function (): void {
    ['token' => $token, 'link' => $link] = app(CreateShareLink::class)->handle($this->owner, $this->vehicle, 7, 'OLX');
    ['workshop' => $workshop, 'mechanic' => $mechanic] = makeWorkshop();
    $code = app(IssueGrantCode::class)->handle($this->owner, $this->vehicle);
    $grant = app(RedeemGrantCode::class)->handle($mechanic, $workshop, $this->vehicle, $code);

    expect(Gate::forUser($mechanic)->allows('viewHistory', $this->vehicle))->toBeTrue();

    app(AcceptTransfer::class)->handle($this->buyer, initiate($this));

    expect($link->fresh()->revoked_at)->not->toBeNull()
        ->and($grant->fresh()->revoked_at)->not->toBeNull()
        ->and(VehicleAccessGrant::query()->active()->count())->toBe(0)
        ->and(Gate::forUser($mechanic)->allows('viewHistory', $this->vehicle->fresh()))->toBeFalse();

    try {
        app(ResolveShareLink::class)->handle($token);
        $this->fail('410 kutilgan edi');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(410);
    }
});

it('egalik o\'tgandan keyin ruxsatlar yangi egaga o\'tadi', function (): void {
    app(AcceptTransfer::class)->handle($this->buyer, initiate($this));
    $vehicle = $this->vehicle->fresh();

    expect(Gate::forUser($this->owner)->allows('manage', $vehicle))->toBeFalse()
        ->and(Gate::forUser($this->owner)->allows('viewHistory', $vehicle))->toBeFalse()
        ->and(Gate::forUser($this->buyer)->allows('manage', $vehicle))->toBeTrue()
        ->and(Gate::forUser($this->buyer)->allows('viewHistory', $vehicle))->toBeTrue()
        ->and(fn () => app(InitiateTransfer::class)->handle($this->owner, $vehicle, '+998907776655'))
        ->toThrow(DomainException::class);
});

it('boshqa foydalanuvchi taklifni qabul qila olmaydi', function (): void {
    $transfer = initiate($this);
    $stranger = User::factory()->create();

    expect(fn () => app(AcceptTransfer::class)->handle($stranger, $transfer))->toThrow(DomainException::class)
        ->and(fn () => app(DeclineTransfer::class)->handle($stranger, $transfer))->toThrow(DomainException::class);
    expect($transfer->fresh()->status)->toBe(TransferStatus::Initiated);
});

it('muddati o\'tgan taklifni qabul qilib bo\'lmaydi', function (): void {
    $transfer = initiate($this);
    $this->travel(73)->hours();

    expect(fn () => app(AcceptTransfer::class)->handle($this->buyer, $transfer))->toThrow(DomainException::class);
    expect($this->ownership->fresh()->status)->toBe(OwnershipStatus::Active);
});

it('transfers:expire muddati o\'tgan takliflarni expired qiladi', function (): void {
    $transfer = initiate($this);
    $fresh = OwnershipTransfer::factory()->create(['vehicle_id' => $this->vehicle->getKey(), 'from_user_id' => $this->owner->getKey()]);
    $this->travel(73)->hours();
    $fresh->update(['expires_at' => now()->addHour()]);

    $this->artisan('transfers:expire')->assertSuccessful();

    expect($transfer->fresh()->status)->toBe(TransferStatus::Expired)
        ->and($fresh->fresh()->status)->toBe(TransferStatus::Initiated);
});

it('egasi bo\'lmagan foydalanuvchi taklif yubora olmaydi', function (): void {
    expect(fn () => app(InitiateTransfer::class)->handle(User::factory()->create(), $this->vehicle, '+998901112233'))
        ->toThrow(DomainException::class);
});

it('o\'ziga yoki noto\'g\'ri raqamga taklif yuborib bo\'lmaydi', function (string $phone): void {
    expect(fn () => initiate($this, $phone === 'self' ? $this->owner->phone : $phone))->toThrow(DomainException::class);
})->with(['self', '12345', 'abc']);

it('faol taklif turganda ikkinchisini yuborib bo\'lmaydi', function (): void {
    initiate($this);

    expect(fn () => initiate($this, '+998905554433'))->toThrow(DomainException::class);
});

it('rad etish: declined, egalik o\'zgarmaydi', function (): void {
    $transfer = initiate($this);

    app(DeclineTransfer::class)->handle($this->buyer, $transfer);

    expect($transfer->fresh()->status)->toBe(TransferStatus::Declined)
        ->and($this->vehicle->fresh()->currentOwner()?->getKey())->toBe($this->owner->getKey())
        ->and(fn () => app(AcceptTransfer::class)->handle($this->buyer, $transfer))->toThrow(DomainException::class);
});

it('bekor qilish: faqat yuborgan ega, keyin qabul qilib bo\'lmaydi', function (): void {
    $transfer = initiate($this);

    expect(fn () => app(CancelTransfer::class)->handle($this->buyer, $transfer))->toThrow(DomainException::class);

    app(CancelTransfer::class)->handle($this->owner, $transfer);

    expect($transfer->fresh()->status)->toBe(TransferStatus::Cancelled)
        ->and(fn () => app(AcceptTransfer::class)->handle($this->buyer, $transfer))->toThrow(DomainException::class);

    // Bekor qilingandan keyin yangi taklif yuborish mumkin.
    expect(initiate($this)->status)->toBe(TransferStatus::Initiated);
});

it('ro\'yxatdan o\'tmagan raqamga yuborilgan taklifni keyin ro\'yxatdan o\'tgan foydalanuvchi faqat tasdiqlangan telefon bilan qabul qiladi', function (): void {
    $transfer = initiate($this, '+998977654321');

    expect($transfer->to_user_id)->toBeNull();

    // OTP (P2) yo'q: tasdiqlanmagan telefon bilan ro'yxatdan o'tgan odam mashinani ololmaydi.
    $newcomer = User::factory()->create(['phone' => '+998977654321', 'phone_verified_at' => null]);

    expect(Gate::forUser($newcomer)->allows('accept', $transfer))->toBeFalse()
        ->and(fn () => app(AcceptTransfer::class)->handle($newcomer, $transfer))->toThrow(DomainException::class);

    $newcomer->forceFill(['phone_verified_at' => now()])->save();

    expect(Gate::forUser($newcomer)->allows('accept', $transfer))->toBeTrue();

    app(AcceptTransfer::class)->handle($newcomer, $transfer);

    expect($this->vehicle->fresh()->currentOwner()?->getKey())->toBe($newcomer->getKey());
});

it('taklifni yangilash: taklifdan KEYIN ro\'yxatdan o\'tgan odam egasi qayta yuborgach qabul qila oladi (OTP yo\'q)', function (): void {
    $transfer = initiate($this, '+998977654321');
    $this->travel(10)->hours();

    // OTP yo'q: ro'yxatdan o'tishda phone_verified_at to'ldirilmaydi.
    $newcomer = User::factory()->create(['phone' => '+998977654321', 'phone_verified_at' => null]);

    expect(Gate::forUser($newcomer)->allows('accept', $transfer->fresh()))->toBeFalse();

    // Egasi "Taklifni yangilash" — shu telefonga qayta yuboradi.
    $renewed = initiate($this, '97 765 43 21');

    expect($renewed->getKey())->toBe($transfer->getKey())
        ->and($renewed->wasRecentlyCreated)->toBeFalse()
        ->and(OwnershipTransfer::query()->count())->toBe(1)
        ->and($renewed->to_user_id)->toBe($newcomer->getKey())
        ->and($renewed->status)->toBe(TransferStatus::Initiated)
        ->and($renewed->expires_at->between(now()->addHours(71), now()->addHours(73)))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'transfer.renewed')->sole()->new_values['recipient_linked'])->toBeTrue();

    Notification::assertSentTo($newcomer, TransferInitiated::class);

    expect(Gate::forUser($newcomer)->allows('accept', $renewed))->toBeTrue();

    app(AcceptTransfer::class)->handle($newcomer, $renewed);

    expect($this->vehicle->fresh()->currentOwner()?->getKey())->toBe($newcomer->getKey());
});

it('taklifni yangilash: qabul qiluvchi hali ro\'yxatdan o\'tmagan bo\'lsa faqat muddat uzayadi', function (): void {
    $transfer = initiate($this, '+998977654321');
    $this->travel(48)->hours();

    $renewed = initiate($this, '+998977654321');

    expect($renewed->getKey())->toBe($transfer->getKey())
        ->and($renewed->to_user_id)->toBeNull()
        ->and($renewed->expires_at->between(now()->addHours(71), now()->addHours(73)))->toBeTrue();

    Notification::assertNothingSent();
});

it('faol taklif bor paytda BOSHQA raqamga yuborib bo\'lmaydi, begona yangilay olmaydi', function (): void {
    initiate($this, '+998977654321');

    expect(fn () => initiate($this, '+998901112233'))->toThrow(DomainException::class, '+998 97 765 43 21')
        ->and(fn () => app(InitiateTransfer::class)->handle($this->buyer, $this->vehicle, '+998977654321'))->toThrow(DomainException::class)
        ->and(OwnershipTransfer::query()->count())->toBe(1);
});

it('HTTP: transfers.store qayta chaqirilganda taklif yangilanadi va xabar tushunarli', function (): void {
    $url = route('transfers.store', $this->vehicle);

    $this->actingAs($this->owner)->post($url, ['phone' => '+998977654321'])
        ->assertSessionHas('success', fn (string $m): bool => str_contains($m, 'hali ro‘yxatdan o‘tmagan'));

    $this->actingAs($this->owner)
        ->get(route('vehicles.show', $this->vehicle))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('outgoingTransfer.recipient_linked', false)
            ->where('outgoingTransfer.recipient_registered', false));

    $newcomer = User::factory()->create(['phone' => '+998977654321', 'phone_verified_at' => null]);

    $this->actingAs($this->owner)
        ->get(route('vehicles.show', $this->vehicle))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('outgoingTransfer.recipient_linked', false)
            ->where('outgoingTransfer.recipient_registered', true));

    $this->actingAs($this->owner)->post($url, ['phone' => '+998977654321'])
        ->assertSessionHas('success', fn (string $m): bool => str_contains($m, 'Taklif yangilandi'));

    $this->actingAs($this->owner)
        ->get(route('vehicles.show', $this->vehicle))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('outgoingTransfer.recipient_linked', true));

    $transfer = OwnershipTransfer::query()->sole();

    $this->actingAs($newcomer)->post(route('transfers.accept', $transfer))
        ->assertRedirect(route('vehicles.show', $this->vehicle));

    expect($this->vehicle->fresh()->currentOwner()?->getKey())->toBe($newcomer->getKey());
});

it('policy: accept/decline qabul qiluvchiga, cancel yuboruvchiga', function (): void {
    $transfer = initiate($this);

    expect(Gate::forUser($this->buyer)->allows('accept', $transfer))->toBeTrue()
        ->and(Gate::forUser($this->buyer)->allows('decline', $transfer))->toBeTrue()
        ->and(Gate::forUser($this->buyer)->allows('cancel', $transfer))->toBeFalse()
        ->and(Gate::forUser($this->owner)->allows('cancel', $transfer))->toBeTrue()
        ->and(Gate::forUser($this->owner)->allows('accept', $transfer))->toBeFalse();
});

it('har bir mashinada qabul qilishdan keyin faqat bitta joriy egalik', function (): void {
    app(AcceptTransfer::class)->handle($this->buyer, initiate($this));

    expect(Ownership::query()
        ->where('vehicle_id', $this->vehicle->getKey())
        ->whereNull('ended_at')
        ->count())->toBe(1);
});

it('ShareLink uchun yangi ega yangi havola yarata oladi, eskisi ishlamaydi', function (): void {
    app(AcceptTransfer::class)->handle($this->buyer, initiate($this));

    ['token' => $token] = app(CreateShareLink::class)->handle($this->buyer, $this->vehicle->fresh(), 3, null);

    expect(app(ResolveShareLink::class)->handle($token))->toBeInstanceOf(ShareLink::class)
        ->and(fn () => app(CreateShareLink::class)->handle($this->owner, $this->vehicle->fresh(), 3, null))
        ->toThrow(DomainException::class);
});

it('yangi ega oldingi egasi davridagi yozuvni tasdiqlay olmaydi, lekin e\'tiroz bildira oladi', function (): void {
    $old = ServiceVisit::factory()->confirmed()->create([
        'vehicle_id' => $this->vehicle->id,
        'visit_date' => now()->subDays(5)->toDateString(),
        'confirmed_at' => now()->subDays(5),
    ]);
    $this->ownership->forceFill(['started_at' => now()->subYear()])->save();

    app(AcceptTransfer::class)->handle($this->buyer, initiate($this));

    expect(Gate::forUser($this->buyer)->allows('acknowledge', $old))->toBeFalse()
        ->and(Gate::forUser($this->buyer)->allows('dispute', $old))->toBeTrue();

    // Yangi ega davridagi yozuvni esa tasdiqlay oladi.
    $new = ServiceVisit::factory()->confirmed()->create([
        'vehicle_id' => $this->vehicle->id,
        'visit_date' => now()->addDay()->toDateString(),
        'confirmed_at' => now(),
    ]);
    expect(Gate::forUser($this->buyer)->allows('acknowledge', $new))->toBeTrue();
});

it('egasiz pasportni biriktirgan birinchi ega oldingi yozuvlarni tasdiqlay oladi', function (): void {
    $visit = ServiceVisit::factory()->confirmed()->create([
        'vehicle_id' => $this->vehicle->id,
        'visit_date' => now()->subMonths(3)->toDateString(),
    ]);
    $this->ownership->forceFill(['started_at' => now()->subDay()])->save();

    expect(Gate::forUser($this->owner)->allows('acknowledge', $visit))->toBeTrue();
});
