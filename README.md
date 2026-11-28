# AvtoPasport

AvtoPasport — avtomobilning raqamli xizmat pasporti: ustaxonalar har bir tashrifni VIN bo'yicha qayd etadi va tasdiqlangan yozuv keyin o'zgartirilmaydi.
Egasi tarixni o'z garajida ko'radi, ustaga 24 soatlik ruxsat kodi beradi va xaridorga muddatli, faqat o'qiladigan havola yuboradi (shaxsiy ma'lumotsiz, davlat raqami maskalangan).
Har yozuvga avtomatik ishonch bali (yashil, sariq, qizil) qo'yiladi; probeg kamaysa, yozuv kech kiritilsa yoki nizo ochilsa bu darhol ko'rinadi.

Hujjatlar: [TZ](docs/TZ.md) · [Arxitektura (kontrakt)](docs/ARCHITECTURE.md) · [Deploy](docs/DEPLOY.md) · [Demo ssenariysi](docs/DEMO.md)

## Stek

| Qatlam | Texnologiya |
|---|---|
| Backend | PHP 8.4, Laravel 12, Actions + Policies (modulli monolit) |
| Panellar | Filament 4: `/admin` (moderator, super admin), `/workshop` (ustaxona, tenant = Workshop) |
| Frontend | Inertia 2 + React 19 + TypeScript + Tailwind 4 (ega kabineti, xaridor sahifasi, landing) |
| Ma'lumot | PostgreSQL 17 (immutability trigger'lari bilan), Redis 7 (cache, session, queue) |
| Fayllar | Private lokal disk (`storage/app/private/evidence`), faqat 10 daqiqalik signed URL orqali |
| Testlar | Pest 3, Larastan (level 5), Pint |
| Infratuzilma | Dev: docker compose. Prod: Docker Swarm (`deploy/stack.yml`), GitHub Actions → GHCR |

## Tez boshlash (docker compose)

```sh
cp .env.docker.example .env   # yoki: make env
make up                        # app, nginx, postgres, redis, queue, scheduler, vite, mailpit
make key                       # APP_KEY
make fresh                     # migrate:fresh --seed — demo ma'lumot; konsolda xaridor havolasi chiqadi
```

Boshqa buyruqlar: `make help`, `make down`, `make sh`, `make migrate`, `make test`, `make logs`, `make ps`, `make build-prod`.

| Manzil | Nima |
|---|---|
| http://localhost:8000 | Landing, `/login`, `/register`, `/garage` (ega kabineti) |
| http://localhost:8000/admin | Admin panel (moderator / super admin) |
| http://localhost:8000/workshop | Ustaxona paneli (`/workshop/turbo-servis`, `/workshop/avto-usta-pro`) |
| http://localhost:8000/s/{token} | Xaridor havolasi (token `make fresh` chiqishida) |
| http://localhost:5173 | Vite dev server (HMR) |
| http://localhost:8025 | Mailpit (SMTP `1025`) |
| `localhost:5432` | PostgreSQL (`avtopasport` / `secret`) |

> **Port.** Standart web porti — **8000**. U band bo'lsa, `.env` da `APP_PORT` **va** `APP_URL` ni birga o'zgartiring
> (masalan `APP_PORT=8770`, `APP_URL=http://localhost:8770`), keyin `make up`. Faqat bittasi o'zgarsa, havolalar
> (xaridor havolasi, QR, signed URL) noto'g'ri portga qaraydi. Ushbu hujjatdagi `localhost:8000` o'rniga o'z portingizni qo'ying.

MinIO dev muhitda **yo'q**: dalil fayllari lokal private diskda saqlanadi (`EVIDENCE_DISK=local`). S3 keyingi bosqich
(`EVIDENCE_DISK=s3`, `AWS_*` o'zgaruvchilari `.env.docker.example` da izohda turibdi).

### Docker'siz (lokal PHP)

```sh
composer install && npm ci
cp .env.example .env && php artisan key:generate
# .env da: DB_CONNECTION=sqlite (yoki lokal Postgres manzilini yozing)
touch database/database.sqlite && php artisan migrate:fresh --seed
php artisan serve        # va alohida oynada: npm run dev
```

Lokal PHP'da `intl` kengaytmasi bo'lmasa, yozuvi bor Filament jadval sahifalari (masalan `/workshop/{slug}/members`) 500 beradi.
SQLite'da Postgres trigger'lari ishlamaydi; immutability Model darajasida baribir ishlaydi.

## Demo akkauntlar

Hammasining paroli `password`. `DemoSeeder` faqat `APP_ENV` = `local`, `testing` yoki `demo` bo'lganda ishlaydi.

| Telefon | Ism | Kim | Qayerga kiradi |
|---|---|---|---|
| `+998900000001` | Bekzod Karimov | Super admin | `/admin` |
| `+998900000002` | Dilnoza Rahimova | Moderator | `/admin` |
| `+998900000010` | Sardor Toshmatov | "Turbo Servis" admini | `/workshop/turbo-servis` |
| `+998900000011` | Jasur Ergashev | "Turbo Servis" ustasi | `/workshop/turbo-servis` |
| `+998900000020` | Otabek Yusupov | "Avto Usta Pro" admini | `/workshop/avto-usta-pro` |
| `+998900000021` | Rustam Qodirov | "Avto Usta Pro" ustasi | `/workshop/avto-usta-pro` |
| `+998900000030` | Aziz Nematov | Chevrolet Cobalt egasi | `/garage` |
| `+998900000031` | Malika Saidova | BYD Song Plus egasi (egalik hali tasdiqlanmagan), Cobalt uchun topshirish taklifini oluvchi | `/garage` |

Demo mashinalar:

| Mashina | VIN | Holat |
|---|---|---|
| Chevrolet Cobalt 2019, `01A123BC` | `XWBJA69V9KA123456` | `verified`, egasi Aziz. 6 ta tashrif: bittasi probeg anomaliyasi bilan, bittasi kech kiritilgan, bittasi ochiq nizo bilan (`disputed`). Aktiv xaridor havolasi (7 kun) va Malikaga topshirish taklifi bor |
| Chevrolet Gentra 2021, `10B456CA` | `XWBJF69V0MA654321` | `unclaimed` (egasiz), "Avto Usta Pro"da 2 ta tasdiqlangan tashrif |
| BYD Song Plus 2024, `01Z777ZZ` | `LGXCE4CB3R0123457` | `claimed`, egasi Malika — **egalik tasdiqlanmagan** (`pending_verification`): texpasport yuklash → moderator tasdiqlaydi namunasi. "Turbo Servis"da 1 ta `draft` tashrif, Turbo Servis'ga ishlatilgan grant |

## Loyiha tuzilmasi

```
app/
  Actions/        Biznes mantiq: Vehicles, Ownership, Workshops, Services, Disputes, Access, Sharing, Evidence
  Policies/       Ruxsatlar (Vehicle, ServiceVisit, Workshop, Ownership, Dispute, AuditLog, ...)
  Support/        VinValidator, OdometerGuard, TrustScore, AuditLogger, PlateMasker, PhoneNormalizer
  Enums/ Models/  Holat enum'lari (label(), color()) va Eloquent modellar (public_id = ULID)
  Filament/Admin  Admin panel: resurslar, StatsOverview, OpenDisputes
  Filament/Workshop  Ustaxona paneli: FindVehicle, RedeemGrant, Dashboard, ServiceVisits wizard, Members, Disputes
  Http/           Inertia controller'lari, HandleInertiaRequests, SecurityHeaders
  Console/Commands  audit:verify, transfers:expire (har soat, scheduler)
resources/js/     React (TSX): Pages (Home, Auth, Garage, Public), Components (Timeline, TrustBadge, OdometerChart, ui/)
database/         migratsiyalar (Postgres trigger'lari bilan), factory'lar, DemoSeeder
docker/           php Dockerfile qismlari, nginx/default.conf, entrypoint
deploy/           stack.yml (Swarm), deploy.sh, migrate.sh, .env.prod.example, README
.github/workflows ci.yml (pint, phpstan, pest + Postgres, build, tsc), deploy.yml ([deploy] → GHCR → Swarm)
tests/            Pest: Feature + Unit
```

Asosiy qoida: Filament, Inertia controller va Console buyruqlari biznes mantiqni o'zi bajarmaydi, faqat `app/Actions/*` ni chaqiradi.
Batafsil: [ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Testlar

```sh
make test                         # docker ichida, SQLite :memory:
make test-pg                      # docker ichida, PostgreSQL (CI bilan bir xil; alohida avtopasport_test bazasi)
php artisan test                  # lokal (SQLite in-memory)
php artisan test --filter=VisitImmutabilityTest
vendor/bin/phpstan analyse        # larastan level 5
vendor/bin/pint --test
npx tsc --noEmit && npm run build
php artisan audit:verify          # audit jurnali hash zanjiri
```

> **Diqqat — konteynerda testni qo'lda ishga tushirsangiz `-e APP_ENV=testing` shart.** Konteynerda `APP_ENV=local` real
> muhit o'zgaruvchisi bo'lib, `phpunit.xml` uni bosib o'tmaydi (CSRF 419 xatolari). PostgreSQL'da esa `DB_DATABASE=avtopasport_test`
> ham bering — aks holda testlar (`RefreshDatabase`) **dev bazani tozalaydi**:
>
> ```sh
> docker compose exec -e APP_ENV=testing app ./vendor/bin/pest
> docker compose exec -e APP_ENV=testing -e DB_CONNECTION=pgsql -e DB_DATABASE=avtopasport_test app ./vendor/bin/pest
> ```
>
> `make test` / `make test-pg` buni o'zi qiladi. Testlar dalil fayllarini loyihaning `storage/app/private/evidence` katalogiga
> yozmaydi — `evidence` diski har test uchun `/tmp` ostidagi vaqtinchalik ildizga yo'naltiriladi (`tests/Pest.php`).


Majburiy to'plam (ARCHITECTURE §12): VinValidator, PlateMasker, OdometerGuard, TrustScore, VisitStateMachine, VisitImmutability,
OwnershipUnique, TransferFlow, GrantAccess, ShareLink, AuditChain, PolicyMatrix, hamda SecurityHardening va sahifa smoke testlari.
Oxirgi lokal natija: 349 passed, 1 skipped (Postgres trigger testi faqat `pgsql` da ishlaydi).

## Ochiq muammolar

- **SMS OTP yo'q (P2).** `phone_verified_at` faqat seed'da to'ldiriladi. Shu sabab telefon raqamiga (akkauntsiz) yuborilgan topshirish
  taklifini keyin ro'yxatdan o'tgan odam qabul qila olmaydi — egasi taklifni qayta yuborishi kerak. Ustaxonaga `admin` rolida taklif
  qilingan tasdiqlanmagan raqam faolsiz ulanadi; ustaxona admini uni panelda qayta faollashtiradi.
- **Texpasport yuklash oqimi yo'q** (FR-3.3). Egalik `pending_verification` da qoladi, moderator `/admin` da qo'lda tasdiqlaydi yoki rad etadi.
  Rad etilsa, da'vogarning havola va grant'lari bekor qilinadi.
- **Grant ustaxona chegarasi.** Ikki ustaxonada ishlaydigan usta A ustaxonaga berilgan grant bilan tarixni B panelida ham ko'radi.
- **CSP** faqat `Report-Only` rejimida (Filament/Livewire inline skriptlari enforce rejimida sinalmagan).
- **Lokal `intl`** yo'q bo'lsa Filament paginatsiyali jadvallar 500 beradi (Docker image'da `intl` bor).
- Postgres trigger'lari, `web` image build'i va Swarm deploy lokal sinalmagan — CI (Postgres service) va birinchi deployda tekshiriladi.
- Prod'dan oldin `Relation::enforceMorphMap` qo'yish tavsiya etiladi (aks holda audit `entity_type` klass nomi bilan yoziladi).
- Dalil fayllari bitta node'dagi volume'da; ko'p node'ga o'tishda S3 kerak.

## Lokal CI va E2E

| Buyruq | Nima qiladi |
|---|---|
| `make ci` | GitHub CI qadamlarini **toza nusxada** (git HEAD) Docker ichida yurgizadi: pint, phpstan, pest (alohida PostgreSQL), `npm ci`, build, tsc. GitHub Actions ishlamaganda ham to'liq tekshiruv beradi. |
| `make e2e-qr` | QR skanerni **sun'iy kamera** bilan sinaydi: headless Chrome'ga demo mashina QR kodi video sifatida beriladi, skaner uni o'qib mashinani topishi tekshiriladi. Talab: Google Chrome, ffmpeg, ishlab turgan ilova. |
