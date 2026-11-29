<?php

declare(strict_types=1);

use App\Enums\WorkshopRole;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Workshop\Pages\Auth\Login as WorkshopLogin;
use App\Filament\Workshop\Resources\Members\Pages\ListMembers;
use App\Filament\Workshop\Tenancy\EditWorkshopProfile;
use App\Models\User;
use App\Models\Workshop;
use App\Support\PhoneNormalizer;
use Filament\Facades\Filament;
use Livewire\Livewire;

// Telefon raqami UI'ning hamma joyida bir xil ko'rinishda: "+998 90 123 45 67".
// Panel maydonlari yozish paytida maska qo'ymaydi (kursor sakramaydi), maydondan chiqqanda formatlaydi.

describe('PhoneNormalizer::display', function (): void {
    it('istalgan ko\'rinishni yagona formatga keltiradi', function (string $input): void {
        expect(PhoneNormalizer::display($input))->toBe('+998 99 899 89 98');
    })->with(['+998998998998', '998998998998', '998998998', '+998 (99) 899-89-98', "+998\u{00A0}99 899 89 98"]);

    it('noto\'g\'ri yoki bo\'sh qiymatni buzmaydi', function (): void {
        expect(PhoneNormalizer::display(null))->toBe('')
            ->and(PhoneNormalizer::display('  '))->toBe('')
            ->and(PhoneNormalizer::display('@avtopasport_help'))->toBe('@avtopasport_help');
    });
});

describe('panel maydonlari', function (): void {
    it('login: maydon formatlanmagan raqamni qabul qiladi, brauzerda maydondan chiqqanda formatlaydi (serverga so\'rovsiz)', function (): void {
        Filament::setCurrentPanel('workshop');

        // Formatlash Alpine x-on:blur'da — Livewire so'rovi yo'q (live(onBlur) parol maydonini bo'shatib yuborardi).
        Livewire::test(WorkshopLogin::class)
            ->set('data.phone', '998998998')
            ->assertSet('data.phone', '998998998')
            ->assertSeeHtml('x-on:blur=')
            ->assertDontSeeHtml('wire:model.blur="data.phone"');
    });

    it('formatlangan raqam bilan kirish ishlaydi', function (): void {
        Filament::setCurrentPanel('workshop');
        $user = User::factory()->create(['phone' => '+998998998998', 'password' => 'Maxfiy-parol-1']);

        Livewire::test(WorkshopLogin::class)
            ->set('data.phone', '998998998')
            ->set('data.password', 'Maxfiy-parol-1')
            ->call('authenticate')
            ->assertHasNoErrors();

        expect(auth()->id())->toBe($user->id);
    });

    it('ustaxona profilini tahrirlashda raqam formatlangan ko\'rinadi', function (): void {
        $admin = User::factory()->create();
        $workshop = Workshop::factory()->create(['phone' => '+998711234567', 'status' => 'verified']);
        $workshop->members()->create(['user_id' => $admin->id, 'role' => WorkshopRole::Admin, 'active' => true, 'invited_by' => $admin->id]);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('workshop'));
        Filament::setTenant($workshop);

        Livewire::test(EditWorkshopProfile::class)->assertSet('data.phone', '+998 71 123 45 67');
    });

    it('ustaxona profili: noto\'g\'ri telefon maydon ostida xato beradi (boshqa xatolar bilan birga)', function (): void {
        $admin = User::factory()->create();
        $workshop = Workshop::factory()->create(['phone' => '+998711234567', 'status' => 'verified']);
        $workshop->members()->create(['user_id' => $admin->id, 'role' => WorkshopRole::Admin, 'active' => true, 'invited_by' => $admin->id]);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('workshop'));
        Filament::setTenant($workshop);

        Livewire::test(EditWorkshopProfile::class)
            ->set('data.name', '')
            ->set('data.phone', 'abc')
            ->call('save')
            ->assertHasErrors(['data.name', 'data.phone']);

        expect($workshop->fresh()->phone)->toBe('+998711234567');
    });

    it('xodimlar jadvali: raqam formatlangan va "90 111" bo\'yicha topiladi', function (): void {
        $admin = User::factory()->create(['phone' => '+998901112233']);
        $other = User::factory()->create(['phone' => '+998935556677']);
        $workshop = Workshop::factory()->create(['status' => 'verified']);
        $workshop->members()->create(['user_id' => $admin->id, 'role' => WorkshopRole::Admin, 'active' => true, 'invited_by' => $admin->id]);
        $workshop->members()->create(['user_id' => $other->id, 'role' => WorkshopRole::Mechanic, 'active' => true, 'invited_by' => $admin->id]);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('workshop'));
        Filament::setTenant($workshop);

        Livewire::test(ListMembers::class)
            ->assertSee('+998 90 111 22 33')
            ->assertDontSee('+998901112233')
            ->searchTable('90 111')
            ->assertSee('+998 90 111 22 33')
            ->assertDontSee('+998 93 555 66 77');
    });

    it('admin foydalanuvchilar jadvali: formatlangan va probelli qidiruv ishlaydi', function (): void {
        $admin = User::factory()->create(['platform_role' => 'super_admin', 'phone' => '+998900000001']);
        User::factory()->create(['phone' => '+998998998998']);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListUsers::class)
            ->loadTable()
            ->assertSee('+998 99 899 89 98')
            ->searchTable('99 899')
            ->assertSee('+998 99 899 89 98')
            ->assertDontSee('+998 90 000 00 01');
    });
});
