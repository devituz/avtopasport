# AvtoPasport — Texnik topshiriq (TZ)

Versiya: 1.0 · Sana: 2026-11-28 · Holat: tasdiqlangan (MVP)

---

## 1. Umumiy ma'lumot

### 1.1. Maqsad
Ishlatilgan avtomobil bozorida axborot assimetriyasini kamaytirish. Avtomobilning ustaxonalar tomonidan qayd etilgan,
o'zgartirib bo'lmaydigan xizmat tarixini VIN asosida yagona raqamli pasportda saqlash va egasi ruxsati bilan xaridorga ko'rsatish.

### 1.2. Asosiy tamoyillar (o'zgarmas)
1. **Immutable tarix.** `confirmed` holatidagi yozuv o'zgartirilmaydi va o'chirilmaydi. Xato faqat tuzatish yozuvi bilan to'g'irlanadi.
2. **Kelib chiqish ko'rinadi.** Har yozuvda: ustaxona, usta, bajarilgan sana, kiritilgan sana, tasdiqlagan shaxs.
3. **Ishonch darajasi.** Har yozuvga avtomatik hisoblanadigan ishonch bali (yashil, sariq, qizil) biriktiriladi.
4. **Maxfiylik sukut bo'yicha.** Shaxsiy ma'lumot hech qayerda avtomatik ochilmaydi.
5. **Ruxsat backendda.** Barcha ruxsatlar server tomonida (Policy) tekshiriladi.
6. **Halollik.** Platforma "to'liq tarix" deb kafolat bermaydi: "Platformada qayd etilgan tarix" deb yoziladi.

### 1.3. Atamalar
| Atama | Ma'nosi |
|---|---|
| Pasport | `vehicles` yozuvi + unga bog'liq butun tarix |
| Tashrif (visit) | Mashinaning ustaxonaga bir marta kelishi, ish buyurtmasi |
| Ish (item) | Tashrif ichidagi bitta ish yoki qism |
| Dalil (evidence) | Surat, chek, hujjat |
| Unclaimed | Ustaxona yaratgan, hali egasi biriktirilmagan pasport |
| Grant | Egasi ustaxonaga bergan vaqtinchalik tarixni ko'rish ruxsati |
| Share link | Xaridor uchun muddatli, faqat o'qiladigan havola |

---

## 2. Aktorlar va rollar

Rollar uch darajada:

| Daraja | Maydon | Qiymatlar |
|---|---|---|
| Platforma | `users.platform_role` | `user`, `moderator`, `super_admin` |
| Ustaxona | `workshop_members.role` | `admin`, `mechanic` |
| Mashina | aktiv `ownerships` yozuvi | egasi (fakt, rol emas) |
| Mehmon | `share_links` token | xaridor |

Bitta foydalanuvchi bir vaqtda egasi, usta (bir nechta ustaxonada) va moderator bo'lishi mumkin.

### 2.1. Super admin
- Ustaxonalarni tasdiqlaydi (`pending → verified`), to'xtatadi (`suspended`), bloklaydi (`blocked`).
- Moderatorlarni tayinlaydi.
- Barcha jadvallarni ko'radi (o'qish), audit log'ni ko'radi.
- Xizmat yozuvlarini **o'chira olmaydi va tahrirlay olmaydi**.

### 2.2. Moderator
- Egalik da'volarini (texpasport surati) tasdiqlaydi yoki rad etadi.
- Nizolarni hal qiladi: `dispute_rejected` yoki ustaxonadan tuzatish talab qiladi.
- Egalikni qo'lda o'tkazadi (alohida holatlarda, sababi bilan, audit log'ga yoziladi).

### 2.3. Ustaxona admini
- Ustaxona profilini yaratadi (yaratilganda `pending`).
- Xodim qo'shadi telefon raqami bo'yicha (taklif), rolini o'zgartiradi, faolsizlantiradi.
- Ustalar yuborgan tashriflarni tasdiqlaydi (`confirm`) yoki qaytaradi (`reject` + sabab).
- Tuzatish yozuvi yaratadi (`amends_visit_id`).
- Nizoga ustaxona javobini yozadi.
- Dashboard: bugungi va oylik tashriflar, tasdiq kutayotganlar, nizolar.

### 2.4. Usta
- Mashinani VIN, davlat raqami yoki QR orqali topadi.
- Mashina topilmasa, `unclaimed` pasport yaratadi.
- Tashrif ochadi (`draft`), ish va qismlarni, km'ni, izohni, suratlarni kiritadi va yuboradi (`submitted`).
- O'z yuborgan yozuvini tasdiqlay **olmaydi**.
- Mashinaning boshqa ustaxonalardagi tarixini faqat aktiv **grant** bo'lsa ko'radi.

### 2.5. Egasi
- Ro'yxatdan o'tadi (telefon + parol; P2: SMS OTP).
- Mashina qo'shadi yoki `unclaimed` pasportni o'ziga biriktiradi.
- Tarixni ko'radi (timeline, probeg grafigi, ishonch belgilari).
- Yozuvni tasdiqlaydi ("to'g'ri") yoki e'tiroz bildiradi (30 kun ichida).
- Ustaxonaga grant beradi: 6 xonali kod yoki QR, 24 soat muddatli.
- Xaridor uchun havola yaratadi va bekor qiladi, ko'rishlar sonini ko'radi.
- Egalikni boshqa telefon raqamiga topshiradi.

### 2.6. Xaridor (mehmon)
- `/s/{token}` orqali faqat o'qiydi.
- Shaxsiy ma'lumotlarni ko'rmaydi (4-bo'lim).

---

## 3. Funksional talablar

### FR-1. Autentifikatsiya
- FR-1.1. Ro'yxatdan o'tish: ism, telefon (`+998XXXXXXXXX`, unique), parol (min 8).
- FR-1.2. Kirish: telefon + parol. 5 ta xato urinishdan keyin 1 daqiqaga bloklanadi.
- FR-1.3. Bitta login uchta joyda ishlaydi: Filament `/admin`, `/workshop`, Inertia `/garage`.
- FR-1.4. `/admin` faqat `moderator` va `super_admin` uchun. `/workshop` faqat aktiv `workshop_members` uchun.
- FR-1.5. (P2) SMS OTP — Eskiz.

### FR-2. Avtomobil pasporti
- FR-2.1. VIN validatsiyasi: 17 belgi, `[A-HJ-NPR-Z0-9]`, avtomatik UPPER. 9-belgi (check digit) mos kelmasa faqat ogohlantirish beriladi — faqat Shimoliy Amerika VIN'larida (WMI birinchi belgisi 1–5); boshqalarida (masalan XWB…) u nazorat raqami emas.
- FR-2.2. VIN unique. Band VIN'ni qo'shishga urinilsa:
  - pasport `unclaimed` bo'lsa → "Bu mashinaning tarixi bor, o'zingizga biriktirasizmi?" → claim;
  - egasi bor bo'lsa → "Bu VIN band" → egalik da'vosi (texpasport surati → moderator).
    **MVP:** ilova ichida da'vo yuborish jarayoni yo'q — da'vo qo'lda ko'riladi. Foydalanuvchiga ikki yo'l aytiladi:
    (1) oldingi egasi ilovada «Egalikni topshirish» qiladi; (2) texpasport bilan qo'llab-quvvatlashga murojaat
    (`SUPPORT_CONTACT` env, bo'sh bo'lsa aloqa ko'rsatilmaydi) — moderator `VerifyOwnership` yoki qo'lda o'tkazish orqali hal qiladi.
- FR-2.3. Maydonlar: VIN, marka, model, yil (1980..joriy+1), rang, davlat raqami (ixtiyoriy), dvigatel (ixtiyoriy).
- FR-2.4. Davlat raqami tarixi `vehicle_plates` jadvalida saqlanadi. Qidiruv eski raqam bo'yicha ham ishlaydi.
  Joriy raqam butun tizimda yagona (`vehicle_plates (plate) WHERE valid_to IS NULL` unique): boshqa mashinada qayd etilgan
  raqamni yozib bo'lmaydi. Format: `01A123BC` / `01123ABC` yoki 5–10 lotin harfi/raqam (kamida bitta harf va bitta raqam).
- FR-2.5. Pasport holati: `unclaimed`, `claimed`, `verified`.
- FR-2.6. Har pasportda QR kod bor: `/{app}/v/{public_id}`. QR o'zi tarixni ochmaydi, faqat mashinani identifikatsiya qiladi.

### FR-3. Egalik
- FR-3.1. Bir mashinada bitta aktiv egalik (`ended_at IS NULL`) — DB partial unique index bilan.
- FR-3.2. Claim: egalik `pending_verification` holatida yaratiladi. Egasi tarixni darhol ko'radi, pasport holati `claimed` bo'ladi.
- FR-3.3. Verifikatsiya: egasi texpasport suratini yuklaydi → moderator tasdiqlaydi → `verified`.
- FR-3.4. Topshirish:
  - egasi yangi egasining telefonini kiritadi → `ownership_transfers` (`initiated`, 72 soat);
  - yangi egasi o'z kabinetida qabul qiladi → eski egalik `ended_at=now`, yangisi `active`;
  - rad etish, bekor qilish va muddat o'tishi qo'llab-quvvatlanadi.
- FR-3.5. Egalik tugaganda shu egasining barcha share link va grant'lari avtomatik bekor qilinadi.
- FR-3.6. Yangi egasi butun xizmat tarixini ko'radi, lekin oldingi egalarning shaxsiy ma'lumotlari va `owner_note`larini ko'rmaydi.

### FR-4. Ustaxona
- FR-4.1. Ro'yxatdan o'tgan foydalanuvchi ustaxona yaratadi: nom, STIR (9 raqam), manzil, telefon, koordinata (ixtiyoriy). Yaratuvchi `admin` bo'ladi.
- FR-4.2. Holatlar: `pending`, `verified`, `suspended`, `blocked`. `pending` ustaxona ishlay oladi, lekin uning yozuvlari ishonch balida "tasdiqlanmagan ustaxona" deb belgilanadi.
- FR-4.3. `suspended` yoki `blocked` ustaxona yangi tashrif yarata olmaydi. Eski yozuvlari ko'rinadi, `blocked` bo'lsa ogohlantirish belgisi bilan.
- FR-4.4. Xodimlar: telefon bo'yicha qo'shiladi. Foydalanuvchi mavjud bo'lmasa, taklif yaratiladi va u ro'yxatdan o'tganda avtomatik ulanadi.
- FR-4.5. Xodimni faolsizlantirish mumkin, lekin o'chirib bo'lmaydi.

### FR-5. Xizmat tashrifi
- FR-5.1. Maydonlar: mashina, ustaxona, yaratgan usta, `visit_date` (≤ bugun), `odometer_km` (0..2 000 000), izoh, ishlar ro'yxati (≥1).
- FR-5.2. Ish: kategoriya (katalogdan), tavsif, qism nomi, qism raqami, harakat (`inspected`, `repaired`, `replaced`, `installed`, `adjusted`), soni, narx (ixtiyoriy, xaridorga ko'rsatilmaydi).
- FR-5.3. Holatlar mashinasi:
  ```
  draft ──submit──▶ submitted ──confirm──▶ confirmed ──dispute──▶ disputed
    ▲                   │                                            │
    └─────reject────────┘                         resolve: rejected → confirmed (dispute_rejected belgisi)
                                                           corrected → confirmed + tuzatish yozuvi
  ```
  - `draft`: faqat ustaxona ko'radi, yaratgan usta va admin tahrirlay oladi.
  - `submitted`: tahrirlab bo'lmaydi.
  - `confirm`: faqat ustaxona admini. Agar admin = yaratuvchi bo'lsa ham ruxsat beriladi, lekin `self_confirmed=true` belgisi qo'yiladi.
  - `confirmed`: IMMUTABLE. Egasiga bildirishnoma yuboriladi.
- FR-5.4. Egasining harakatlari: `acknowledge` (`owner_ack_at`) yoki `dispute` (sabab ≥ 10 belgi, `confirmed_at` dan 30 kun ichida).
- FR-5.5. Tuzatish: ustaxona admini `confirmed` yoki `disputed` yozuv uchun yangi tashrif yaratadi (`amends_visit_id`). Eski yozuv "tuzatilgan" belgisi bilan ko'rinishda qoladi.
- FR-5.6. **Probeg nazorati (OdometerGuard):** yangi yozuvning km'i shu mashinaning `visit_date` bo'yicha oldingi tasdiqlangan yozuvidan kam bo'lsa → `odometer_anomaly=true`. Yozuv saqlanadi, lekin qizil ogohlantirish bilan.
- FR-5.7. **Kech kiritish:** `created_at − visit_date > 30 kun` bo'lsa → `entered_late=true`.
- FR-5.8. Dalillar: jpg/png/webp/pdf, ≤ 10 MB, tashrifga ≤ 10 ta. Rasmlarda EXIF tozalanadi. Maxfiy diskda saqlanadi, faqat signed URL (10 daqiqa) orqali beriladi. SHA-256 hisoblanadi.

### FR-6. Tarixga kirish (grant)
- FR-6.1. Usta VIN orqali mashinani topganda faqat qisqa ma'lumotni ko'radi: marka, model, yil, rang, holat.
- FR-6.2. Egasi `/garage` da "Ustaga ruxsat berish" bosadi → 6 xonali kod (10 daqiqa amal qiladi) chiqadi. Usta kodni kiritadi → shu ustaxona uchun 24 soatlik grant yaratiladi.
- FR-6.3. O'z ustaxonasi yaratgan tashriflarni ustaxona har doim ko'radi.
- FR-6.4. `unclaimed` mashinaning tarixini istalgan verified ustaxona ko'radi (egasi yo'q, maxfiy shaxs yo'q).

### FR-7. Xaridor havolasi
- FR-7.1. Egasi havola yaratadi: yorliq ("OLX xaridori"), muddat (1, 3, 7 yoki 30 kun).
- FR-7.2. Token 32 bayt (base64url). Bazada faqat SHA-256 hash saqlanadi. To'liq URL faqat yaratilgan paytda bir marta ko'rsatiladi (QR bilan).
- FR-7.3. Sahifada: mashina, egalar soni, timeline, probeg grafigi, ishonch belgilari, "Platformada qayd etilgan tarix" ogohlantirishi.
- FR-7.4. Bekor qilingan yoki muddati o'tgan havola → 410 sahifa.
- FR-7.5. `view_count` va `last_viewed_at` yangilanadi. Sahifada `noindex`. Rate limit: IP uchun 60/daqiqa.

### FR-8. Ishonch bali (TrustScore)
Har tasdiqlangan tashrif uchun 0–100 ball va daraja:

| Omil | Ball |
|---|---|
| Ustaxona `verified` | +30 |
| Admin tasdiqlagan, `self_confirmed=false` | +20 |
| Egasi tasdiqlagan (`owner_ack_at`) | +20 |
| Dalil bor (≥1 fayl) | +15 |
| O'z vaqtida kiritilgan (`entered_late=false`) | +15 |

Darajalar: ≥70 `high` (yashil), 40–69 `medium` (sariq), <40 `low` (qizil).
Majburiy qizil holatlar: `odometer_anomaly`, ochiq nizo, ustaxona `blocked`.

### FR-9. Nizolar
- FR-9.1. Egasi ochadi (FR-5.4). Ustaxona javob yozadi. Moderator hal qiladi.
- FR-9.2. Natijalar: `rejected` (yozuv to'g'ri) yoki `upheld` (ustaxona tuzatish kiritishi kerak).
- FR-9.3. Nizo yozuvni hech qachon yashirmaydi va o'chirmaydi.

### FR-10. Audit
- FR-10.1. Har bir holat o'zgarishi, egalik o'zgarishi, grant, share link, rol o'zgarishi, moderator qarori `audit_logs` ga yoziladi: actor, entity, action, old, new, ip, user_agent.
- FR-10.2. Audit log append-only: UPDATE va DELETE yo'q.
- FR-10.3. Har yozuv `prev_hash` va `hash = sha256(prev_hash + payload)` maydonlariga ega. `php artisan audit:verify` zanjirni tekshiradi.

### FR-11. Bildirishnomalar (MVP: database)
Yangi tasdiqlangan yozuv (egasiga), nizo ochildi (ustaxonaga), nizo hal qilindi (ikkala tomonga), topshirish taklifi (yangi egasiga), ustaxona tasdiqlandi (adminga).

### FR-12. Dashboardlar
- Ustaxona: bugungi va oylik tashriflar, tasdiq kutayotganlar, nizolar, so'nggi 10 tashrif.
- Admin: foydalanuvchilar, mashinalar, ustaxonalar (holat bo'yicha), tasdiqlangan yozuvlar, ochiq nizolar.

---

## 4. Maxfiylik matritsasi

| Ma'lumot | Egasi | Usta (grant) | Ust. admini | Xaridor | Moderator |
|---|---|---|---|---|---|
| VIN, marka, model, yil | ✅ | ✅ | ✅ | ✅ | ✅ |
| Davlat raqami | ✅ | ✅ | ✅ | maska `01 A *** BC` | ✅ |
| Egasining ismi va telefoni | o'zi | ❌ | ❌ | ❌ | ✅ |
| Egalar soni | ✅ | ❌ | ❌ | ✅ | ✅ |
| Oldingi egalar kimligi | ❌ | ❌ | ❌ | ❌ | ✅ |
| Ustaxona nomi va shahri | ✅ | ✅ | ✅ | ✅ | ✅ |
| Usta ismi | ✅ | ✅ | ✅ | ism + familiya bosh harfi | ✅ |
| Ish narxi | ✅ | o'z ishida | o'z ishida | ❌ | ✅ |
| Dalil fayllari | ✅ | ✅ | ✅ | ✅ | ✅ |
| `owner_note` | joriy ega | ❌ | ❌ | ❌ | ✅ |
| Nizo matni | ✅ | o'z ishida | o'z ishida | faqat belgi | ✅ |

---

## 5. Nofunksional talablar

| # | Talab |
|---|---|
| NFR-1 | Stek: PHP 8.4, Laravel 12, Filament 4, Inertia 2 + React 19 + TypeScript + Tailwind 4, PostgreSQL 17, Redis 7 |
| NFR-2 | Docker: dev uchun `docker compose`, prod uchun Docker Swarm stack, zero-downtime rolling update |
| NFR-3 | Ishlash tezligi: sahifa p95 < 300 ms (100 ta tashrifli mashina) |
| NFR-4 | Xavfsizlik: OWASP Top 10; CSRF; rate limit (login, share, grant kodi); maxfiy fayllar; HTTPS; xavfsizlik header'lari |
| NFR-5 | Mobil: ega kabineti, xaridor sahifasi va usta formalari 360 px kenglikda to'liq ishlaydi |
| NFR-6 | Til: o'zbek (lotin) asosiy, barcha matnlar `lang/` orqali (ru keyin qo'shiladi) |
| NFR-7 | Testlar: Pest; holat o'tishlari, Policy matritsasi, OdometerGuard, TrustScore, share token — majburiy |
| NFR-8 | Kuzatuv: `/up` health, strukturali log (stderr JSON), Laravel queue failed jobs |
| NFR-9 | Zaxira: Postgres kunlik `pg_dump` (14 kun), evidence volume zaxirasi |
| NFR-10 | Vaqt zonasi `Asia/Tashkent`, sanalar `dd.mm.yyyy` |

---

## 6. MVP doirasi

**P0 (majburiy):** FR-1 (parol), FR-2, FR-3.1–3.2, FR-4, FR-5, FR-6, FR-7, FR-8, FR-10 (hash'siz ham bo'ladi), seed demo ma'lumot.
**P1:** FR-3.3–3.6, FR-9, FR-11, FR-12, QR stiker PDF, audit hash zanjiri.
**P2:** SMS OTP, ru tili, reyting, eslatmalar, xarita, tashqi registrlar.

## 7. Qabul mezonlari (demo ssenariysi)
1. Usta egasi yo'q mashina uchun 3 ta tashrif yaratadi, admin ularni tasdiqlaydi.
2. Egasi ro'yxatdan o'tadi, VIN'ni kiritadi, tarixni ko'radi va claim qiladi.
3. Boshqa ustaxona ustasi grant'siz tarixni ko'rmaydi. Egasining kodi bilan ko'radi va yangi yozuv kiritadi.
4. Probeg kamaygan yozuv qizil ogohlantirish bilan chiqadi.
5. Xaridor havolasida egasining telefoni va ismi yo'q, davlat raqami maskalangan.
6. Havola bekor qilingandan keyin 410 qaytadi.
7. `confirmed` yozuvni hech qaysi rol (super admin ham) tahrirlay olmaydi — test bilan isbotlangan.
8. `php artisan audit:verify` → OK.
