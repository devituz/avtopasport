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
          PostgreSQL 17      Redis 7 (cache, session, queue)      MinIO (S3, private)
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
    Ownership/           InitiateTransfer, AcceptTransfer, DeclineTransfer, CancelTransfer, VerifyOwnership
    Workshops/           CreateWorkshop, InviteMember, SetWorkshopStatus
    Services/            CreateVisit, UpdateDraftVisit, SubmitVisit, ConfirmVisit, RejectVisit,
                         AcknowledgeVisit, CreateCorrection
    Disputes/            OpenDispute, RespondDispute, ResolveDispute
    Access/              IssueGrantCode, RedeemGrantCode
    Sharing/             CreateShareLink, RevokeShareLink, ResolveShareLink
    Evidence/            StoreEvidence
  Support/               VinValidator, OdometerGuard, TrustScore, AuditLogger, PlateMasker, PhoneNormalizer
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
| `vehicles` | id, public_id, vin (char 17, unique), brand, model, year (smallint), color, engine?, status (default `unclaimed`), created_by_workshop_id?, created_by_user_id, timestamps | |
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
Ownership\InitiateTransfer::handle(User $owner, Vehicle $v, string $toPhone): OwnershipTransfer
Ownership\AcceptTransfer::handle(User $newOwner, OwnershipTransfer $t): Ownership   // share/grant'larni bekor qiladi
Ownership\DeclineTransfer / CancelTransfer ::handle(User $u, OwnershipTransfer $t): OwnershipTransfer
Workshops\CreateWorkshop::handle(User $creator, array $data): Workshop
Workshops\InviteMember::handle(User $admin, Workshop $w, string $phone, WorkshopRole $role): WorkshopMember
Workshops\SetWorkshopStatus::handle(User $admin, Workshop $w, WorkshopStatus $status): Workshop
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
| `OwnershipPolicy::verify`, `DisputePolicy::resolve` | moderator |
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
| POST | `/garage/visits/{visit}/acknowledge` | `VisitController@acknowledge` | `visits.acknowledge` |
| POST | `/garage/visits/{visit}/dispute` | `VisitController@dispute` | `visits.dispute` |
| POST | `/garage/vehicles/{vehicle}/grant-code` | `GrantController@store` | `grants.store` |
| GET/POST/DELETE | `/garage/vehicles/{vehicle}/shares`, `/garage/shares/{share}` | `ShareController@index/store/destroy` | `shares.*` |
| POST | `/garage/vehicles/{vehicle}/transfer` | `TransferController@store` | `transfers.store` |
| POST | `/garage/transfers/{transfer}/accept`·`decline`·`cancel` | `TransferController@...` | `transfers.*` |
| GET | `/s/{token}` | `PublicShareController@show` (throttle 60,1) | `share.public` |
| GET | `/v/{vehicle}` | `PublicShareController@qr` (QR landing — faqat marka/model + "egasidan havola so'rang") | `vehicle.qr` |
| GET | `/evidence/{evidence}` | `EvidenceController@show` (policy → signed temporary URL redirect) | `evidence.show` |

Inertia shared props: `auth.user {public_id, name, phone, platform_role, workshops[{slug,name,role}]}`, `flash {success, error}`, `pendingTransfers` (soni).

**Frontend sahifalar (`resources/js/Pages`)**: `Home`, `Auth/Login`, `Auth/Register`, `Garage/Index`, `Garage/VehicleCreate`,
`Garage/VehicleShow` (timeline, OdometerChart, TrustBadge, shares, grant kodi, transfer), `Public/Share`, `Public/ShareGone`, `Public/VehicleQr`.
Komponentlar: `Timeline`, `VisitCard`, `TrustBadge`, `OdometerChart` (recharts), `QrCode` (qrcode.react), `Disclaimer`.
Visit DTO (backend → frontend, `App\Http\Resources\VisitResource`):
`{public_id, visit_date, odometer_km, status, workshop:{name, city, verified}, mechanic_name, items:[{category, category_label, action, action_label, description, part_name}], evidence:[{public_id, type, url}], trust:{score, level, flags[]}, owner_ack, disputed, is_correction, corrected_by?, entered_at}`.
Public variantda `mechanic_name` qisqartiriladi, narx va izohlar chiqarilmaydi.

## 10. Infratuzilma

**Dev (`docker-compose.yml`)**: `app` (php-fpm 8.4 + ext pgsql, redis, intl, gd, zip, exif, pcntl, opcache), `nginx`, `postgres:17-alpine`,
`redis:7-alpine`, `minio` + `minio-init` (bucket `avtopasport`, private), `queue` (`php artisan queue:work`), `scheduler`
(`php artisan schedule:work`), `vite` (node 22, `npm run dev`), `mailpit`. Port: web 8000, vite 5173, minio console 9001, mailpit 8025.
`Makefile`: `up`, `down`, `sh`, `migrate`, `fresh` (migrate:fresh --seed), `test`, `logs`.

**Prod (Docker Swarm, `deploy/stack.yml`)**: bitta image `ghcr.io/devituz/avtopasport:<sha>` (multi-stage: composer → node build → php-fpm + nginx, supervisord yo'q:
`app` (php-fpm) va `web` (nginx, statik fayllar shu image'dan) alohida service, `ROLE` env bilan entrypoint tanlaydi).
Service'lar: `web` (2 replika), `app` (2), `queue` (1), `scheduler` (1), `postgres` (1, volume, node label `db=true`), `redis` (1), `minio` (1).
`update_config: order: start-first, failure_action: rollback`, healthcheck'lar. Secret'lar: `docker secret` (`app_key`, `db_password`, `minio_secret`) — entrypoint `*_FILE` ni env'ga o'qiydi.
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
- Fayllar: `s3` disk private, `temporaryUrl` 10 daq; `StoreEvidence` MIME'ni kontent bo'yicha tekshiradi, rasmni Intervention Image bilan qayta kodlaydi (EXIF yo'qoladi).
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
