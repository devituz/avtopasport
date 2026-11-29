# AvtoPasport — Arxitektura

TZ: [TZ.md](TZ.md). Bu hujjat **kontrakt**: model, enum, Action va route nomlari shu yerda qat'iy belgilangan.
Har bir modul shu nomlarga tayanadi. O'zgartirish faqat shu hujjatni yangilash orqali qilinadi.

## 1. Umumiy ko'rinish

```
                 ┌──────────── Nginx (TLS: NPM / Traefik) ────────────┐
                 │                                                    │
   /admin ─▶ Filament AdminPanel        /workshop ─▶ Filament WorkshopPanel (tenant = Workshop)
   /, /garage, /s/{token}, /login ─▶ Inertia + React (resources/js)
                 │                                                    │
                 └──────────── Laravel 12 (modulli monolit) ──────────┘
                    Http/Filament  →  Actions  →  Models + Policies
                                         │
                       AuditLogger, TrustScore, OdometerGuard, VinValidator
                                         │
          PostgreSQL 17      Redis 7 (cache, session, queue)      Private lokal disk (volume `evidence`)
                                         │
                               queue worker, scheduler
```

**Qoida:** Filament resurslari, Inertia controller'lari va Console buyruqlari biznes mantiqni **o'zi bajarmaydi** —
faqat `app/Actions/*` ni chaqiradi. Ruxsatlar — `app/Policies/*`. Holat o'tishlari — faqat Action ichida, `DB::transaction` bilan.

## 2. Katalog tuzilmasi

```
app/
  Enums/                 PHP 8.1 backed enum'lar (string), har birida label(): string, color(): string
  Models/
  Actions/
    Vehicles/            RegisterVehicle, ClaimVehicle, FindVehicle, ChangePlate
    Ownership/           InitiateTransfer, AcceptTransfer, DeclineTransfer, CancelTransfer, VerifyOwnership,
                         UploadOwnershipDocument
    Workshops/           CreateWorkshop, InviteMember, SetWorkshopStatus, SetMemberActive, UpdateWorkshopProfile
    Users/               ChangePlatformRole
    Services/            CreateVisit, UpdateDraftVisit, SubmitVisit, ConfirmVisit, RejectVisit,
                         AcknowledgeVisit, CreateCorrection
    Disputes/            OpenDispute, RespondDispute, ResolveDispute
    Access/              IssueGrantCode, RedeemGrantCode
    Sharing/             CreateShareLink, RevokeShareLink, ResolveShareLink
    Evidence/            StoreEvidence
  Support/               VinValidator, OdometerGuard, TrustScore, AuditLogger, PlateMasker, PhoneNormalizer, SafeUpload
  Policies/
  Exceptions/DomainException.php   (foydalanuvchiga ko'rsatiladigan biznes xato)
  Filament/Admin/        Resources, Pages, Widgets
  Filament/Workshop/     Resources, Pages (FindVehicle, RedeemGrant, Dashboard), Widgets
  Providers/Filament/    AdminPanelProvider, WorkshopPanelProvider
  Http/Controllers/      Inertia: Auth, Garage, Vehicle, Visit, Share, Transfer, Grant, PublicShare
  Http/Middleware/       HandleInertiaRequests, SecurityHeaders
  Notifications/
  Console/Commands/      AuditVerify, ExpireTransfers
resources/js/            Inertia React (TSX): Pages/, Components/, Layouts/, lib/
database/migrations, factories, seeders
docker/                  php/Dockerfile, nginx/default.conf, php/php.ini, entrypoint.sh
deploy/                  stack.yml (Swarm), .env.prod.example, README
.github/workflows/       ci.yml, deploy.yml
tests/Feature, tests/Unit (Pest)
```

## 3. Enum'lar (`app/Enums`)

| Enum | Qiymatlar |
|---|---|
| `PlatformRole` | `user`, `moderator`, `super_admin` |
| `WorkshopRole` | `admin`, `mechanic` |
| `WorkshopStatus` | `pending`, `verified`, `suspended`, `blocked` |
| `VehicleStatus` | `unclaimed`, `claimed`, `verified` |
| `OwnershipStatus` | `pending_verification`, `active`, `rejected`, `ended` |
| `TransferStatus` | `initiated`, `accepted`, `declined`, `cancelled`, `expired` |
| `VisitStatus` | `draft`, `submitted`, `confirmed`, `disputed` |
| `ServiceAction` | `inspected`, `repaired`, `replaced`, `installed`, `adjusted` |
| `ServiceCategory` | `engine_oil`, `engine`, `transmission`, `brakes`, `suspension`, `steering`, `body`, `paint`, `electrical`, `cooling`, `fuel`, `exhaust`, `tires`, `ac`, `glass`, `diagnostics`, `inspection`, `other` |
| `DisputeStatus` | `open`, `workshop_responded`, `upheld`, `rejected` |
| `EvidenceType` | `photo`, `receipt`, `document` |
| `TrustLevel` | `high`, `medium`, `low` |

`label()` o'zbekcha, `color()` Filament rangi (`success`, `warning`, `danger`, `gray`, `info`).
`VisitStatus::canTransitionTo(self $to): bool` o'tish jadvalini saqlaydi.

## 4. Ma'lumotlar bazasi (PostgreSQL)

Barcha PK — `bigIncrements`. Tashqi ko'rinadigan ID — `public_id` (ULID, unique), URL'larda faqat shu ishlatiladi.
Vaqt — `timestampsTz`.

| Jadval | Ustunlar | Indeks / cheklov |
|---|---|---|
| `users` | id, public_id, name, phone (unique), phone_verified_at?, password, platform_role (default `user`), remember_token, timestamps | |
| `workshops` | id, public_id, name, slug (unique), stir (char 9, unique), address, city, phone, lat?, lng?, status (default `pending`), verified_at?, verified_by?→users, timestamps | |
| `workshop_members` | id, workshop_id, user_id?, invited_phone?, role, active (bool, default true), invited_by→users, joined_at?, timestamps | unique(workshop_id, user_id) |
| `vehicles` | id, public_id, vin (char 17, unique), brand, model, year (smallint), color, engine?, photo_path? (`evidence` diski, `vehicle-photos/{public_id}/{ulid}.webp`), status (default `unclaimed`), created_by_workshop_id?, created_by_user_id, timestamps | |
| `vehicle_plates` | id, vehicle_id, plate, valid_from (date), valid_to? (date), timestamps | index(plate); partial unique(vehicle_id) WHERE valid_to IS NULL |
| `ownerships` | id, vehicle_id, user_id, status, started_at, ended_at?, verification_doc_path?, verified_by?→users, verified_at?, rejection_reason?, timestamps | **partial unique(vehicle_id) WHERE ended_at IS NULL AND status IN ('pending_verification','active')** |
| `ownership_transfers` | id, public_id, vehicle_id, from_user_id, to_phone, to_user_id?, status, expires_at, decided_at?, timestamps | index(to_phone, status) |
| `service_visits` | id, public_id, vehicle_id, workshop_id, created_by_user_id, confirmed_by_user_id?, amends_visit_id?→service_visits, status, visit_date (date), odometer_km (int), workshop_note?, owner_note?, rejected_reason?, self_confirmed (bool), odometer_anomaly (bool), entered_late (bool), submitted_at?, confirmed_at?, owner_ack_at?, timestamps | index(vehicle_id, visit_date) |
| `service_items` | id, service_visit_id, category, action, description, part_name?, part_number?, quantity (decimal 8,2 default 1), price? (bigint, so'm), timestamps | |
| `service_evidence` | id, public_id, service_visit_id, type, disk, path, original_name, mime, size, sha256, uploaded_by_user_id, timestamps | |
| `vehicle_access_grants` | id, vehicle_id, workshop_id?, granted_by_user_id, code_hash?, code_expires_at?, expires_at?, redeemed_at?, revoked_at?, timestamps | index(vehicle_id, workshop_id) |
| `share_links` | id, public_id, vehicle_id, created_by_user_id, label?, token_hash (char 64, unique), expires_at, revoked_at?, view_count (int), last_viewed_at?, timestamps | |
| `disputes` | id, public_id, service_visit_id, opened_by_user_id, reason (text), workshop_response?, resolution_note?, status, resolved_by_user_id?, resolved_at?, timestamps | |
| `audit_logs` | id, actor_user_id?, entity_type, entity_id, action, old_values (jsonb)?, new_values (jsonb)?, ip?, user_agent?, prev_hash (char 64)?, hash (char 64), created_at | index(entity_type, entity_id); **append-only** (model `update`/`delete` exception tashlaydi) |
| `notifications` | Laravel standart | |
| + Laravel standart: `sessions`, `cache`, `jobs`, `failed_jobs`, `password_reset_tokens` | | |

**DB darajasidagi immutability:** Postgres trigger `service_visits_immutable` — `OLD.status IN ('confirmed','disputed')`
bo'lsa, faqat `status`, `owner_ack_at` ustunlarining o'zgarishiga ruxsat beradi, qolganini `RAISE EXCEPTION` qiladi.
`service_items` va `service_evidence` uchun ham: bog'liq tashrif `draft` bo'lmasa — UPDATE/DELETE taqiqlanadi (evidence INSERT `submitted`gacha).
SQLite (testlar) da trigger o'tkazib yuboriladi, himoya Model darajasida ham bor (`ServiceVisit::booted` → `updating`).

## 5. Modellar va munosabatlar

- `User`: hasMany ownerships, workshopMemberships; belongsToMany workshops (pivot role, active);
  `canAccessPanel(Panel)`, `getTenants(Panel)`, `canAccessTenant(Model)` (Filament `HasTenants`);
  `isSuperAdmin()`, `isModerator()` (moderator yoki super_admin), `roleIn(Workshop): ?WorkshopRole`.
- `Workshop`: hasMany members, visits; `isOperational()` (pending|verified).
- `Vehicle`: hasMany plates, ownerships, visits, shareLinks, grants; hasOne currentOwnership (ended_at null);
  `currentPlate()`, `currentOwner(): ?User`, `ownersCount(): int`.
- `ServiceVisit`: belongsTo vehicle, workshop, creator, confirmer, amends; hasMany items, evidence, disputes; hasOne correction (`amends_visit_id`);
  `isImmutable()`, `trust(): TrustResult` (TrustScore orqali).
- **Morph map** (`AppServiceProvider::MORPH_MAP`, `Relation::enforceMorphMap`): polimorf ustunlarda (`audit_logs.entity_type`,
  `notifications.notifiable_type`) klass nomi emas, qisqa nom saqlanadi — `user`, `workshop`, `workshop_member`, `vehicle`, `vehicle_plate`,
  `ownership`, `ownership_transfer`, `service_visit`, `service_item`, `service_evidence`, `vehicle_access_grant`, `share_link`, `dispute`, `audit_log`.
  Yangi model qo'shilsa — xaritaga ham qo'shiladi (aks holda `ClassMorphViolationException`). Morph map'dan oldingi audit yozuvlarida to'liq klass
  nomi qoladi (append-only + hash zanjiri) — ular ham o'qiladi.
- Barcha modellarda `HasUlids` emas — `public_id` `creating` hook'da `Str::ulid()` bilan to'ldiriladi (trait `HasPublicId`), `getRouteKeyName()` = `public_id`.

## 6. Support servislar (kontrakt)

```php
VinValidator::normalize(string $vin): string                  // trim, UPPER, bo'shliqlarni olib tashlash
VinValidator::isValid(string $vin): bool                      // 17, [A-HJ-NPR-Z0-9]
VinValidator::checkDigitMatches(string $vin): bool            // ISO 3779 9-belgi (faqat ogohlantirish uchun)
OdometerGuard::isAnomalous(Vehicle $v, CarbonInterface $date, int $km, ?int $ignoreVisitId = null): bool
TrustScore::for(ServiceVisit $v): TrustResult                 // readonly: int score, TrustLevel level, array<string> flags
AuditLogger::log(string $action, Model $entity, ?array $old = null, ?array $new = null, ?User $actor = null): AuditLog
PlateMasker::mask(?string $plate): ?string                    // "01A123BC" -> "01 A *** BC"
PhoneNormalizer::normalize(string $phone): string             // -> "+998XXXXXXXXX", noto'g'ri bo'lsa InvalidArgumentException
SafeUpload::from(UploadedFile $file): SafeUpload              // jpg/png/webp/pdf ≤10MB, MIME kontent bo'yicha, rasm qayta kodlanadi (EXIF yo'q);
                                                              // readonly: bytes, mime, extension, sha256. StoreEvidence va UploadOwnershipDocument ishlatadi
SafeUpload::webp(UploadedFile $file, int $maxSide, int $quality = 82): SafeUpload   // faqat jpg/png/webp (≤40 MP) → WebP, kichraytirish, EXIF yo'q
SafeUpload::webpFromBytes(string $bytes, int $maxSide, int $quality = 82): SafeUpload // thumbnail
```

## 7. Actions (kontrakt)

Har biri `final class`, bitta public `handle(...)`, ruxsatni o'zi tekshirmaydi (chaqiruvchi `Gate::authorize` qiladi),
biznes qoidasini buzilsa `App\Exceptions\DomainException` (o'zbekcha xabar) tashlaydi, audit yozadi.

```php
Vehicles\RegisterVehicle::handle(User $actor, array $data, ?Workshop $workshop = null): Vehicle
   // workshop berilsa → status unclaimed, created_by_workshop_id; aks holda → claimed + Ownership(pending_verification)
Vehicles\ClaimVehicle::handle(User $owner, Vehicle $v): Ownership            // faqat unclaimed uchun
Vehicles\FindVehicle::handle(string $query): ?Vehicle                        // VIN yoki joriy/eski plate
Vehicles\ChangePlate::handle(User $actor, Vehicle $v, string $plate): VehiclePlate
Ownership\VerifyOwnership::handle(User $moderator, Ownership $o, bool $approve, ?string $reason = null): Ownership
Vehicles\UpdateVehiclePhoto::handle(User $owner, Vehicle $v, UploadedFile $file): Vehicle
   // manage (joriy egasi); SafeUpload::webp: jpg/png/webp ≤10MB → EXIF/GPS yo'q, ≤1600px WebP q82 + `…-thumb.webp` 480px;
   // eski fayllar o'chadi; audit `vehicle.photo_updated`. Rasm mashinaga tegishli — topshirilganda qoladi
Vehicles\RemoveVehiclePhoto::handle(User $owner, Vehicle $v): Vehicle      // fayllar o'chadi; audit `vehicle.photo_removed`
Ownership\UploadOwnershipDocument::handle(User $owner, Ownership $o, UploadedFile $file): Ownership
   // FR-3.3 texpasport: faqat pending_verification; `evidence` diski, `ownership/{id}-{ulid}.{ext}`; qayta yuklansa eskisi o'chadi
Ownership\InitiateTransfer::handle(User $owner, Vehicle $v, string $toPhone): OwnershipTransfer
   // faol taklif bor paytda SHU raqamga qayta chaqirilsa — "Taklifni yangilash": o'sha taklif qaytadi, muddat yana 72 soat,
   // qabul qiluvchi keyin ro'yxatdan o'tgan bo'lsa to_user_id bog'lanadi (audit `transfer.renewed`). Boshqa raqam → DomainException
Ownership\AcceptTransfer::handle(User $newOwner, OwnershipTransfer $t): Ownership   // share/grant'larni bekor qiladi
Ownership\DeclineTransfer / CancelTransfer ::handle(User $u, OwnershipTransfer $t): OwnershipTransfer
Workshops\CreateWorkshop::handle(User $creator, array $data): Workshop
Workshops\InviteMember::handle(User $admin, Workshop $w, string $phone, WorkshopRole $role): WorkshopMember
Workshops\SetWorkshopStatus::handle(User $admin, Workshop $w, WorkshopStatus $status): Workshop
Workshops\SetMemberActive::handle(User $admin, WorkshopMember $member, bool $active): WorkshopMember   // o'zini / oxirgi adminni o'chirib bo'lmaydi
Workshops\UpdateWorkshopProfile::handle(User $admin, Workshop $w, array $data): Workshop  // name, address, city, phone, lat, lng; STIR/slug/status emas
Users\ChangePlatformRole::handle(User $admin, User $target, PlatformRole $role): User    // o'zini / oxirgi super adminni o'zgartirib bo'lmaydi
Services\CreateVisit::handle(User $mechanic, Workshop $w, Vehicle $v, array $data /* visit_date, odometer_km, workshop_note, items[] */): ServiceVisit
Services\UpdateDraftVisit::handle(User $u, ServiceVisit $visit, array $data): ServiceVisit
Services\SubmitVisit::handle(User $u, ServiceVisit $visit): ServiceVisit     // odometer_anomaly, entered_late shu yerda
Services\ConfirmVisit::handle(User $admin, ServiceVisit $visit): ServiceVisit // self_confirmed; egasiga notification
Services\RejectVisit::handle(User $admin, ServiceVisit $visit, string $reason): ServiceVisit  // -> draft
Services\AcknowledgeVisit::handle(User $owner, ServiceVisit $visit): ServiceVisit
Services\CreateCorrection::handle(User $admin, ServiceVisit $original, array $data): ServiceVisit // draft, amends_visit_id
Disputes\OpenDispute::handle(User $owner, ServiceVisit $visit, string $reason): Dispute         // visit -> disputed
Disputes\RespondDispute::handle(User $admin, Dispute $d, string $response): Dispute
Disputes\ResolveDispute::handle(User $moderator, Dispute $d, DisputeStatus $result, string $note): Dispute // visit -> confirmed
Access\IssueGrantCode::handle(User $owner, Vehicle $v): string               // 6 raqam, 10 daq; qaytaradi ochiq kodni
Access\RedeemGrantCode::handle(User $mechanic, Workshop $w, Vehicle $v, string $code): VehicleAccessGrant // 24 soat
Sharing\CreateShareLink::handle(User $owner, Vehicle $v, int $days, ?string $label): array{link: ShareLink, token: string}
Sharing\RevokeShareLink::handle(User $owner, ShareLink $l): ShareLink
Sharing\ResolveShareLink::handle(string $token): ShareLink                   // yo'q → 404, revoked/expired → 410 (HttpException)
Evidence\StoreEvidence::handle(User $u, ServiceVisit $visit, UploadedFile $file, EvidenceType $type): ServiceEvidence // EXIF strip, sha256
```

## 8. Ruxsatlar (Policies)

| Policy::method | Qoida |
|---|---|
| `VehiclePolicy::viewHistory(User, Vehicle)` | moderator · joriy egasi · aktiv grant'li ustaxona a'zosi · vehicle `unclaimed` va user verified ustaxona a'zosi |
| `VehiclePolicy::viewHistoryIn(User, Vehicle, Workshop)` | **Workshop paneli shuni ishlatadi** (joriy tenant): moderator · joriy egasi · user aynan shu ustaxonaning aktiv a'zosi, ustaxona operational **va** grant aynan shu ustaxonaga berilgan · vehicle `unclaimed` va shu ustaxona verified. `Gate::allows('viewHistoryIn', [$vehicle, $workshop])`; panelda `VehicleHistory::allowed()` |
| `VehiclePolicy::viewBasic` | istalgan aktiv ustaxona a'zosi yoki egasi |
| `VehiclePolicy::manage` (plate, share, grant, transfer) | faqat joriy egasi (ownership `active` yoki `pending_verification`) |
| `ServiceVisitPolicy::view` | `viewHistory` yoki visit o'z ustaxonasiniki |
| `ServiceVisitPolicy::update` | status `draft` **va** (yaratuvchi yoki ustaxona admini) |
| `ServiceVisitPolicy::submit` | status `draft`, ustaxona a'zosi, ustaxona operational |
| `ServiceVisitPolicy::confirm` / `reject` | status `submitted`, user ustaxona `admin` |
| `ServiceVisitPolicy::acknowledge` / `dispute` | joriy egasi, status `confirmed`, dispute uchun ≤30 kun |
| `ServiceVisitPolicy::delete` | **har doim false** (draft ham — draft faqat ustaxona admini, `forceDelete` false) |
| `WorkshopPolicy::manageMembers` | ustaxona admini |
| `WorkshopPolicy::setStatus` | super_admin |
| `OwnershipPolicy::verify`, `OwnershipPolicy::viewDocument`, `DisputePolicy::resolve` | moderator |
| `AuditLogPolicy::viewAny` | moderator; create/update/delete — false |

## 9. Route va panellar

**Filament AdminPanel** — `/admin`, id `admin`, rang Indigo. Kirish: moderator.
Resurslar: Users, Workshops (status action), Vehicles (read + history relation), ServiceVisits (read-only),
Ownerships (verify action), Disputes (resolve action), AuditLogs (read-only). Widget: StatsOverview, OpenDisputes.

**Filament WorkshopPanel** — `/workshop`, id `workshop`, rang Emerald, `->tenant(Workshop::class, slugAttribute: 'slug')`,
`->tenantRegistration(RegisterWorkshop::class)`, `->tenantProfile(EditWorkshopProfile::class)`.
Sahifalar: Dashboard (widgetlar), `FindVehicle` (VIN/plate/QR skaner — `html5-qrcode` CDN), `RedeemGrant`.
Resurslar: ServiceVisits (create wizard: mashina → ishlar repeater → dalil; actions submit/confirm/reject/correction;
`draft`dan boshqasi read-only), Vehicles (faqat ruxsat etilganlar, read), Members (faqat admin), Disputes (respond).

**Inertia (web.php)**

| Method | URL | Controller@method | Nomi |
|---|---|---|---|
| GET | `/` | `HomeController@index` | `home` |
| GET/POST | `/login`, `/register`, POST `/logout` | `AuthController` | `login`, `register`, `logout` |
| GET | `/garage` | `GarageController@index` | `garage` |
| GET/POST | `/garage/vehicles/create`, `/garage/vehicles` | `VehicleController@create/store` | `vehicles.create/store` |
| POST | `/garage/vehicles/{vehicle}/claim` | `VehicleController@claim` | `vehicles.claim` |
| GET | `/garage/vehicles/{vehicle}` | `VehicleController@show` | `vehicles.show` |
| POST | `/garage/vehicles/{vehicle}/plate` | `VehicleController@plate` | `vehicles.plate` |
| POST | `/garage/vehicles/{vehicle}/photo` | `VehicleController@photo` (maydon `photo`, throttle 10/daq, policy `manage`; xato maydon ostida) | `vehicles.photo.store` |
| DELETE | `/garage/vehicles/{vehicle}/photo` | `VehicleController@removePhoto` (throttle 10/daq, policy `manage`) | `vehicles.photo.destroy` |
| POST | `/garage/vehicles/{vehicle}/ownership-document` | `VehicleController@ownershipDocument` (maydon `document`, throttle 10/daq, policy `manage`) | `vehicles.ownership-document` |
| POST | `/garage/visits/{visit}/acknowledge` | `VisitController@acknowledge` | `visits.acknowledge` |
| POST | `/garage/visits/{visit}/dispute` | `VisitController@dispute` | `visits.dispute` |
| POST | `/garage/vehicles/{vehicle}/grant-code` | `GrantController@store` | `grants.store` |
| GET/POST/DELETE | `/garage/vehicles/{vehicle}/shares`, `/garage/shares/{share}` | `ShareController@index/store/destroy` | `shares.*` |
| POST | `/garage/vehicles/{vehicle}/transfer` | `TransferController@store` | `transfers.store` |
| POST | `/garage/transfers/{transfer}/accept`·`decline`·`cancel` | `TransferController@...` | `transfers.*` |
| GET | `/s/{token}` | `PublicShareController@show` (throttle 60,1) | `share.public` |
| GET | `/v/{vehicle}` | `PublicShareController@qr` (QR landing — faqat marka/model + "egasidan havola so'rang") | `vehicle.qr` |
| GET | `/vehicle-photos/{vehicle}/{variant}` | `VehiclePhotoController@show` (variant `full\|thumb`, faqat imzolangan URL — `VehiclePhoto::urls()`, ~2–3 soat; `Cache-Control: private, max-age=3600`). Props: `vehicle.photo: {full, thumb} \| null` (garaj, garaj ro'yxati, xaridor sahifasi) | `vehicles.photo.show` |
| GET | `/evidence/{evidence}` | `EvidenceController@show` (policy → signed temporary URL redirect) | `evidence.show` |
| GET | `/admin-files/ownership/{ownership}` | `OwnershipDocumentController@show` (auth, faqat moderator; lokal diskda stream / S3'da temporaryUrl) | `ownership.document.show` |

`Garage/VehicleShow` props (egalik): `vehicle.ownership: {status, status_label, has_document: bool, rejection_reason: ?string} | null` (faqat egasiga);
`outgoingTransfer: {public_id, to_phone, expires_at, recipient_linked: bool, recipient_registered: bool} | null`.
"Taklifni yangilash" = `POST transfers.store` shu `to_phone` bilan. OTP (P2) bo'lmaguncha `phone_verified_at` ro'yxatdan o'tishda to'ldirilmaydi:
taklifdan keyin ro'yxatdan o'tgan qabul qiluvchi taklifni faqat egasi yangilagach (`recipient_linked = true`) ko'radi va qabul qiladi.

Inertia shared props: `auth.user {public_id, name, phone, platform_role, workshops[{slug,name,role}]}`, `flash {success, error}`, `pendingTransfers` (soni).

**Frontend sahifalar (`resources/js/Pages`)**: `Home`, `Auth/Login`, `Auth/Register`, `Garage/Index`, `Garage/VehicleCreate`,
`Garage/VehicleShow` (timeline, OdometerChart, TrustBadge, shares, grant kodi, transfer), `Public/Share`, `Public/ShareGone`, `Public/VehicleQr`.
Komponentlar: `Timeline`, `VisitCard`, `TrustBadge`, `OdometerChart` (recharts), `QrCode` (qrcode.react), `Disclaimer`.
Visit DTO (backend → frontend, `App\Http\Resources\VisitResource`):
`{public_id, visit_date, odometer_km, status, workshop:{name, city, verified}, mechanic_name, items:[{category, category_label, action, action_label, description, part_name}], evidence:[{public_id, type, url}], trust:{score, level, flags[]}, owner_ack, disputed, is_correction, corrected_by?, entered_at}`.
Public variantda `mechanic_name` qisqartiriladi, narx va izohlar chiqarilmaydi.

## 10. Infratuzilma

**Dev (`docker-compose.yml`)**: `app` (php-fpm 8.4 + ext pgsql, redis, intl, gd, zip, exif, pcntl, opcache), `nginx`, `postgres:17-alpine`,
`redis:7-alpine`, `queue` (`php artisan queue:work`), `scheduler`
(`php artisan schedule:work`), `vite` (node 22, `npm run dev`), `mailpit`. Port: web 8000, vite 5173, mailpit 8025.
Dalil fayllari: private lokal disk `storage/app/private/evidence` (kod bind-mount; `EVIDENCE_DISK=local`).
`Makefile`: `up`, `down`, `sh`, `migrate`, `fresh` (migrate:fresh --seed), `test`, `logs`.

**Prod (Docker Swarm, `deploy/stack.yml`)**: image `ghcr.io/devituz/avtopasport:<sha>` (app/queue/scheduler) + `ghcr.io/devituz/avtopasport-web:<sha>` (nginx, `web` target) (multi-stage: composer → node build → php-fpm + nginx, supervisord yo'q:
`app` (php-fpm) va `web` (nginx, statik fayllar shu image'dan) alohida service, `ROLE` env bilan entrypoint tanlaydi).
Service'lar: `web` (2 replika), `app` (2), `queue` (1), `scheduler` (1), `postgres` (1, volume, node label `db=true`), `redis` (1), `backup` (1).
Dalil fayllari: private lokal disk (Docker volume `evidence` → `app`/`queue`/`scheduler` da `storage/app/private`); S3 — keyingi bosqich (ko'p node'ga o'tilganda shart).
`update_config: order: start-first, failure_action: rollback`, healthcheck'lar. Secret'lar: `docker secret` (`app_key`, `db_password`) — entrypoint `*_FILE` ni env'ga o'qiydi.
Migratsiya: alohida one-shot `migrate` job (`deploy/migrate.sh` → `docker run --rm ... php artisan migrate --force`), keyin `docker stack deploy`.
Tarmoq: overlay `avtopasport_net` (internal) + tashqi `proxy` (NPM). Zaxira: `backup` service (`pg_dump` cron, 14 kun).

**CI (GitHub Actions)**: `ci.yml` — pint --test, phpstan (larastan level 5), pest (postgres service), `npm run build`, `tsc --noEmit`.
`deploy.yml` — main'ga push + commit'da `[deploy]` → image build/push GHCR → SSH → migrate → `docker stack deploy`.

## 11. Xavfsizlik

- Session cookie `secure`, `http_only`, `same_site=lax`; CSRF Inertia orqali.
- Rate limit: `login` 5/daq (phone+ip), `grant-redeem` 5/10daq, `share.public` 60/daq, `register` 10/soat/ip.
- `SecurityHeaders` middleware: HSTS, X-Content-Type-Options, Referrer-Policy `strict-origin-when-cross-origin`, X-Frame-Options DENY,
  Permissions-Policy (`camera=(self)` — QR skaner uchun).
- Public share sahifa: `X-Robots-Tag: noindex, nofollow`, `Cache-Control: private, no-store`.
- Fayllar: private lokal disk (Docker volume `evidence`; S3 — keyingi bosqich), web'dan to'g'ridan-to'g'ri ochilmaydi, `temporaryUrl` 10 daq; `StoreEvidence` MIME'ni kontent bo'yicha tekshiradi, rasmni Intervention Image bilan qayta kodlaydi (EXIF yo'qoladi).
- Mass assignment: har modelda `$fillable`. Barcha ID'lar URL'da `public_id`.

## 12. Testlar (Pest) — majburiy to'plam

`VinValidatorTest`, `OdometerGuardTest`, `TrustScoreTest`, `PlateMaskerTest`, `VisitStateMachineTest` (har bir ruxsat etilgan va taqiqlangan o'tish),
`VisitImmutabilityTest` (super_admin ham tahrir qila olmaydi), `OwnershipUniqueTest`, `TransferFlowTest`, `GrantAccessTest` (grant'siz 403),
`ShareLinkTest` (maska, telefon yo'q, revoked → 410, expired → 410, view_count), `AuditChainTest`, `PolicyMatrixTest`.
Test DB: SQLite in-memory (tezlik uchun). CI'da Postgres bilan ham ishlaydi.

## 13. Demo seed (`DemoSeeder`)

Parol hammasi uchun `password` (faqat local/demo). Telefonlar:
`+998900000001` super admin · `+998900000002` moderator · `+998900000010` "Turbo Servis" admini · `+998900000011` Turbo ustasi ·
`+998900000020` "Avto Usta Pro" admini · `+998900000021` uning ustasi · `+998900000030` egasi (Cobalt) · `+998900000031` xaridor/yangi ega.
Mashinalar: Chevrolet Cobalt 2019 (`XWBJA69V9KA123456`, 5 ta tasdiqlangan tashrif, bittasida odometer anomaliya), Chevrolet Gentra 2021 (unclaimed, 2 tashrif),
BYD Song Plus 2024 (1 ta draft). Bitta ochiq nizo, bitta aktiv share link (seeder token'ni konsolga chiqaradi).

## 14. UI/UX talablari (MAJBURIY — barcha interfeys modullari uchun)

Maqsad: 2026-yil darajasidagi zamonaviy, "ilova"dek his etiladigan interfeys. Hakaton hakamlari birinchi 10 soniyada sifatni ko'rishi kerak.

### 14.1. Umumiy dizayn tili
- **Brend:** AvtoPasport. Asosiy rang **emerald** (ishonch, "tasdiqlangan"), neytral **slate/zinc**, urg'u **amber** (ogohlantirish), **rose** (xavf). Shrift: **Inter** (variable), raqamlar uchun `tabular-nums`; VIN va davlat raqami `font-mono tracking-wider`.
- **Yorug' va qorong'i rejim** ikkalasi ham to'liq ishlaydi (Tailwind 4 `dark:` + `prefers-color-scheme`, qo'lda almashtirgich, tanlov localStorage'da try/catch bilan).
- Yumaloq burchaklar `rounded-2xl`, yumshoq soya, 1px `ring` chegaralar, keng bo'sh joy. "Bento" uslubidagi kartalar. Gradient va blur faqat hero/sarlavhada, me'yorida.
- Har holat uchun dizayn: **yuklanish (skeleton)**, **bo'sh holat** (ikonka + tushuntirish + asosiy tugma), **xato**, **muvaffaqiyat (toast)**. Hech qayerda "yalang'och" bo'sh jadval yoki oq ekran bo'lmasin.
- Mobil-first: 360px da to'liq ishlaydi, bosish maydoni ≥ 44px, `safe-area-inset`. Klaviaturadan to'liq foydalanish, `focus-visible` halqalari, `aria-*`, kontrast AA.
- Ikonkalar: React'da **lucide-react**, Filament'da Heroicons (outline). Emoji ishlatilmaydi.
- Barcha matnlar o'zbekcha (lotin), sanalar `dd.mm.yyyy`, sonlar `Intl.NumberFormat('uz')` ("102 000 km").

### 14.2. Inertia + React (ega kabineti, xaridor sahifasi, landing)
O'rnatilgan: Tailwind 4, React 19, @inertiajs/react 2, **lucide-react**, **motion** (`import { motion, AnimatePresence } from 'motion/react'`), **sonner** (toast), recharts, qrcode.react, clsx.
- Tailwind 4 `@theme` da dizayn tokenlari (`resources/css/app.css`): ranglar, radius, shrift. Qayta ishlatiladigan UI primitivlari `resources/js/Components/ui/` da: `Button`, `Card`, `Badge`, `Input`, `Sheet` (mobil pastdan chiqadigan panel), `Dialog`, `Skeleton`, `EmptyState`, `Stat`.
- **Inertia 2 imkoniyatlari:** og'ir ma'lumot uchun `Inertia::defer()` + `<Deferred>` skeleton bilan; havolalarda `prefetch`; uzun timeline uchun `<WhenVisible>`; formalar `useForm` + inline validatsiya xatolari; sahifa almashishda progress bar; `router` so'rovlarida `preserveScroll`.
- **Animatsiya:** sahifa kirishi (fade + 8px ko'tarilish), ro'yxat elementlari stagger, karta hover, raqamlar sanab chiqishi; `prefers-reduced-motion` hurmat qilinadi. Ortiqcha animatsiya yo'q — 150–250ms.
- **Navigatsiya:** mobilda pastki tab bar (Garaj, Qo'shish, Profil) + yuqorida shaffof blur sarlavha; desktopda yuqori navbar. Amallar (ulashish, ruxsat kodi, topshirish, e'tiroz) — `Sheet`/`Dialog` ichida, alohida sahifa emas.
- **Garaj:** mashina kartalari (marka/model, VIN mono, holat badge, oxirgi probeg, tashriflar soni, ishonch xulosasi). Bo'sh garaj — chiroyli onboarding.
- **Mashina sahifasi:** hero (mashina, holat, tezkor amallar), `Stat` qatori (tashriflar, oxirgi km, egalar soni, anomaliyalar), probeg grafigi (gradient area, anomaliya nuqtasi qizil + tooltip), vertikal **timeline** (har tashrif — ochiladigan karta: ustaxona + verified belgisi, ishlar chiplari, dalil suratlari galereyasi lightbox bilan, `TrustBadge`).
- **TrustBadge:** rangli halqa/qalqon ikonka + ball; bosilganda nima uchun shu ball ekanini tushuntiradigan popover (omillar ro'yxati, ✓/✗).
- **Ruxsat kodi:** 6 ta katta raqam, qolgan vaqt uchun aylana taymer, nusxalash tugmasi.
- **Ulashish:** yaratilgach — QR + havola + "Nusxalash" + Web Share API (`navigator.share`) tugmasi; aktiv havolalar ro'yxati ko'rishlar soni bilan.
- **Xaridor sahifasi (`/s/{token}`):** eng chiroyli sahifa bo'lishi shart — "tekshirilgan hisobot" ko'rinishida: yuqorida umumiy xulosa kartasi (ishonch darajasi, ogohlantirishlar: probeg anomaliyasi, ochiq nizo), keyin grafik va timeline, pastda Disclaimer. Chop etish uchun `@media print` uslubi.
- **Landing:** hero (sarlavha, CTA), "qanday ishlaydi" 3 qadam, ega/ustaxona/xaridor uchun foyda bloklari, jonli ko'rinishdagi timeline namunasi, footer.
- PWA: `public/manifest.webmanifest`, theme-color, ikonka (SVG), `<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">`.

### 14.3. Filament 4 (admin va ustaxona panellari)
- Panel sozlamalari: `->spa()`, `->font('Inter')`, `->brandName('AvtoPasport')` (+ SVG logo), `->darkMode()`, `->sidebarCollapsibleOnDesktop()`, `->maxContentWidth(Width::Full yoki SevenExtraLarge)`, `->globalSearch()` (VIN/plate bo'yicha), `->databaseNotifications()` + polling 30s, `->unsavedChangesAlerts()`, navigatsiya guruhlari va badge'lar (tasdiq kutayotganlar soni, ochiq nizolar).
- Jadvallar: qidiruv, filtrlar, `->striped()`, badge ustunlar (enum `color()`/`label()`), bo'sh holat matni va ikonkasi, mobil uchun `->stacked`/responsive ustunlar, `->deferLoading()`, toggleable ustunlar.
- Ko'rish sahifalari **Infolist** bilan (Section, Grid, badge, RepeatableEntry ishlar uchun, ImageEntry dalillar uchun), forma emas.
- Formalar: **Wizard** (mashina → ishlar → dalillar → ko'rib chiqish), Repeater `->collapsible()->itemLabel()`, Select `->searchable()->native(false)`, `->live()` validatsiya, yordamchi matnlar, mask (VIN 17 belgi UPPER, telefon +998).
- Amallar: modal tasdiq (`->requiresConfirmation()`), rang va ikonka, muvaffaqiyatda `Notification::make()->success()`. Xavfli amallar `danger`.
- Dashboard: `StatsOverviewWidget` (trend/sparkline bilan), chart widget (oylik tashriflar), "tasdiq kutayotganlar" jadval-widgeti.
- **Usta telefonda ishlaydi:** FindVehicle sahifasi — bitta katta qidiruv maydoni + "QR skanerlash" tugmasi (kamera to'liq ekran modal), natija kartasi katta tugmalar bilan. Tashrif yaratish wizard'i mobilda qulay.
- Odometer anomaliyasi va ishonch darajasi jadval va ko'rish sahifasida rangli badge bilan ko'rinadi.

### 14.4. "Muammosiz" talabi
Har bir tugma ishlashi shart: ishlamaydigan yoki "tez orada" degan element qo'yilmaydi. Har forma server validatsiyasi xatolarini maydon yonida ko'rsatadi. Har amal natijasi toast/notification bilan bildiriladi. DomainException — foydalanuvchiga tushunarli o'zbekcha xabar.
