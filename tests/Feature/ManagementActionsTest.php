<?php

declare(strict_types=1);

use App\Actions\Users\ChangePlatformRole;
use App\Actions\Workshops\SetMemberActive;
use App\Actions\Workshops\UpdateWorkshopProfile;
use App\Enums\PlatformRole;
use App\Enums\WorkshopRole;
use App\Enums\WorkshopStatus;
use App\Exceptions\DomainException;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkshopMember;

it('ChangePlatformRole: rol o\'zgaradi va audit yoziladi', function (): void {
    $admin = User::factory()->create(['platform_role' => PlatformRole::SuperAdmin]);
    $target = User::factory()->create();

    app(ChangePlatformRole::class)->handle($admin, $target, PlatformRole::Moderator);

    $log = AuditLog::query()->where('action', 'user.role_changed')->sole();

    expect($target->fresh()->platform_role)->toBe(PlatformRole::Moderator)
        ->and($target->platform_role)->toBe(PlatformRole::Moderator)
        ->and($log->entity_type)->toBe('user')
        ->and($log->entity_id)->toBe($target->getKey())
        ->and($log->actor_user_id)->toBe($admin->getKey())
        ->and($log->old_values)->toBe(['platform_role' => 'user'])
        ->and($log->new_values)->toBe(['platform_role' => 'moderator']);

    // Bir xil rol — yangi audit yozuvi yo'q.
    app(ChangePlatformRole::class)->handle($admin, $target, PlatformRole::Moderator);
    expect(AuditLog::query()->where('action', 'user.role_changed')->count())->toBe(1);
});

it('ChangePlatformRole: o\'z rolini va oxirgi super adminni o\'zgartirib bo\'lmaydi', function (): void {
    $admin = User::factory()->create(['platform_role' => PlatformRole::SuperAdmin]);
    $second = User::factory()->create(['platform_role' => PlatformRole::SuperAdmin]);

    expect(fn () => app(ChangePlatformRole::class)->handle($admin, $admin, PlatformRole::User))
        ->toThrow(DomainException::class);

    app(ChangePlatformRole::class)->handle($admin, $second, PlatformRole::User);

    // Endi $admin — yagona super admin; $second (endi oddiy user) uni pasaytira olmaydi.
    expect(fn () => app(ChangePlatformRole::class)->handle($second, $admin, PlatformRole::User))
        ->toThrow(DomainException::class, 'Oxirgi super admin');

    expect($admin->fresh()->platform_role)->toBe(PlatformRole::SuperAdmin);
});

it('SetMemberActive: faolsizlantirish va qayta faollashtirish audit bilan', function (): void {
    ['workshop' => $workshop, 'admin' => $admin, 'mechanic' => $mechanic] = makeWorkshop();
    $member = WorkshopMember::query()->where('workshop_id', $workshop->getKey())->where('user_id', $mechanic->getKey())->sole();

    app(SetMemberActive::class)->handle($admin, $member, false);

    expect($member->fresh()->active)->toBeFalse()
        ->and($mechanic->roleIn($workshop))->toBeNull()
        ->and(AuditLog::query()->where('action', 'workshop.member_deactivated')->where('entity_id', $member->getKey())->count())->toBe(1);

    app(SetMemberActive::class)->handle($admin, $member, true);
    app(SetMemberActive::class)->handle($admin, $member, true);

    expect($member->fresh()->active)->toBeTrue()
        ->and($member->fresh()->role)->toBe(WorkshopRole::Mechanic)
        ->and(AuditLog::query()->where('action', 'workshop.member_reactivated')->count())->toBe(1);
});

it('SetMemberActive: o\'zini va oxirgi adminni faolsizlantirib bo\'lmaydi', function (): void {
    ['workshop' => $workshop, 'admin' => $admin, 'mechanic' => $mechanic] = makeWorkshop();
    $adminMember = WorkshopMember::query()->where('workshop_id', $workshop->getKey())->where('user_id', $admin->getKey())->sole();

    expect(fn () => app(SetMemberActive::class)->handle($admin, $adminMember, false))
        ->toThrow(DomainException::class)
        ->and(fn () => app(SetMemberActive::class)->handle($mechanic, $adminMember, false))
        ->toThrow(DomainException::class, 'oxirgi admin');

    $second = memberOf($workshop, WorkshopRole::Admin);
    app(SetMemberActive::class)->handle($second, $adminMember, false);

    expect($adminMember->fresh()->active)->toBeFalse();
});

it('UpdateWorkshopProfile: faqat ruxsat etilgan maydonlar, telefon normallashadi, audit faqat o\'zgarganlar', function (): void {
    ['workshop' => $workshop, 'admin' => $admin] = makeWorkshop();
    $stir = $workshop->stir;
    $slug = $workshop->slug;

    app(UpdateWorkshopProfile::class)->handle($admin, $workshop, [
        'name' => '  Yangi Servis ',
        'address' => $workshop->address,
        'city' => $workshop->city,
        'phone' => '71 200 00 01',
        'lat' => '',
        'lng' => null,
        'stir' => '999999999',
        'status' => WorkshopStatus::Blocked->value,
        'slug' => 'hacked',
    ]);

    $fresh = $workshop->fresh();
    $log = AuditLog::query()->where('action', 'workshop.profile_updated')->sole();

    expect($fresh->name)->toBe('Yangi Servis')
        ->and($fresh->phone)->toBe('+998712000001')
        ->and($fresh->stir)->toBe($stir)
        ->and($fresh->slug)->toBe($slug)
        ->and($fresh->status)->toBe(WorkshopStatus::Verified)
        ->and($log->entity_type)->toBe('workshop')
        ->and($log->new_values['name'])->toBe('Yangi Servis')
        ->and($log->new_values)->not->toHaveKey('city')
        ->and($log->new_values)->not->toHaveKey('stir');
});

it('UpdateWorkshopProfile: bo\'sh nom, noto\'g\'ri telefon va koordinata rad etiladi', function (array $override): void {
    ['workshop' => $workshop, 'admin' => $admin] = makeWorkshop();

    $data = array_merge([
        'name' => $workshop->name,
        'address' => $workshop->address,
        'city' => $workshop->city,
        'phone' => $workshop->phone,
    ], $override);

    expect(fn () => app(UpdateWorkshopProfile::class)->handle($admin, $workshop, $data))
        ->toThrow(DomainException::class);

    expect(AuditLog::query()->where('action', 'workshop.profile_updated')->count())->toBe(0);
})->with([
    'bo\'sh nom' => [['name' => '   ']],
    'noto\'g\'ri telefon' => [['phone' => '12345']],
    'kenglik chegaradan tashqari' => [['lat' => 120]],
]);
