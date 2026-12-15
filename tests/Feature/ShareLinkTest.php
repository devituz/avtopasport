<?php

declare(strict_types=1);

use App\Actions\Sharing\CreateShareLink;
use App\Actions\Sharing\ResolveShareLink;
use App\Actions\Sharing\RevokeShareLink;
use App\Exceptions\DomainException;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\VehiclePlate;
use App\Support\PlateMasker;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

const SHARE_OWNER_PHONE = '+998901234567';
const SHARE_PLATE = '01A123BC';

beforeEach(function (): void {
    $owner = User::factory()->create(['phone' => SHARE_OWNER_PHONE, 'name' => 'Aziz Karimov']);
    ['vehicle' => $this->vehicle, 'owner' => $this->owner] = makeOwnedVehicle($owner);
    VehiclePlate::factory()->create([
        'vehicle_id' => $this->vehicle->getKey(),
        'plate' => SHARE_PLATE,
        'valid_to' => null,
    ]);
});

/**
 * @return array{link: ShareLink, token: string}
 */
function shareLink(object $test, int $days = 7, ?string $label = 'OLX xaridori'): array
{
    return app(CreateShareLink::class)->handle($test->owner, $test->vehicle, $days, $label);
}

function expectHttpStatus(callable $fn, int $status): void
{
    try {
        $fn();
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe($status);

        return;
    }

    test()->fail("HTTP {$status} kutilgan edi");
}

describe('Action darajasida', function (): void {
    it('token 43 belgili, bazada faqat sha256 hash saqlanadi', function (): void {
        ['link' => $link, 'token' => $token] = shareLink($this);

        expect($token)->toMatch('/^[A-Za-z0-9_-]{43}$/')
            ->and($link->token_hash)->toBe(hash('sha256', $token))
            ->and(ShareLink::query()->where('token_hash', $token)->exists())->toBeFalse()
            ->and($link->toArray())->not->toHaveKey('token_hash')
            ->and($link->label)->toBe('OLX xaridori')
            ->and($link->view_count)->toBe(0);
    });

    it('muddat ruxsat etilganlardan (standart — 365 kun, egasi tanlamaydi)', function (int $days, bool $ok): void {
        if ($ok) {
            ['link' => $link] = shareLink($this, $days);
            expect($link->expires_at->between(now()->addDays($days)->subMinute(), now()->addDays($days)->addMinute()))->toBeTrue();

            return;
        }

        expect(fn () => shareLink($this, $days))->toThrow(DomainException::class);
    })->with([[1, true], [3, true], [7, true], [30, true], [365, true], [0, false], [2, false], [400, false]]);

    it('muddat berilmasa havola 365 kun turadi', function (): void {
        ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
        ['link' => $link] = app(App\Actions\Sharing\CreateShareLink::class)->handle($owner, $vehicle);
        expect($link->expires_at->greaterThan(now()->addDays(364)))->toBeTrue();
    });

    it('faqat joriy ega havola yarata oladi', function (): void {
        expect(fn () => app(CreateShareLink::class)->handle(User::factory()->create(), $this->vehicle, 7, null))
            ->toThrow(DomainException::class);
    });

    it('resolve view_count va last_viewed_at ni yangilaydi', function (): void {
        ['link' => $link, 'token' => $token] = shareLink($this);

        $resolved = app(ResolveShareLink::class)->handle($token);
        app(ResolveShareLink::class)->handle($token);
        app(ResolveShareLink::class)->handle($token);

        expect($resolved->is($link))->toBeTrue()
            ->and($link->fresh()->view_count)->toBe(3)
            ->and($link->fresh()->last_viewed_at)->not->toBeNull();
    });

    it('raqam maskasi: o\'rtadagi raqamlar yashiriladi', function (): void {
        ['token' => $token] = shareLink($this);
        $vehicle = app(ResolveShareLink::class)->handle($token)->vehicle;
        $masked = PlateMasker::mask($vehicle->currentPlate()?->plate);

        expect($masked)->toBe('01 A *** BC')
            ->and($masked)->not->toContain('123');
    });

    it('bekor qilingan havola — 410', function (): void {
        ['link' => $link, 'token' => $token] = shareLink($this);
        app(RevokeShareLink::class)->handle($this->owner, $link);

        expectHttpStatus(fn () => app(ResolveShareLink::class)->handle($token), 410);
        expect($link->fresh()->view_count)->toBe(0);
    });

    it('muddati o\'tgan havola — 410', function (): void {
        ['token' => $token] = shareLink($this, 1);
        $this->travel(25)->hours();

        expectHttpStatus(fn () => app(ResolveShareLink::class)->handle($token), 410);
    });

    it('mavjud bo\'lmagan yoki buzilgan token — 404', function (string $token): void {
        shareLink($this);

        expect(fn () => app(ResolveShareLink::class)->handle($token))->toThrow(NotFoundHttpException::class);
    })->with([
        'yo\'q token' => [str_repeat('a', 43)],
        'bo\'sh' => [''],
        'ruxsat etilmagan belgilar' => ['abc/../def'],
        'juda uzun' => [str_repeat('a', 200)],
    ]);

    it('havolani faqat yaratgan ega bekor qiladi, ikki marta emas', function (): void {
        ['link' => $link] = shareLink($this);

        expect(fn () => app(RevokeShareLink::class)->handle(User::factory()->create(), $link))->toThrow(DomainException::class);

        app(RevokeShareLink::class)->handle($this->owner, $link);

        expect($link->fresh()->revoked_at)->not->toBeNull()
            ->and(fn () => app(RevokeShareLink::class)->handle($this->owner, $link))->toThrow(DomainException::class);
    });
});

describe('HTTP darajasida (GET /s/{token})', function (): void {
    beforeEach(function (): void {
        $this->withoutVite();
    });

    it('ochiq sahifa: maska bor, telefon va to\'liq raqam yo\'q, view_count oshadi', function (): void {
        ['link' => $link, 'token' => $token] = shareLink($this);

        $response = $this->get('/s/'.$token);

        $response->assertOk()
            ->assertSee('01 A *** BC')
            ->assertDontSee(SHARE_PLATE)
            ->assertDontSee(SHARE_OWNER_PHONE)
            ->assertDontSee('901234567')
            ->assertDontSee($link->token_hash);

        $response->assertInertia(fn ($page) => $page->component('Public/Share', false));

        expect($link->fresh()->view_count)->toBe(1);
    });

    it('ochiq sahifa noindex va no-store sarlavhalari bilan', function (): void {
        ['token' => $token] = shareLink($this);

        $response = $this->get('/s/'.$token);

        $response->assertOk();
        expect((string) $response->headers->get('X-Robots-Tag'))->toContain('noindex')
            ->and((string) $response->headers->get('Cache-Control'))->toContain('no-store');
    });

    it('bekor qilingan havola — 410', function (): void {
        ['link' => $link, 'token' => $token] = shareLink($this);
        app(RevokeShareLink::class)->handle($this->owner, $link);

        $this->get('/s/'.$token)->assertStatus(410)->assertDontSee(SHARE_OWNER_PHONE);
    });

    it('muddati o\'tgan havola — 410', function (): void {
        ['token' => $token] = shareLink($this, 1);
        $this->travel(2)->days();

        $this->get('/s/'.$token)->assertStatus(410);
    });

    it('noma\'lum token — 404', function (): void {
        $this->get('/s/'.str_repeat('z', 43))->assertNotFound();
    });

    it('route nomi share.public', function (): void {
        expect(route('share.public', ['token' => 'abc'], false))->toBe('/s/abc');
    });
});
