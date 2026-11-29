<?php

declare(strict_types=1);

use App\Actions\Ownership\AcceptTransfer;
use App\Actions\Ownership\InitiateTransfer;
use App\Actions\Sharing\CreateShareLink;
use App\Actions\Vehicles\RemoveVehiclePhoto;
use App\Actions\Vehicles\UpdateVehiclePhoto;
use App\Enums\PlatformRole;
use App\Exceptions\DomainException;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\VehiclePhoto;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;

/*
| Mashina rasmi: yuklash (SafeUpload::webp), almashtirish/o'chirish, imzolangan URL, topshirish, xaridor havolasi.
| Fayllar izolyatsiyalangan `evidence` diskida (tests/Pest.php → isolateEvidenceDisk).
*/

const VP_OWNER_NAME = 'Sardor Rahimov';
const VP_OWNER_PHONE = '+998901230077';

beforeEach(function (): void {
    $owner = User::factory()->create(['name' => VP_OWNER_NAME, 'phone' => VP_OWNER_PHONE]);
    ['vehicle' => $this->vehicle, 'owner' => $this->owner] = makeOwnedVehicle($owner);
});

/** GD bilan rasm baytlari (`jpeg|png|webp|gif`). */
function vpImageBytes(int $w, int $h, string $format = 'jpeg'): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, (int) imagecolorallocate($img, 30, 140, 90));
    imagefilledrectangle($img, (int) ($w * 0.2), (int) ($h * 0.4), (int) ($w * 0.8), (int) ($h * 0.7), (int) imagecolorallocate($img, 220, 220, 230));

    ob_start();
    match ($format) {
        'png' => imagepng($img),
        'webp' => imagewebp($img, null, 80),
        'gif' => imagegif($img),
        default => imagejpeg($img, null, 85),
    };

    return (string) ob_get_clean();
}

function vpUpload(string $bytes, string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $bytes);
}

/**
 * JPEG'ga EXIF APP1 qo'shadi: IFD0 Orientation=6 (90° burilgan) + GPS IFD (GPSLatitudeRef N, GPSLatitude 41/18/0).
 */
function vpJpegWithGps(int $w, int $h): string
{
    $le16 = static fn (int $v): string => pack('v', $v);
    $le32 = static fn (int $v): string => pack('V', $v);
    $entry = static fn (int $tag, int $type, int $count, string $value): string => $le16($tag).$le16($type).$le32($count).str_pad($value, 4, "\0");

    $gpsIfdOffset = 8 + 2 + 2 * 12 + 4;            // 38
    $rationalsOffset = $gpsIfdOffset + 2 + 2 * 12 + 4; // 68

    $tiff = 'II'.$le16(42).$le32(8)
        .$le16(2)
        .$entry(0x0112, 3, 1, $le16(6))
        .$entry(0x8825, 4, 1, $le32($gpsIfdOffset))
        .$le32(0)
        .$le16(2)
        .$entry(0x0001, 2, 2, "N\0")
        .$entry(0x0002, 5, 3, $le32($rationalsOffset))
        .$le32(0)
        .$le32(41).$le32(1).$le32(18).$le32(1).$le32(0).$le32(1);

    $payload = "Exif\0\0".$tiff;
    $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
    $jpeg = vpImageBytes($w, $h);

    return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
}

function vpDisk(): Filesystem
{
    return Storage::disk(VehiclePhoto::DISK);
}

function vpFresh(Vehicle $vehicle): Vehicle
{
    /** @var Vehicle */
    return Vehicle::query()->findOrFail($vehicle->getKey());
}

describe('yuklash', function (): void {
    it('jpg, png va webp qabul qilinadi → WebP + thumbnail, audit', function (string $format, string $name): void {
        $this->actingAs($this->owner)
            ->post(route('vehicles.photo.store', $this->vehicle), ['photo' => vpUpload(vpImageBytes(800, 600, $format), $name)])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $vehicle = vpFresh($this->vehicle);
        $path = (string) $vehicle->photo_path;

        expect($path)->toMatch('~^vehicle-photos/'.$vehicle->public_id.'/[0-9a-z]{26}\.webp$~')
            ->and(vpDisk()->exists($path))->toBeTrue()
            ->and(vpDisk()->exists(VehiclePhoto::thumbPathFor($path)))->toBeTrue();

        $full = (string) vpDisk()->get($path);
        $thumb = (string) vpDisk()->get(VehiclePhoto::thumbPathFor($path));

        expect((new finfo(FILEINFO_MIME_TYPE))->buffer($full))->toBe('image/webp')
            ->and(array_slice((array) getimagesizefromstring($full), 0, 2))->toBe([800, 600])
            ->and(getimagesizefromstring($thumb)[0])->toBe(480)
            ->and(AuditLog::query()->where('action', 'vehicle.photo_updated')->where('entity_id', $vehicle->getKey())->exists())->toBeTrue();
    })->with([
        'jpg' => ['jpeg', 'car.jpg'],
        'png' => ['png', 'car.png'],
        'webp' => ['webp', 'car.webp'],
    ]);

    it('pdf, gif va soxta jpg rad etiladi (xato `photo` maydoni ostida)', function (string $bytes, string $name): void {
        $this->actingAs($this->owner)
            ->from(route('vehicles.show', $this->vehicle))
            ->post(route('vehicles.photo.store', $this->vehicle), ['photo' => vpUpload($bytes, $name)])
            ->assertRedirect(route('vehicles.show', $this->vehicle))
            ->assertSessionHasErrors(['photo' => 'Faqat rasm yuklash mumkin: JPG, PNG yoki WEBP.']);

        expect(vpFresh($this->vehicle)->photo_path)->toBeNull()
            ->and(vpDisk()->allFiles())->toBe([]);
    })->with([
        'pdf' => ["%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << >>\n%%EOF\n", 'car.pdf'],
        'gif' => [vpImageBytes(40, 30, 'gif'), 'car.gif'],
        'soxta jpg' => ['bu rasm emas, oddiy matn', 'car.jpg'],
    ]);

    it('10 MB dan katta fayl rad etiladi', function (): void {
        $this->actingAs($this->owner)
            ->post(route('vehicles.photo.store', $this->vehicle), ['photo' => UploadedFile::fake()->create('big.jpg', 10 * 1024 + 1, 'image/jpeg')])
            ->assertSessionHasErrors(['photo' => 'Fayl hajmi 10 MB dan oshmasin.']);

        expect(vpFresh($this->vehicle)->photo_path)->toBeNull();
    });

    it('EXIF/GPS tozalanadi va yo‘nalish (Orientation) qo‘llanadi', function (): void {
        $input = vpJpegWithGps(200, 100);
        $source = tempnam(sys_get_temp_dir(), 'vp').'.jpg';
        file_put_contents($source, $input);
        $exif = @exif_read_data($source);
        @unlink($source);

        // Test fayli haqiqatan GPS'li ekanini tekshiramiz.
        expect($exif)->toBeArray()
            ->and($exif)->toHaveKey('GPSLatitude')
            ->and($exif['Orientation'] ?? null)->toBe(6);

        app(UpdateVehiclePhoto::class)->handle($this->owner, $this->vehicle, vpUpload($input, 'gps.jpg'));

        $path = (string) vpFresh($this->vehicle)->photo_path;

        foreach ([$path, VehiclePhoto::thumbPathFor($path)] as $stored) {
            $bytes = (string) vpDisk()->get($stored);
            $tmp = tempnam(sys_get_temp_dir(), 'vp').'.webp';
            file_put_contents($tmp, $bytes);
            $out = @exif_read_data($tmp);
            @unlink($tmp);

            expect(is_array($out) ? array_keys($out) : [])->not->toContain('GPSLatitude')
                ->and(is_array($out) ? ($out['Orientation'] ?? null) : null)->toBeNull()
                ->and($bytes)->not->toContain('Exif')
                ->and($bytes)->not->toContain('EXIF');
        }

        // 200x100 + Orientation=6 → tik 100x200.
        expect(array_slice((array) getimagesizefromstring((string) vpDisk()->get($path)), 0, 2))->toBe([100, 200]);
    });

    it('uzun tomoni 1600 px gacha, thumbnail 480 px gacha kichraytiriladi', function (): void {
        app(UpdateVehiclePhoto::class)->handle($this->owner, $this->vehicle, vpUpload(vpImageBytes(3000, 2000, 'png'), 'big.png'));

        $path = (string) vpFresh($this->vehicle)->photo_path;

        expect(array_slice((array) getimagesizefromstring((string) vpDisk()->get($path)), 0, 2))->toBe([1600, 1067])
            ->and(array_slice((array) getimagesizefromstring((string) vpDisk()->get(VehiclePhoto::thumbPathFor($path))), 0, 2))->toBe([480, 320]);
    });

    it('kichik rasm kattalashtirilmaydi', function (): void {
        app(UpdateVehiclePhoto::class)->handle($this->owner, $this->vehicle, vpUpload(vpImageBytes(320, 240), 'small.jpg'));

        $path = (string) vpFresh($this->vehicle)->photo_path;

        expect(getimagesizefromstring((string) vpDisk()->get(VehiclePhoto::thumbPathFor($path)))[0])->toBe(320);
    });
});

describe('almashtirish va o‘chirish', function (): void {
    it('almashtirilganda eski fayllar diskdan o‘chadi', function (): void {
        app(UpdateVehiclePhoto::class)->handle($this->owner, $this->vehicle, vpUpload(vpImageBytes(600, 400), 'a.jpg'));
        $old = (string) vpFresh($this->vehicle)->photo_path;

        $this->actingAs($this->owner)
            ->post(route('vehicles.photo.store', $this->vehicle), ['photo' => vpUpload(vpImageBytes(640, 480, 'png'), 'b.png')])
            ->assertSessionHas('success', 'Mashina rasmi almashtirildi.');

        $new = (string) vpFresh($this->vehicle)->photo_path;

        expect($new)->not->toBe($old)
            ->and(vpDisk()->exists($old))->toBeFalse()
            ->and(vpDisk()->exists(VehiclePhoto::thumbPathFor($old)))->toBeFalse()
            ->and(vpDisk()->allFiles())->toHaveCount(2);

        $audit = AuditLog::query()->where('action', 'vehicle.photo_updated')->latest('id')->firstOrFail();
        expect($audit->new_values['replaced'] ?? null)->toBeTrue();
    });

    it('o‘chirish: ustun null, fayllar o‘chadi, audit', function (): void {
        app(UpdateVehiclePhoto::class)->handle($this->owner, $this->vehicle, vpUpload(vpImageBytes(600, 400), 'a.jpg'));

        $this->actingAs($this->owner)
            ->delete(route('vehicles.photo.destroy', $this->vehicle))
            ->assertRedirect()
            ->assertSessionHas('success', 'Mashina rasmi o‘chirildi.');

        expect(vpFresh($this->vehicle)->photo_path)->toBeNull()
            ->and(vpDisk()->allFiles())->toBe([])
            ->and(AuditLog::query()->where('action', 'vehicle.photo_removed')->exists())->toBeTrue();
    });

    it('rasm yo‘q bo‘lsa o‘chirish xatosi maydon ostida', function (): void {
        $this->actingAs($this->owner)
            ->delete(route('vehicles.photo.destroy', $this->vehicle))
            ->assertSessionHasErrors('photo');
    });

    it('begona foydalanuvchi va moderator yuklay/o‘chira olmaydi (403)', function (): void {
        app(UpdateVehiclePhoto::class)->handle($this->owner, $this->vehicle, vpUpload(vpImageBytes(600, 400), 'a.jpg'));
        $path = vpFresh($this->vehicle)->photo_path;

        foreach ([User::factory()->create(), User::factory()->create(['platform_role' => PlatformRole::Moderator])] as $user) {
            $this->actingAs($user)
                ->post(route('vehicles.photo.store', $this->vehicle), ['photo' => vpUpload(vpImageBytes(100, 100), 'x.jpg')])
                ->assertForbidden();
            $this->actingAs($user)->delete(route('vehicles.photo.destroy', $this->vehicle))->assertForbidden();
        }

        expect(vpFresh($this->vehicle)->photo_path)->toBe($path);
    });

    it('action darajasida ham egasi tekshiriladi', function (): void {
        expect(fn () => app(UpdateVehiclePhoto::class)->handle(User::factory()->create(), $this->vehicle, vpUpload(vpImageBytes(100, 100), 'x.jpg')))
            ->toThrow(DomainException::class)
            ->and(fn () => app(RemoveVehiclePhoto::class)->handle(User::factory()->create(), $this->vehicle))
            ->toThrow(DomainException::class)
            ->and(vpDisk()->allFiles())->toBe([]);
    });

    it('mehmon yuklay olmaydi (login sahifasiga)', function (): void {
        $this->post(route('vehicles.photo.store', $this->vehicle), ['photo' => vpUpload(vpImageBytes(100, 100), 'x.jpg')])
            ->assertRedirect(route('login'));
    });
});

describe('imzolangan URL (vehicles.photo.show)', function (): void {
    beforeEach(function (): void {
        app(UpdateVehiclePhoto::class)->handle($this->owner, $this->vehicle, vpUpload(vpImageBytes(800, 600), 'a.jpg'));
        $this->vehicle = vpFresh($this->vehicle);
    });

    it('egasi sahifasida imzolangan full/thumb URL beriladi va ular ochiladi', function (): void {
        $photo = null;

        $this->actingAs($this->owner)
            ->get(route('vehicles.show', $this->vehicle))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$photo): void {
                $page->component('Garage/VehicleShow', false)->has('vehicle.photo.full')->has('vehicle.photo.thumb');
                $photo = $page->toArray()['props']['vehicle']['photo'];
            });

        foreach (['full', 'thumb'] as $variant) {
            expect($photo[$variant])->toContain('signature=')->toContain('expires=')->toContain('/vehicle-photos/'.$this->vehicle->public_id.'/'.$variant);

            $response = $this->get($photo[$variant])->assertOk();

            expect($response->headers->get('Content-Type'))->toBe('image/webp')
                ->and($response->headers->get('Cache-Control'))->toContain('private')->toContain('max-age=3600')
                ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer');
        }
    });

    it('imzosiz yoki buzilgan imzo bilan 403', function (): void {
        $this->get('/vehicle-photos/'.$this->vehicle->public_id.'/full?v='.VehiclePhoto::version($this->vehicle))->assertForbidden();
        $this->get(VehiclePhoto::urls($this->vehicle)['full'].'x')->assertForbidden();
    });

    it('muddati o‘tgan URL 403', function (): void {
        $url = VehiclePhoto::urls($this->vehicle)['thumb'];

        $this->travel(4)->hours();

        $this->get($url)->assertForbidden();
    });

    it('noma’lum variant 404, rasm almashgach eski URL 404', function (): void {
        $this->get(URL::temporarySignedRoute('vehicles.photo.show', now()->addHour(), [
            'vehicle' => $this->vehicle->public_id, 'variant' => 'original', 'v' => VehiclePhoto::version($this->vehicle),
        ]))->assertNotFound();

        $old = VehiclePhoto::urls($this->vehicle)['full'];
        app(UpdateVehiclePhoto::class)->handle($this->owner, $this->vehicle, vpUpload(vpImageBytes(500, 400), 'b.jpg'));

        $this->get($old)->assertNotFound();
        $this->get(VehiclePhoto::urls(vpFresh($this->vehicle))['full'])->assertOk();
    });

    it('garaj ro‘yxatida thumbnail URL bor', function (): void {
        $this->actingAs($this->owner)
            ->get(route('garage'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('vehicles.0.photo.thumb'));
    });

    it('egalik topshirilgach rasm mashinada qoladi: yangi egasi ko‘radi va boshqaradi, eskisi yo‘q', function (): void {
        Notification::fake();
        $buyer = User::factory()->create(['phone' => '+998901119988']);
        $transfer = app(InitiateTransfer::class)->handle($this->owner, $this->vehicle, '+998901119988');
        app(AcceptTransfer::class)->handle($buyer, $transfer);

        $this->actingAs($buyer)
            ->get(route('vehicles.show', $this->vehicle))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('vehicle.photo.full'));

        $this->actingAs($this->owner)
            ->post(route('vehicles.photo.store', $this->vehicle), ['photo' => vpUpload(vpImageBytes(100, 100), 'x.jpg')])
            ->assertForbidden();

        $this->actingAs($buyer)
            ->delete(route('vehicles.photo.destroy', $this->vehicle))
            ->assertSessionHas('success');
    });

    it('xaridor havolasida rasm bor, HTML’da egasi haqida ma’lumot yo‘q', function (): void {
        ['token' => $token] = app(CreateShareLink::class)->handle($this->owner, $this->vehicle, 7, 'OLX');

        $response = $this->get('/s/'.$token)->assertOk();

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Public/Share', false)
            ->has('vehicle.photo.full')
            ->has('vehicle.photo.thumb'));

        $html = (string) $response->getContent();
        $photo = VehiclePhoto::urls($this->vehicle);

        expect($html)->not->toContain(VP_OWNER_NAME)
            ->and($html)->not->toContain(VP_OWNER_PHONE)
            ->and($html)->not->toContain((string) $this->owner->public_id)
            ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
            ->and($response->headers->get('X-Robots-Tag'))->toContain('noindex')
            ->and(parse_url($photo['thumb'], PHP_URL_QUERY))->not->toContain('owner');

        // Mehmon (sessiyasiz) rasmni imzo bilan ocha oladi.
        $this->get($photo['thumb'])->assertOk();
    });
});
