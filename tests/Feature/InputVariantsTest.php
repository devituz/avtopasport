<?php

declare(strict_types=1);

use App\Actions\Access\IssueGrantCode;
use App\Actions\Access\RedeemGrantCode;
use App\Actions\Workshops\CreateWorkshop;
use App\Enums\WorkshopRole;
use App\Filament\Admin\Auth\Login as AdminLogin;
use App\Filament\Workshop\Pages\Auth\Login as WorkshopLogin;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Support\PlateNormalizer;
use App\Support\VinValidator;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

/*
 * Foydalanuvchi qo'lda yozadigan yoki nusxa-joylashtiradigan HAR XIL ko'rinishlar bitta qiymatga keltirilishi kerak:
 * probel bilan/probelsiz, +998 bilan/usiz, qavs va chiziqcha, Telegram'dan kelgan ko'rinmas probellar (NBSP), yangi qator.
 */

const PHONE = '+998901112233';

/** @return array<string, string> */
function phoneVariants(): array
{
    return [
        'kanonik' => '+998901112233',
        '+siz' => '998901112233',
        '9 raqam' => '901112233',
        'probellar' => '+998 90 111 22 33',
        'probellar, +siz' => '90 111 22 33',
        'qavs va chiziqcha' => '+998 (90) 111-22-33',
        'chetida probel' => '   +998-90-111-22-33   ',
        'NBSP (Telegram)' => "+998\u{00A0}90\u{00A0}111\u{00A0}22\u{00A0}33",
        'oxirida yangi qator' => "+998 90 111 22 33\n",
        'tab' => "\t901112233",
    ];
}

beforeEach(function (): void {
    $this->withoutVite();
    RateLimiter::clear('login');
});

describe('garaj login (/login)', function (): void {
    it('telefonni har qanday ko\'rinishda qabul qiladi', function (string $variant): void {
        $user = User::factory()->create(['phone' => PHONE, 'password' => 'Maxfiy-parol-1']);

        $this->post(route('login'), ['phone' => $variant, 'password' => 'Maxfiy-parol-1'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('garage'));

        $this->assertAuthenticatedAs($user);
    })->with(phoneVariants());

    it('nusxalangan parol chetidagi probel/yangi qatorga chidamli', function (string $pasted): void {
        $user = User::factory()->create(['phone' => PHONE, 'password' => 'Maxfiy-parol-1']);

        $this->post(route('login'), ['phone' => PHONE, 'password' => $pasted])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    })->with([
        'oxirida probel' => 'Maxfiy-parol-1 ',
        'oxirida yangi qator' => "Maxfiy-parol-1\n",
        'boshida probel' => ' Maxfiy-parol-1',
        'NBSP' => "Maxfiy-parol-1\u{00A0}",
    ]);

    it('noto\'g\'ri parol baribir rad etiladi (probelga chidamlilik teshik ochmaydi)', function (): void {
        User::factory()->create(['phone' => PHONE, 'password' => 'Maxfiy-parol-1']);

        $this->post(route('login'), ['phone' => PHONE, 'password' => ' maxfiy-parol-1 '])->assertSessionHasErrors('phone');
        $this->assertGuest();
    });

    it('ichida/chetida probel bo\'lgan parol aynan o\'zi bilan ishlaydi', function (): void {
        $user = User::factory()->create(['phone' => PHONE, 'password' => ' probelli parol ']);

        $this->post(route('login'), ['phone' => PHONE, 'password' => ' probelli parol '])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    });

    it('noto\'g\'ri telefon tushunarli xato beradi', function (string $bad): void {
        $this->post(route('login'), ['phone' => $bad, 'password' => 'x'])->assertSessionHasErrors('phone');
    })->with(['8 raqam' => '90111223', 'boshqa davlat' => '+7 901 111 22 33', 'harflar' => 'telefon', 'bo\'sh' => '   ']);
});

describe('ro\'yxatdan o\'tish (/register)', function (): void {
    it('telefonni kanonik ko\'rinishda saqlaydi', function (string $variant): void {
        $this->post(route('register'), [
            'name' => '  Ali   Valiyev  ',
            'phone' => $variant,
            'password' => 'Maxfiy-parol-1',
            'password_confirmation' => 'Maxfiy-parol-1',
        ])->assertSessionHasNoErrors();

        $user = User::query()->sole();
        expect($user->phone)->toBe(PHONE)->and($user->name)->toBe('Ali Valiyev');
    })->with(phoneVariants());

    it('boshqa ko\'rinishda yozilgan band telefonni ham band deb topadi', function (): void {
        User::factory()->create(['phone' => PHONE]);

        $this->post(route('register'), [
            'name' => 'Ikkinchi', 'phone' => '90 111 22 33',
            'password' => 'Maxfiy-parol-1', 'password_confirmation' => 'Maxfiy-parol-1',
        ])->assertSessionHasErrors('phone');

        expect(User::query()->count())->toBe(1);
    });
});

describe('Filament login (ustaxona va admin)', function (): void {
    it('ustaxona paneli telefonni har qanday ko\'rinishda qabul qiladi', function (string $variant): void {
        Filament::setCurrentPanel('workshop');
        $user = User::factory()->create(['phone' => PHONE, 'password' => 'Maxfiy-parol-1']);

        Livewire::test(WorkshopLogin::class)
            ->set('data.phone', $variant)
            ->set('data.password', "Maxfiy-parol-1\n")
            ->call('authenticate')
            ->assertHasNoErrors();

        expect(auth()->id())->toBe($user->id);
    })->with(phoneVariants());

    it('admin paneli telefonni har qanday ko\'rinishda qabul qiladi', function (string $variant): void {
        Filament::setCurrentPanel('admin');
        $user = User::factory()->create(['phone' => PHONE, 'password' => 'Maxfiy-parol-1', 'platform_role' => 'super_admin']);

        Livewire::test(AdminLogin::class)
            ->set('data.phone', $variant)
            ->set('data.password', 'Maxfiy-parol-1 ')
            ->call('authenticate')
            ->assertHasNoErrors();

        expect(auth()->id())->toBe($user->id);
    })->with(['probellar' => '+998 90 111 22 33', '9 raqam' => '901112233', 'NBSP' => "+998\u{00A0}90\u{00A0}111\u{00A0}22\u{00A0}33"]);
});

describe('boshqa maydonlar', function (): void {
    it('VIN: probel, tire, kichik harf, I/O/Q bir xil natija beradi', function (string $input): void {
        expect(VinValidator::normalize($input))->toBe('XWBJA69V9KA123450');
    })->with([
        'kanonik' => 'XWBJA69V9KA123450',
        'kichik harf' => 'xwbja69v9ka123450',
        'probellar' => ' XWB JA69 V9KA 123450 ',
        'tirelar' => 'XWB-JA69V9-KA123450',
        'O harfi' => 'XWBJA69V9KA12345O',
    ]);

    it('davlat raqami: probel, tire, kichik harf bir xil natija beradi', function (string $input): void {
        expect(PlateNormalizer::normalize($input))->toBe('01A123BC');
    })->with([
        'kanonik' => '01A123BC',
        'probellar' => '01 A 123 BC',
        'kichik harf' => '01 a 123 bc',
        'tire' => '01-A-123-BC',
        'chetida probel' => '  01A123BC  ',
    ]);

    it('ruxsat kodi probel yoki tire bilan yozilsa ham qabul qilinadi', function (string $format): void {
        $owner = User::factory()->create();
        $vehicle = Vehicle::factory()->create();
        $vehicle->ownerships()->create(['user_id' => $owner->id, 'status' => 'active', 'started_at' => now()]);
        $mechanic = User::factory()->create();
        $workshop = Workshop::factory()->create(['status' => 'verified']);
        $workshop->members()->create(['user_id' => $mechanic->id, 'role' => WorkshopRole::Mechanic, 'active' => true, 'invited_by' => $mechanic->id]);

        $code = app(IssueGrantCode::class)->handle($owner, $vehicle);
        $typed = sprintf($format, substr($code, 0, 3), substr($code, 3));

        $grant = app(RedeemGrantCode::class)->handle($mechanic, $workshop, $vehicle, $typed);
        expect($grant->exists)->toBeTrue();
    })->with(['probel' => '%s %s', 'tire' => '%s-%s', 'chetida probel' => ' %s%s ']);

    it('STIR probel bilan yozilsa ham 9 raqamga keltiriladi', function (): void {
        $creator = User::factory()->create();

        $workshop = app(CreateWorkshop::class)->handle($creator, [
            'name' => 'Probel Servis', 'stir' => '123 456 789', 'address' => 'Chilonzor 1', 'city' => 'Toshkent', 'phone' => '90 111 22 33',
        ]);

        expect($workshop->stir)->toBe('123456789')->and($workshop->phone)->toBe(PHONE);
    });
});
