<?php

declare(strict_types=1);

use App\Actions\Ownership\UploadOwnershipDocument;
use App\Actions\Ownership\VerifyOwnership;
use App\Enums\OwnershipStatus;
use App\Enums\PlatformRole;
use App\Exceptions\DomainException;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    // Storage::fake() bind-mount (macOS virtiofs) ustida bir xil nomli katalogni qayta yaratishda beqaror —
    // har test uchun konteyner /tmp ichida alohida ildiz.
    $this->diskRoot = sys_get_temp_dir().'/ap-ownership-'.bin2hex(random_bytes(6));
    Storage::set(UploadOwnershipDocument::DISK, Storage::build(['driver' => 'local', 'root' => $this->diskRoot, 'throw' => false]));
    ['vehicle' => $this->vehicle, 'owner' => $this->owner, 'ownership' => $this->ownership]
        = makeOwnedVehicle(status: OwnershipStatus::PendingVerification);
});

afterEach(function (): void {
    File::deleteDirectory($this->diskRoot);
});

it('egasi texpasport suratini yuklaydi: fayl private diskda, yo\'l saqlanadi, audit yoziladi', function (): void {
    $this->actingAs($this->owner)
        ->from(route('vehicles.show', $this->vehicle))
        ->post(route('vehicles.ownership-document', $this->vehicle), [
            'document' => UploadedFile::fake()->image('texpasport.jpg', 800, 600),
        ])
        ->assertRedirect(route('vehicles.show', $this->vehicle))
        ->assertSessionHas('success');

    $path = $this->ownership->fresh()->verification_doc_path;

    expect($path)->toStartWith('ownership/'.$this->ownership->getKey().'-')
        ->and($path)->toEndWith('.jpg');
    Storage::disk(UploadOwnershipDocument::DISK)->assertExists($path);

    $log = AuditLog::query()->where('action', 'ownership.document_uploaded')->sole();

    expect($log->entity_type)->toBe('ownership')
        ->and($log->entity_id)->toBe($this->ownership->getKey())
        ->and($log->actor_user_id)->toBe($this->owner->getKey())
        ->and($log->new_values['mime'])->toBe('image/jpeg')
        ->and($log->new_values['replaced'])->toBeFalse();
});

it('rasm qayta kodlanadi: EXIF saqlanmaydi, kengaytma kontent bo\'yicha', function (): void {
    // PNG kontenti .jpg nomi bilan — MIME kontent bo'yicha aniqlanadi.
    $file = UploadedFile::fake()->image('surat.png', 40, 40);
    $disguised = new UploadedFile($file->getRealPath(), 'surat.jpg', 'image/jpeg', null, true);

    $ownership = app(UploadOwnershipDocument::class)->handle($this->owner, $this->ownership, $disguised);

    expect($ownership->verification_doc_path)->toEndWith('.png');

    $bytes = Storage::disk(UploadOwnershipDocument::DISK)->get($ownership->verification_doc_path);
    expect($bytes)->not->toContain('Exif');
});

it('qayta yuklaganda eski fayl o\'chiriladi', function (): void {
    $action = app(UploadOwnershipDocument::class);

    $first = $action->handle($this->owner, $this->ownership, UploadedFile::fake()->image('a.jpg'))->verification_doc_path;
    $second = $action->handle($this->owner, $this->ownership, UploadedFile::fake()->image('b.png'))->verification_doc_path;

    expect($second)->not->toBe($first);
    Storage::disk(UploadOwnershipDocument::DISK)->assertMissing($first);
    Storage::disk(UploadOwnershipDocument::DISK)->assertExists($second);
});

it('PDF qabul qilinadi, boshqa turdagi fayl rad etiladi', function (): void {
    $pdf = UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
    $ownership = app(UploadOwnershipDocument::class)->handle($this->owner, $this->ownership, $pdf);

    expect($ownership->verification_doc_path)->toEndWith('.pdf');

    $exe = UploadedFile::fake()->createWithContent('texpasport.jpg', "<?php echo 'x';");

    expect(fn () => app(UploadOwnershipDocument::class)->handle($this->owner, $this->ownership, $exe))
        ->toThrow(DomainException::class, 'Faqat JPG, PNG, WEBP yoki PDF');
});

it('faqat pending_verification holatida va faqat egasi yuklay oladi', function (): void {
    $stranger = User::factory()->create();

    expect(fn () => app(UploadOwnershipDocument::class)->handle($stranger, $this->ownership, UploadedFile::fake()->image('a.jpg')))
        ->toThrow(DomainException::class);

    $moderator = User::factory()->create(['platform_role' => PlatformRole::Moderator]);
    app(VerifyOwnership::class)->handle($moderator, $this->ownership, true);

    expect(fn () => app(UploadOwnershipDocument::class)->handle($this->owner, $this->ownership->fresh(), UploadedFile::fake()->image('a.jpg')))
        ->toThrow(DomainException::class, 'allaqachon tasdiqlangan');

    expect(Storage::disk(UploadOwnershipDocument::DISK)->allFiles())->toBeEmpty();
});

it('begona foydalanuvchi yuklay olmaydi (403), mehmon login\'ga yo\'naltiriladi, fayl majburiy', function (): void {
    $url = route('vehicles.ownership-document', $this->vehicle);

    $this->post($url, ['document' => UploadedFile::fake()->image('a.jpg')])->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->post($url, ['document' => UploadedFile::fake()->image('a.jpg')])
        ->assertForbidden();

    $this->actingAs($this->owner)
        ->post($url, [])
        ->assertSessionHasErrors('document');

    expect($this->ownership->fresh()->verification_doc_path)->toBeNull();
});

it('garaj mashina sahifasi props\'ida ownership kontrakti bor', function (): void {
    $this->actingAs($this->owner)
        ->get(route('vehicles.show', $this->vehicle))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Garage/VehicleShow')
            ->where('vehicle.ownership.status', 'pending_verification')
            ->where('vehicle.ownership.status_label', OwnershipStatus::PendingVerification->label())
            ->where('vehicle.ownership.has_document', false)
            ->where('vehicle.ownership.rejection_reason', null));

    app(UploadOwnershipDocument::class)->handle($this->owner, $this->ownership, UploadedFile::fake()->image('a.jpg'));

    $this->actingAs($this->owner)
        ->get(route('vehicles.show', $this->vehicle))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('vehicle.ownership.has_document', true));
});

it('hujjatni faqat moderator ochadi: egasi va begona 403, mehmon login, hujjat yo\'q bo\'lsa 404', function (): void {
    $moderator = User::factory()->create(['platform_role' => PlatformRole::Moderator]);
    $url = route('ownership.document.show', ['ownership' => $this->ownership->getKey()]);

    $this->actingAs($moderator)->get($url)->assertNotFound();

    app(UploadOwnershipDocument::class)->handle($this->owner, $this->ownership, UploadedFile::fake()->image('a.jpg'));

    $this->actingAs($moderator)->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->actingAs($this->owner)->get($url)->assertForbidden();
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

    auth()->logout();
    $this->get($url)->assertRedirect(route('login'));
});

it('tasdiqlash auditida hujjat bor-yo\'qligi yoziladi', function (): void {
    $moderator = User::factory()->create(['platform_role' => PlatformRole::Moderator]);
    app(VerifyOwnership::class)->handle($moderator, $this->ownership, true);

    $log = AuditLog::query()->where('action', 'ownership.verified')->sole();

    expect($log->new_values['has_document'])->toBeFalse();
});
