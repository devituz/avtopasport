<?php

declare(strict_types=1);

use App\Enums\OwnershipStatus;
use App\Enums\PlatformRole;
use App\Enums\VisitStatus;
use App\Enums\WorkshopRole;
use App\Filament\Admin\Resources\Ownerships\OwnershipResource;
use App\Models\User;
use App\Models\WorkshopMember;

it('admin: egalik ko\'rish sahifasida hujjat havolasi, ro\'yxat ochiladi', function (): void {
    ['ownership' => $ownership] = makeOwnedVehicle(status: OwnershipStatus::PendingVerification);
    $moderator = User::factory()->create(['platform_role' => PlatformRole::Moderator]);

    $this->actingAs($moderator)->get('/admin/ownerships')->assertOk();
    $this->actingAs($moderator)->get("/admin/ownerships/{$ownership->getKey()}")
        ->assertOk()
        ->assertSee('Texpasport hujjati')
        ->assertSee('Yuklanmagan');

    expect(OwnershipResource::documentUrl($ownership))->toBeNull();

    $ownership->update(['verification_doc_path' => 'ownership/1-abc.jpg']);

    $this->actingAs($moderator)->get("/admin/ownerships/{$ownership->getKey()}")
        ->assertOk()
        ->assertSee('Hujjatni ochish')
        ->assertSee(route('ownership.document.show', ['ownership' => $ownership->getKey()]));
});

it('admin: foydalanuvchilar ro\'yxati va sahifasi ochiladi', function (): void {
    $admin = User::factory()->create(['platform_role' => PlatformRole::SuperAdmin]);
    $user = User::factory()->create();

    $this->actingAs($admin)->get('/admin/users')->assertOk();
    $this->actingAs($admin)->get('/admin/users/'.$user->getRouteKey())->assertOk();
});

it('ustaxona paneli: tashrif ko\'rish sahifasida inglizcha "Items"/"Evidence" sarlavhasi yo\'q', function (): void {
    ['workshop' => $workshop, 'admin' => $admin] = makeWorkshop();
    $visit = makeVisit(['workshop_id' => $workshop->getKey(), 'created_by_user_id' => $admin->getKey()], VisitStatus::Confirmed, withEvidence: true);

    $html = $this->actingAs($admin)
        ->get("/workshop/{$workshop->slug}/visits/{$visit->getRouteKey()}")
        ->assertOk()
        ->assertSee('Bajarilgan ishlar')
        ->assertSee('Dalillar')
        ->getContent();

    expect($html)->not->toMatch('/>\s*Items\s*</')
        ->and($html)->not->toMatch('/>\s*Evidence\s*</');
});

it('ustaxona paneli: yuklash maydoni matni o\'zbekcha (FilePond labelIdle)', function (): void {
    ['workshop' => $workshop, 'admin' => $admin] = makeWorkshop();

    $html = html_entity_decode($this->actingAs($admin)
        ->get("/workshop/{$workshop->slug}/visits/create")
        ->assertOk()
        ->getContent());

    expect($html)->toContain('Fayllarni shu yerga tashlang')
        ->and($html)->not->toContain('Drag & Drop your files');
});

it('ustaxona paneli: xodimlar va profil sahifalari admin uchun ochiladi', function (): void {
    ['workshop' => $workshop, 'admin' => $admin] = makeWorkshop();
    memberOf($workshop, WorkshopRole::Mechanic);

    $this->actingAs($admin)->get("/workshop/{$workshop->slug}/members")->assertOk();
    $this->actingAs($admin)->get("/workshop/{$workshop->slug}/profile")->assertOk();

    expect(WorkshopMember::query()->where('workshop_id', $workshop->getKey())->count())->toBe(3);
});
