# AvtoPasport — Demo ssenariysi (hakaton taqdimoti)

TZ §7 qabul mezonlarini jonli ko'rsatish uchun qadam-baqadam yo'riqnoma. Taxminiy vaqt: 10–12 daqiqa.

## 0. Tayyorgarlik (taqdimotdan oldin)

```sh
make fresh          # yoki: php artisan migrate:fresh --seed
```

- Konsolda chiqqan **xaridor havolasini** (`Share link (Cobalt, 7 kun): .../s/...`) nusxalab qo'ying — zaxira sifatida.
- Manzillar standart port bilan yozilgan: `http://localhost:8000`. Port band bo'lsa `.env` da `APP_PORT` va `APP_URL` ni
  birga o'zgartiring (masalan `8770` → `http://localhost:8770`) va quyidagi yo'llarni shu portda oching.
- Hammaning paroli: `password`. Akkauntlar jadvali — [README](../README.md#demo-akkauntlar).
- Bir vaqtda bir nechta rol kerak bo'ladi, shuning uchun **3 ta alohida brauzer oynasi** oching (sessiyalar aralashmasin):

| Oyna | Rol | Kirish |
|---|---|---|
| A (oddiy Chrome) | "Avto Usta Pro": usta `+998900000021`, keyin admin `+998900000020` | `/workshop/login` |
| B (Chrome profil 2 yoki Firefox) | Yangi ega (jonli ro'yxatdan o'tadi) | `/register` |
| C (Incognito) | "Turbo Servis": usta `+998900000011` / admin `+998900000010`, oxirida xaridor | `/workshop/login` |

Telefonda ko'rsatish uchun B oynani mobil o'lchamga (360 px) qo'yish mumkin — ega kabineti mobil-first.

Demo uchun yangi VIN (check digit to'g'ri): **`XWBJF69V6PA700001`**. Probeg va sanalar quyida berilgan — oldindan yozib qo'ying.

---

## 1. Usta egasiz mashina uchun 3 ta tashrif yaratadi, admin tasdiqlaydi

**Oyna A — usta `+998900000021` (Rustam, "Avto Usta Pro")**

1. `/workshop/login` → telefon `+998900000021`, parol `password` → `/workshop/avto-usta-pro`.
2. Chap menyu → **Mashinani topish** → VIN `XWBJF69V6PA700001` → qidirish. Natija: topilmadi.
3. **Yangi pasport yaratish** → Marka `Chevrolet`, Model `Gentra`, Yil `2023`, Rang `Oq` → saqlash.
   Izoh: "Pasport egasiz (unclaimed) holatda yaratiladi".
4. **Tashrif ochish** → wizard: sana, probeg, ishlar (kategoriya, harakat, tavsif) → saqlash → **Tasdiqqa yuborish**.
   Uchta tashrif kiriting (har birini yuborgandan keyin 5-qadamdagi tasdiqni qilsangiz, keyingi probeg tekshiruvi to'g'ri ishlaydi):

| # | Sana | Probeg | Ish |
|---|---|---|---|
| 1 | 05.11.2026 | 71 000 | Motor moyi — almashtirildi |
| 2 | 15.11.2026 | 72 400 | Tormoz — almashtirildi (old kolodkalar) |
| 3 | 27.11.2026 | 73 900 | Diagnostika — tekshirildi |

5. Ko'rsating: usta o'z yozuvini **tasdiqlay olmaydi** (Tasdiqlash tugmasi yo'q).

**Oyna A — chiqib, admin `+998900000020` (Otabek) bilan kiring**

6. **Dashboard**: "tasdiq kutayotganlar" widget'i. **Tashriflar** → har birini ochib **Tasdiqlash**.
7. Tasdiqlangan tashrifni ochib ko'rsating: tahrirlash tugmasi yo'q, faqat **Tuzatish kiritish** (yangi yozuv sifatida).

> Aytiladigan gap: "Tasdiqlangan yozuv o'zgarmaydi. Xato bo'lsa — eski yozuv ko'rinishda qoladi, ustiga tuzatish yozuvi qo'shiladi."

## 2. Egasi ro'yxatdan o'tadi, VIN'ni kiritadi, tarixni ko'radi va claim qiladi

**Oyna B — yangi foydalanuvchi**

1. `/` landing → **Ro'yxatdan o'tish** → ism `Sherzod Aliyev`, telefon `+998901234567`, parol (8+ belgi).
2. `/garage` — bo'sh garaj (onboarding) → **Mashina qo'shish**.
3. VIN `XWBJF69V6PA700001` ni kiritish → "Bu mashinaning tarixi bor" → **O'zimga biriktirish**.
4. Mashina sahifasi: holat `claimed`, statistikalar (tashriflar 3, oxirgi probeg 73 900 km, egalar soni), probeg grafigi, timeline.
5. Istalgan tashrifdagi **TrustBadge** ni bosing — ball nima uchun shundayligi (verified ustaxona, admin tasdiqlagan, egasi tasdiqlamagan, dalil yo'q...).

## 3. Boshqa ustaxona ustasi grant'siz tarixni ko'rmaydi, kod bilan ko'radi va yozuv kiritadi

**Oyna C — usta `+998900000011` (Jasur, "Turbo Servis")**

1. `/workshop/turbo-servis` → **Mashinani topish** → `XWBJF69V6PA700001`.
2. Natija: faqat qisqa ma'lumot (marka, model, yil, rang, holat). Tarix **yo'q** — tugmalar orasida **Ruxsat kodini kiritish** bor.

> Aytiladigan gap: "Mashina egasi bor. Usta tarixni faqat egasi ruxsat bersa ko'radi."

**Oyna B — ega**

3. Mashina sahifasi → **Ustaga ruxsat berish** → **Kod olish** → 6 xonali kod va aylana taymer (kod 10 daqiqa amal qiladi).

**Oyna C — usta**

4. **Ruxsat kodini kiritish** → VIN `XWBJF69V6PA700001` va 6 xonali kod → **Ruxsat olish**.
5. Endi butun tarix ko'rinadi ("Avto Usta Pro" yozuvlari ham). Grant shu ustaxona uchun 24 soat amal qiladi.

## 4. Probeg kamaygan yozuv qizil ogohlantirish bilan chiqadi

**Oyna C — usta `+998900000011`**

1. **Tashrif ochish** → sana `28.11.2026`, probeg **`65 000`** (oldingi 73 900 dan kam), ish: "Shinalar — sozlandi" → **Tasdiqqa yuborish**.
2. Chiqib, admin `+998900000010` (Sardor) bilan kiring → **Tasdiqlash**. Jadval va ko'rish sahifasida **odometer anomaliyasi** qizil badge.

**Oyna B — ega**

3. Mashina sahifasini yangilang: "Anomaliyalar" stat'i 1, grafikda qizil nuqta, tashrif ishonch darajasi qizil (`low`).

> Zaxira: seed'dagi Cobalt (`+998900000030`) ning 11.11.2024 dagi diagnostika yozuvida ham anomaliya bor.

## 5. Xaridor havolasida egasining ismi va telefoni yo'q, davlat raqami maskalangan

**Oyna B — ega**

1. Mashina sahifasi → avval davlat raqamini qo'shing (**Raqam qo'shish** → `01A777AA`) — maskani ko'rsatish uchun.
2. **Xaridorga ulashish** → yorliq `OLX xaridori`, muddat `7 kun` → **Havola yaratish**.
3. QR + havola + **Nusxalash**. To'liq havola faqat shu yerda bir marta ko'rsatiladi (bazada faqat hash).

**Oyna C — Incognito'da yangi tab (mehmon)**

4. Havolani oching: "tekshirilgan hisobot" — umumiy xulosa (ishonch, probeg anomaliyasi ogohlantirishi), grafik, timeline.
5. Ko'rsating: egasining ismi va telefoni **yo'q**, davlat raqami `01 A *** AA`, ish narxlari yo'q, usta ismi qisqartirilgan,
   pastda "Platformada qayd etilgan tarix" ogohlantirishi.

**Oyna B** — havolalar ro'yxatida **ko'rishlar soni** oshganini ko'rsating.

## 6. Havola bekor qilingandan keyin 410 qaytadi

1. **Oyna B** → aktiv havolalar ro'yxati → bekor qilish → "Ha, bekor qilish".
2. **Oyna C** → xaridor sahifasini yangilang → "Havola endi faol emas" sahifasi (HTTP **410**).

## 7. `confirmed` yozuvni hech qaysi rol (super admin ham) tahrirlay olmaydi

**Brauzerda (ixtiyoriy):** super admin `+998900000001` → `/admin` → **Xizmat tashriflari** → tasdiqlangan tashrif: faqat ko'rish, tahrir/o'chirish yo'q.

**Terminalda (isbot):**

```sh
php artisan test --filter=VisitImmutabilityTest     # lokal PHP
# docker'da (APP_ENV=testing shart — usiz CSRF 419; baza SQLite :memory:, dev bazaga tegmaydi):
docker compose exec -e APP_ENV=testing app php artisan test --filter=VisitImmutabilityTest
```

Test super admin nomidan ham tahrir urinishini qiladi va rad etilishini tekshiradi. Postgres'da qo'shimcha himoya —
`service_visits_immutable` trigger'i (DB darajasida).

## 8. `php artisan audit:verify` → OK

```sh
php artisan audit:verify
```

Kutilgan natija: `OK: <N> ta yozuv, zanjir butun`. Demo davomidagi har bir harakat (yaratish, yuborish, tasdiqlash, claim,
grant, havola, bekor qilish) audit jurnaliga yozilgan. `/admin` → **Audit jurnali** da ham ko'rsatish mumkin.

---

## Qo'shimcha (vaqt qolsa)

| Nima | Kim | Qayerda |
|---|---|---|
| Nizo | Cobalt egasi `+998900000030` → 05.10.2026 shinalar tashrifi ochiq nizo bilan; moderator `+998900000002` → `/admin` → Nizolar → hal qilish | `/garage`, `/admin` |
| Egalikni tasdiqlash (texpasport) | Seed'dagi **BYD Song Plus** — "egalik tasdiqlanmagan" namunasi (`pending_verification`). Malika `+998900000031` → `/garage` → BYD → sariq banner **"Egalik tasdiqlanmagan — texpasport suratini yuklang"** → surat (JPG/PNG/WEBP) yoki PDF, ≤ 10 MB → **Moderatorga yuborish** → banner "Hujjat yuborilgan, moderator tekshirmoqda". Moderator `+998900000002` → `/admin` → **Egaliklar** → BYD yozuvi → **Hujjatni ochish** → tasdiqlash. Malika sahifani yangilaydi: mashina "Tasdiqlangan". Hujjatni faqat moderator ko'radi | `/garage`, `/admin` |
| Egalikni topshirish | Malika `+998900000031` `/garage` da Cobalt uchun kutilayotgan taklifni **qabul qiladi** → eski egasining havola va grant'lari bekor bo'ladi | `/garage` |
| QR landing | Mashina sahifasi → mashina QR kodi → `/v/{id}`: faqat marka/model va "egasidan havola so'rang" | mehmon |
| Admin dashboard | Super admin → statistikalar, ochiq nizolar widget'i | `/admin` |

## Ehtiyot choralari

- BYD Song Plus seed'da ataylab **tasdiqlanmagan egalik** bilan turadi (texpasport yuklanmagan) — bu xato emas, yuqoridagi
  "Egalikni tasdiqlash" qadamining boshlang'ich holati. Tarix va barcha amallar tasdiqsiz ham ishlaydi.

- Grant kodi 10 daqiqa amal qiladi — 3-qadamni kod olingandan keyin darhol bajaring; muddati o'tsa, ega yangi kod oladi.
- Kirish 5 ta xato urinishdan keyin 1 daqiqaga bloklanadi; ro'yxatdan o'tish IP uchun 10/soat. Mashq paytida shuni hisobga oling.
- Tashrif sanasi bugundan keyin bo'lishi mumkin emas. 30 kundan eski sana bilan kiritilgan yozuv "kech kiritilgan" deb belgilanadi.
- Har sinovdan keyin `make fresh` bilan toza holatga qayting (xaridor havolasi tokeni har safar yangilanadi).
- Lokal PHP'da `intl` bo'lmasa, ba'zi Filament jadvallari 500 beradi — demoni Docker muhitida o'tkazing.
