<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DisputeStatus;
use App\Enums\EvidenceType;
use App\Enums\OwnershipStatus;
use App\Enums\PlatformRole;
use App\Enums\ServiceAction;
use App\Enums\ServiceCategory;
use App\Enums\TransferStatus;
use App\Enums\VehicleStatus;
use App\Enums\VisitStatus;
use App\Enums\WorkshopRole;
use App\Enums\WorkshopStatus;
use App\Models\Dispute;
use App\Models\Ownership;
use App\Models\OwnershipTransfer;
use App\Models\ServiceEvidence;
use App\Models\ServiceItem;
use App\Models\ServiceVisit;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleAccessGrant;
use App\Models\VehiclePlate;
use App\Models\Workshop;
use App\Models\WorkshopMember;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Demo ma'lumotlar (ARCHITECTURE §13). Hammaning paroli: `password`.
 *
 * Action'larga bog'lanmaydi: modellar bevosita yaratiladi, lekin holat maydonlari
 * Action'lar qo'yadigandek to'ldiriladi. Tashriflar draft -> submitted -> confirmed
 * ketma-ketligida o'tkaziladi (model guard'lari shuni talab qiladi).
 */
final class DemoSeeder extends Seeder
{
    private const string AUDIT_LOGGER = 'App\\Support\\AuditLogger';

    /** 1x1 shaffof PNG — dalil fayli uchun namuna. */
    private const string SAMPLE_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private string $password;

    public function run(): void
    {
        // Hammaning paroli 'password' — production'da hech qachon ishlamasin.
        abort_unless(app()->environment(['local', 'testing', 'demo']), 403, 'DemoSeeder faqat local/testing/demo muhitida.');

        $this->password = Hash::make('password');

        // --- Foydalanuvchilar -------------------------------------------------
        $this->user('+998900000001', 'Bekzod Karimov', PlatformRole::SuperAdmin);
        $moderator = $this->user('+998900000002', 'Dilnoza Rahimova', PlatformRole::Moderator);
        $turboAdmin = $this->user('+998900000010', 'Sardor Toshmatov');
        $turboMechanic = $this->user('+998900000011', 'Jasur Ergashev');
        $proAdmin = $this->user('+998900000020', 'Otabek Yusupov');
        $proMechanic = $this->user('+998900000021', 'Rustam Qodirov');
        $owner = $this->user('+998900000030', 'Aziz Nematov');
        $buyer = $this->user('+998900000031', 'Malika Saidova');

        // --- Ustaxonalar ------------------------------------------------------
        $turbo = $this->workshop(
            name: 'Turbo Servis',
            stir: '305123456',
            address: "Chilonzor tumani, Bunyodkor ko'chasi, 12-uy",
            phone: '+998712001010',
            lat: 41.2756,
            lng: 69.2034,
            verifiedBy: $moderator,
        );
        $pro = $this->workshop(
            name: 'Avto Usta Pro',
            stir: '307654321',
            address: "Yunusobod tumani, Amir Temur shoh ko'chasi, 108",
            phone: '+998712002020',
            lat: 41.3534,
            lng: 69.2887,
            verifiedBy: $moderator,
        );

        $this->member($turbo, $turboAdmin, WorkshopRole::Admin, $turboAdmin);
        $this->member($turbo, $turboMechanic, WorkshopRole::Mechanic, $turboAdmin);
        $this->member($pro, $proAdmin, WorkshopRole::Admin, $proAdmin);
        $this->member($pro, $proMechanic, WorkshopRole::Mechanic, $proAdmin);

        // --- Chevrolet Cobalt 2019 (egasi: +998900000030) --------------------
        $cobalt = Vehicle::create([
            'vin' => 'XWBJA69V9KA123456',
            'brand' => 'Chevrolet',
            'model' => 'Cobalt',
            'year' => 2019,
            'color' => 'Oq',
            'engine' => '1.5 L B15D2',
            'status' => VehicleStatus::Verified,
            'created_by_workshop_id' => $turbo->id,
            'created_by_user_id' => $turboMechanic->id,
        ]);
        $this->plate($cobalt, '01A123BC', '2019-02-20');

        $cobaltOwnership = Ownership::create([
            'vehicle_id' => $cobalt->id,
            'user_id' => $owner->id,
            'status' => OwnershipStatus::Active,
            'started_at' => Carbon::parse('2019-02-20 10:00'),
            'verification_doc_path' => null,
            'verified_by' => $moderator->id,
            'verified_at' => Carbon::parse('2023-03-01 11:30'),
        ]);
        $this->audit('ownership.verified', $cobaltOwnership, ['status' => OwnershipStatus::PendingVerification->value], ['status' => OwnershipStatus::Active->value], $moderator);

        // 1) Moy almashtirish — Turbo Servis.
        $this->visit($cobalt, $turbo, $turboMechanic, $turboAdmin, '2023-03-14', 18_200, [
            [ServiceCategory::EngineOil, ServiceAction::Replaced, 'Motor moyi va moy filtri almashtirildi', 'Motor moyi 5W-30 GM Dexos2', '19353222', 4, 340_000],
            [ServiceCategory::EngineOil, ServiceAction::Replaced, 'Moy filtri', 'Moy filtri GM', '55594651', 1, 65_000],
            [ServiceCategory::Fuel, ServiceAction::Replaced, 'Havo filtri almashtirildi', 'Havo filtri', '95961224', 1, 85_000],
        ], note: 'Keyingi moy almashtirish 26 000 km da.', ack: true, evidence: true);

        // 2) Old tormoz — Turbo Servis, admin o'zi yaratib o'zi tasdiqlagan (self_confirmed).
        $this->visit($cobalt, $turbo, $turboAdmin, $turboAdmin, '2023-09-02', 27_500, [
            [ServiceCategory::Brakes, ServiceAction::Replaced, "Old tormoz kolodkalari almashtirildi, disklar o'lchandi", 'Old tormoz kolodkasi', '96534653', 1, 280_000],
            [ServiceCategory::EngineOil, ServiceAction::Replaced, 'Motor moyi almashtirildi', 'Motor moyi 5W-30 GM Dexos2', '19353222', 4, 360_000],
            [ServiceCategory::Brakes, ServiceAction::Inspected, 'Tormoz suyuqligi darajasi tekshirildi', null, null, 1, null],
        ], ack: true);

        // 3) Yurish qismi — Avto Usta Pro.
        $this->visit($cobalt, $pro, $proMechanic, $proAdmin, '2024-04-20', 36_900, [
            [ServiceCategory::Suspension, ServiceAction::Replaced, 'Old amortizatorlar (2 dona) almashtirildi', 'Old amortizator KYB', '333506', 2, 1_100_000],
            [ServiceCategory::Suspension, ServiceAction::Replaced, 'Stabilizator vtulkalari', 'Stabilizator vtulkasi', '95227805', 2, 90_000],
            [ServiceCategory::Steering, ServiceAction::Adjusted, "G'ildirak burchaklari (razval-sxojdeniye) sozlandi", null, null, 1, 150_000],
        ]);

        // 4) Diagnostika — probeg oldingi yozuvdan KAM (odometer_anomaly).
        $this->visit($cobalt, $pro, $proMechanic, $proAdmin, '2024-11-11', 34_100, [
            [ServiceCategory::Diagnostics, ServiceAction::Inspected, 'Kompyuter diagnostikasi, xato kodlari o\'qildi', null, null, 1, 120_000],
            [ServiceCategory::Electrical, ServiceAction::Replaced, 'Akkumulyator almashtirildi', 'Akkumulyator 60 Ah', null, 1, 950_000],
        ], note: "Mijoz so'zi bo'yicha asboblar paneli almashtirilgan.", anomaly: true);

        // 5) Sovutish tizimi — 69 kun kechikib kiritilgan (entered_late).
        $this->visit($cobalt, $turbo, $turboMechanic, $turboAdmin, '2025-06-07', 52_300, [
            [ServiceCategory::Cooling, ServiceAction::Replaced, 'Antifriz almashtirildi', 'Antifriz Dexcool', '93165300', 5, 350_000],
            [ServiceCategory::Engine, ServiceAction::Replaced, 'GRM tasmasi va rolik almashtirildi', 'GRM tasmasi to\'plami Gates', 'K015603XS', 1, 1_250_000],
            [ServiceCategory::Ac, ServiceAction::Repaired, "Konditsioner freon bilan to'ldirildi", 'Freon R134a', null, 1, 250_000],
        ], ack: true, createdAt: Carbon::parse('2025-08-15 16:40'));

        // 6) Shinalar — tasdiqlangan, keyin egasi nizo ochgan (disputed + ochiq Dispute).
        $disputedVisit = $this->visit($cobalt, $pro, $proMechanic, $proAdmin, '2026-10-05', 68_400, [
            [ServiceCategory::Tires, ServiceAction::Replaced, "Qishki shinalar o'rnatildi (4 dona)", 'Qishki shina Nokian 185/65 R15', null, 4, 3_200_000],
            [ServiceCategory::Tires, ServiceAction::Adjusted, 'Balansirovka', null, null, 4, 120_000],
        ]);
        $disputedVisit->update(['status' => VisitStatus::Disputed]);
        $dispute = Dispute::create([
            'service_visit_id' => $disputedVisit->id,
            'opened_by_user_id' => $owner->id,
            'reason' => "Hisobda 4 ta yangi shina yozilgan, lekin o'rnatilgani ishlatilgan shinalar. Chek va shina ishlab chiqarilgan sanasini tekshirishni so'rayman.",
            'status' => DisputeStatus::Open,
        ]);
        $this->audit('dispute.opened', $dispute, null, ['status' => DisputeStatus::Open->value], $owner);

        // Aktiv share link (token faqat shu yerda bir marta ko'rinadi).
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $share = ShareLink::create([
            'vehicle_id' => $cobalt->id,
            'created_by_user_id' => $owner->id,
            'label' => 'OLX xaridori',
            'token_hash' => ShareLink::hashToken($token),
            'expires_at' => now()->addDays(7),
        ]);
        $this->audit('share_link.created', $share, null, ['expires_at' => $share->expires_at->toIso8601String()], $owner);

        // Xaridorga egalikni o'tkazish so'rovi (kutilmoqda).
        OwnershipTransfer::create([
            'vehicle_id' => $cobalt->id,
            'from_user_id' => $owner->id,
            'to_phone' => $buyer->phone,
            'to_user_id' => $buyer->id,
            'status' => TransferStatus::Initiated,
            'expires_at' => now()->addDays(3),
        ]);

        // --- Chevrolet Gentra 2021 (egasiz, 2 tashrif) -----------------------
        $gentra = Vehicle::create([
            'vin' => 'XWBJF69V0MA654321',
            'brand' => 'Chevrolet',
            'model' => 'Gentra',
            'year' => 2021,
            'color' => 'Kumush',
            'engine' => '1.5 L B15D2',
            'status' => VehicleStatus::Unclaimed,
            'created_by_workshop_id' => $pro->id,
            'created_by_user_id' => $proMechanic->id,
        ]);
        $this->plate($gentra, '10B456CA', '2021-05-12');

        $this->visit($gentra, $pro, $proMechanic, $proAdmin, '2026-04-18', 41_500, [
            [ServiceCategory::EngineOil, ServiceAction::Replaced, 'Motor moyi va filtr almashtirildi', 'Motor moyi 5W-30 GM Dexos2', '19353222', 4, 380_000],
            [ServiceCategory::Brakes, ServiceAction::Replaced, 'Old tormoz kolodkalari', 'Old tormoz kolodkasi', '96534653', 1, 300_000],
        ]);
        $this->visit($gentra, $pro, $proMechanic, $proAdmin, '2026-09-27', 49_800, [
            [ServiceCategory::Transmission, ServiceAction::Replaced, 'Avtomat uzatmalar qutisi moyi almashtirildi', 'ATF Dexron VI', null, 6, 720_000],
            [ServiceCategory::Inspection, ServiceAction::Inspected, "Umumiy texnik ko'rik", null, null, 1, 100_000],
        ]);

        // --- BYD Song Plus 2024 (egasi: +998900000031, 1 ta draft) ----------
        $byd = Vehicle::create([
            'vin' => 'LGXCE4CB3R0123457',
            'brand' => 'BYD',
            'model' => 'Song Plus',
            'year' => 2024,
            'color' => "Ko'k",
            'engine' => 'DM-i 1.5 L gibrid',
            'status' => VehicleStatus::Claimed,
            'created_by_workshop_id' => $turbo->id,
            'created_by_user_id' => $turboMechanic->id,
        ]);
        $this->plate($byd, '01Z777ZZ', '2024-07-01');

        Ownership::create([
            'vehicle_id' => $byd->id,
            'user_id' => $buyer->id,
            'status' => OwnershipStatus::Active,
            'started_at' => Carbon::parse('2024-07-01 12:00'),
            'verified_by' => $moderator->id,
            'verified_at' => Carbon::parse('2024-07-03 09:15'),
        ]);

        // Egasi Turbo Servis'ga 24 soatlik ko'rish ruxsatini bergan (kod ishlatilgan).
        $grant = VehicleAccessGrant::create([
            'vehicle_id' => $byd->id,
            'workshop_id' => $turbo->id,
            'granted_by_user_id' => $buyer->id,
            'code_hash' => null,
            'code_expires_at' => now()->subHours(2)->addMinutes(10),
            'redeemed_at' => now()->subHours(2),
            'expires_at' => now()->subHours(2)->addDay(),
        ]);
        $this->audit('grant.redeemed', $grant, null, ['workshop_id' => $turbo->id], $turboMechanic);

        $this->visit($byd, $turbo, $turboMechanic, null, now()->toDateString(), 21_300, [
            [ServiceCategory::Tires, ServiceAction::Adjusted, 'Shinalar bosimi tekshirildi va sozlandi', null, null, 4, null],
            [ServiceCategory::Diagnostics, ServiceAction::Inspected, 'Gibrid tizim diagnostikasi', null, null, 1, 200_000],
        ], finalStatus: VisitStatus::Draft);

        // --- Konsolga chiqarish -----------------------------------------------
        $this->command->info('Demo ma\'lumotlar yaratildi. Hammaning paroli: password');
        $this->command->info('Super admin: +998900000001 · Moderator: +998900000002');
        $this->command->info('Turbo Servis: +998900000010 (admin), +998900000011 (usta)');
        $this->command->info('Avto Usta Pro: +998900000020 (admin), +998900000021 (usta)');
        $this->command->info('Cobalt egasi: +998900000030 · Xaridor/BYD egasi: +998900000031');
        $this->command->info('Share link (Cobalt, 7 kun): '.rtrim((string) config('app.url'), '/').'/s/'.$token);

        if (! class_exists(self::AUDIT_LOGGER)) {
            $this->command->warn('App\\Support\\AuditLogger topilmadi — audit_logs yozilmadi.');
        }
    }

    private function user(string $phone, string $name, PlatformRole $role = PlatformRole::User): User
    {
        return User::create([
            'name' => $name,
            'phone' => $phone,
            'phone_verified_at' => now(),
            'password' => $this->password,
            'platform_role' => $role,
        ]);
    }

    private function workshop(string $name, string $stir, string $address, string $phone, float $lat, float $lng, User $verifiedBy): Workshop
    {
        $workshop = Workshop::create([
            'name' => $name,
            'slug' => Str::slug($name),
            'stir' => $stir,
            'address' => $address,
            'city' => 'Toshkent',
            'phone' => $phone,
            'lat' => $lat,
            'lng' => $lng,
            'status' => WorkshopStatus::Verified,
            'verified_at' => now()->subYears(4),
            'verified_by' => $verifiedBy->id,
        ]);

        $this->audit('workshop.verified', $workshop, ['status' => WorkshopStatus::Pending->value], ['status' => WorkshopStatus::Verified->value], $verifiedBy);

        return $workshop;
    }

    private function member(Workshop $workshop, User $user, WorkshopRole $role, User $invitedBy): WorkshopMember
    {
        return WorkshopMember::create([
            'workshop_id' => $workshop->id,
            'user_id' => $user->id,
            'role' => $role,
            'active' => true,
            'invited_by' => $invitedBy->id,
            'joined_at' => now()->subYears(4),
        ]);
    }

    private function plate(Vehicle $vehicle, string $plate, string $validFrom): VehiclePlate
    {
        return VehiclePlate::create([
            'vehicle_id' => $vehicle->id,
            'plate' => $plate,
            'valid_from' => $validFrom,
        ]);
    }

    /**
     * Tashrifni draft holatida yaratadi, ishlarni qo'shadi, so'ng holatlar bo'ylab o'tkazadi.
     *
     * @param  list<array{0: ServiceCategory, 1: ServiceAction, 2: string, 3: ?string, 4: ?string, 5: int|float, 6: ?int}>  $items
     */
    private function visit(
        Vehicle $vehicle,
        Workshop $workshop,
        User $creator,
        ?User $confirmer,
        string $visitDate,
        int $odometerKm,
        array $items,
        VisitStatus $finalStatus = VisitStatus::Confirmed,
        ?string $note = null,
        bool $ack = false,
        bool $anomaly = false,
        bool $evidence = false,
        ?Carbon $createdAt = null,
    ): ServiceVisit {
        $date = Carbon::parse($visitDate);
        $createdAt ??= $date->copy()->setTime(18, 0);

        $visit = new ServiceVisit([
            'vehicle_id' => $vehicle->id,
            'workshop_id' => $workshop->id,
            'created_by_user_id' => $creator->id,
            'status' => VisitStatus::Draft,
            'visit_date' => $date->toDateString(),
            'odometer_km' => $odometerKm,
            'workshop_note' => $note,
            'odometer_anomaly' => $anomaly,
            'entered_late' => $createdAt->greaterThan($date->copy()->addDays(30)),
        ]);
        $visit->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt]);
        $visit->save();

        foreach ($items as [$category, $action, $description, $partName, $partNumber, $quantity, $price]) {
            ServiceItem::create([
                'service_visit_id' => $visit->id,
                'category' => $category,
                'action' => $action,
                'description' => $description,
                'part_name' => $partName,
                'part_number' => $partNumber,
                'quantity' => $quantity,
                'price' => $price,
            ]);
        }

        if ($evidence) {
            $this->evidence($visit, $creator);
        }

        if ($finalStatus === VisitStatus::Draft) {
            return $visit;
        }

        $submittedAt = $createdAt->copy()->addMinutes(15);
        $visit->update(['status' => VisitStatus::Submitted, 'submitted_at' => $submittedAt]);
        $this->audit('visit.submitted', $visit, ['status' => VisitStatus::Draft->value], ['status' => VisitStatus::Submitted->value], $creator);

        if ($finalStatus === VisitStatus::Submitted || $confirmer === null) {
            return $visit;
        }

        $visit->update([
            'status' => VisitStatus::Confirmed,
            'confirmed_at' => $submittedAt->copy()->addHour(),
            'confirmed_by_user_id' => $confirmer->id,
            'self_confirmed' => $confirmer->is($creator),
        ]);
        $this->audit('visit.confirmed', $visit, ['status' => VisitStatus::Submitted->value], ['status' => VisitStatus::Confirmed->value], $confirmer);

        if ($ack) {
            $visit->update(['owner_ack_at' => $submittedAt->copy()->addDay()]);
        }

        return $visit;
    }

    private function evidence(ServiceVisit $visit, User $uploader): ServiceEvidence
    {
        $contents = (string) base64_decode(self::SAMPLE_PNG, true);
        $path = 'visits/'.$visit->public_id.'/'.Str::lower((string) Str::ulid()).'.png';

        Storage::disk('evidence')->put($path, $contents);

        return ServiceEvidence::create([
            'service_visit_id' => $visit->id,
            'type' => EvidenceType::Receipt,
            'disk' => 'evidence',
            'path' => $path,
            'original_name' => 'chek.png',
            'mime' => 'image/png',
            'size' => strlen($contents),
            'sha256' => hash('sha256', $contents),
            'uploaded_by_user_id' => $uploader->id,
        ]);
    }

    /**
     * AuditLogger mavjud bo'lsa — hash zanjiri bilan yozadi; bo'lmasa audit yozilmaydi.
     *
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    private function audit(string $action, Model $entity, ?array $old, ?array $new, ?User $actor): void
    {
        if (! class_exists(self::AUDIT_LOGGER)) {
            return;
        }

        app(self::AUDIT_LOGGER)->log($action, $entity, $old, $new, $actor);
    }
}
