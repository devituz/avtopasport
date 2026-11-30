// EGA (garaj) va XARIDOR/MEHMON rollari — haqiqiy brauzerda har tomonlama sinov.
// Ishga tushirish:
//   APP_URL=http://localhost:8770 CDP_PORT=9341 node tests/e2e/roles-owner.mjs
// Faqat ayrim bo‘limlar: ONLY=1,3,7 (bo‘lim raqamlari). Holat (ochilgan akkauntlar, VIN'lar) STATE faylida
// saqlanadi — qayta ishga tushirganda yangi akkaunt ochilmaydi (ro‘yxatdan o‘tish limiti 10/soat).
import fs from 'node:fs';
import path from 'node:path';
import { Browser, BASE, PASSWORD, USERS, sleep } from './lib.mjs';

const SHOTS = process.env.SHOTS_DIR
    || '/private/tmp/claude-501/-Users-shohbozbekturgunov--claude-desktop2-spares-spare-rQ8SIC/211b5256-104f-4c56-ab9d-13986bbbc468/scratchpad/e2e-owner';
const STATE_FILE = process.env.STATE_FILE || path.join(SHOTS, 'state.json');
const ONLY = (process.env.ONLY || '').split(',').filter(Boolean).map(Number);
const on = (n) => ONLY.length === 0 || ONLY.includes(n);

fs.mkdirSync(SHOTS, { recursive: true });
const state = fs.existsSync(STATE_FILE) ? JSON.parse(fs.readFileSync(STATE_FILE, 'utf8')) : {};
const save = () => fs.writeFileSync(STATE_FILE, JSON.stringify(state, null, 2));

const COBALT_VIN = 'XWBJA69V9KA123456';
const GENTRA_VIN = 'XWBJF69V0MA654321';
const NEW_PASSWORD = 'Sinov-parol-2026';

// --- yordamchilar ---------------------------------------------------------------------------
const rnd = (n) => Math.floor(Math.random() * n);
const randomPhone = () => '+99891' + String(1000000 + rnd(8999999));
const VIN_CHARS = 'ABCDEFGHJKLMNPRSTUVWXYZ0123456789';
const TR = { A: 1, B: 2, C: 3, D: 4, E: 5, F: 6, G: 7, H: 8, J: 1, K: 2, L: 3, M: 4, N: 5, P: 7, R: 9, S: 2, T: 3, U: 4, V: 5, W: 6, X: 7, Y: 8, Z: 9 };
const W = [8, 7, 6, 5, 4, 3, 2, 10, 0, 9, 8, 7, 6, 5, 4, 3, 2];
function checkDigit(vin) {
    let s = 0;
    for (let i = 0; i < 17; i++) s += (/\d/.test(vin[i]) ? Number(vin[i]) : TR[vin[i]]) * W[i];
    return s % 11 === 10 ? 'X' : String(s % 11);
}
/** Tasodifiy VIN. valid=true bo‘lsa nazorat belgisi to‘g‘ri, aks holda ataylab noto‘g‘ri. */
function randomVin(valid = true) {
    // Nazorat belgisi faqat Shimoliy Amerika VIN'lariga (1–5) qo‘llanadi — noto‘g‘ri holat uchun '1G' (GM, AQSh).
    let v = valid ? 'JT' : '1G';
    while (v.length < 17) v += VIN_CHARS[rnd(VIN_CHARS.length)];
    const cd = checkDigit(v);
    const ch = valid ? cd : (cd === '5' ? '6' : '5');
    return v.slice(0, 8) + ch + v.slice(9);
}

const b = await new Browser().start();
// Headless tab fokusda emas (document.hasFocus()=false) — busiz motion "exit" animatsiyasi tugamaydi va
// Sheet/Dialog DOM'da qolib ketadi (soxta yiqilishlar). lib.mjs'ga tegmasdan shu yerda yoqamiz.
await b.send('Emulation.setFocusEmulationEnabled', { enabled: true });
try { await b.send('Browser.grantPermissions', { permissions: ['clipboardReadWrite', 'clipboardSanitizedWrite'], origin: BASE }); } catch {}

const shot = (name) => b.screenshot(path.join(SHOTS, name + '.png'));
const J = JSON.stringify;

/** Ko‘rinadigan label matni bo‘yicha input id'sini topadi (ochiq dialog bo‘lsa — uning ichidan). */
async function idOf(label) {
    const id = await b.eval(`(()=>{const scope=[...document.querySelectorAll('[role=dialog]')].pop()||document;const l=[...scope.querySelectorAll('label')].find(l=>l.offsetParent!==null&&l.textContent.trim().startsWith(${J(label)}));return l?l.htmlFor:null})()`);
    if (!id) throw new Error('Label topilmadi: ' + label);
    return id;
}
const sel = (id) => `[id="${id}"]`;
async function fillL(label, value) { await b.fill(sel(await idOf(label)), value); }
async function typePhone(label, phone) { await b.type(sel(await idOf(label)), phone.replace('+998', '')); }
async function valueL(label) { return b.eval(`document.getElementById(${J(await idOf(label))}).value`); }
/** Maydon yonidagi xato matni ('' — xato yo‘q). */
async function errL(label) {
    const id = await idOf(label);
    return b.eval(`(document.getElementById(${J(id + '-error')})?.textContent||'').trim()`);
}
/** Ko‘rinadigan (ochiq dialog ichidagi yoki sahifadagi) submit tugmasini bosadi. */
async function submit() {
    const ok = await b.eval(`(()=>{const scope=[...document.querySelectorAll('[role=dialog]')].pop()||document;const el=[...scope.querySelectorAll('form button[type=submit]')].find(e=>e.offsetParent!==null);if(!el||el.disabled)return el?'disabled':false;el.click();return true})()`);
    if (ok !== true) throw new Error('Submit tugmasi ' + (ok === 'disabled' ? 'o‘chirilgan' : 'topilmadi'));
    await sleep(400);
    await b.waitFor(`![...document.querySelectorAll('form button[type=submit]')].some(e=>e.offsetParent!==null&&/moqda…/.test(e.textContent))`, 20000, 'forma yuborilishi');
    await sleep(600);
}
const dialogOpen = () => b.eval(`!!document.querySelector('[role=dialog]')`);
async function closeDialog() {
    if (await dialogOpen()) { await b.press('Escape'); await sleep(500); }
    if (await dialogOpen()) { await b.eval(`[...document.querySelectorAll('[role=dialog] button[aria-label="Yopish"]')].pop()?.click()`); await sleep(500); }
}
const dialogText = () => b.eval(`([...document.querySelectorAll('[role=dialog]')].pop()?.innerText)||''`);
/** Inertia sahifa props'i (dastlabki HTML `data-page` emas — joriy holat). */
const html = () => b.eval('document.documentElement.innerHTML');
/** fetch orqali xom javob (status, sarlavhalar, matn) — brauzer cookie'lari bilan. */
async function rawFetch(urlPath, init = {}) {
    return b.eval(`(async()=>{const r=await fetch(${J(urlPath)},${J(init)});const t=await r.text();return {status:r.status,robots:r.headers.get('x-robots-tag'),cache:r.headers.get('cache-control'),body:t}})()`);
}
async function healthCheck(name, opts = {}) {
    const p = await b.health(opts);
    b.check('health: ' + name, p.length === 0, p.join('; '));
}
async function uiLogout() {
    // Profil varag‘i orqali haqiqiy "Chiqish".
    await b.eval(`[...document.querySelectorAll('button[aria-haspopup=dialog]')].find(e=>e.offsetParent!==null).click()`);
    await sleep(600);
    await b.clickText('Chiqish', '[role=dialog] button');
    await b.waitFor(`!location.pathname.startsWith('/garage')`, 15000, 'chiqish');
    await sleep(500);
}
/** Ro‘yxatdan o‘tish limiti (IP uchun 10/soat) tugagan bo‘lsa — toast matni (aks holda ''). */
async function throttled() {
    const m = (await b.text()).match(/Juda ko‘p urinish\.[^\n]*/);
    return m ? 'O‘TKAZIB YUBORILDI — limit (10/soat, IP) tugagan, toast: "' + m[0] + '"' : '';
}
async function gotoRegister() { await b.logout(); await b.goto('/register'); await b.waitFor(`!!document.querySelector('input[type=tel]')`, 15000, 'register formasi'); }
async function fillRegister({ name, phone, password, confirm }) {
    if (name !== undefined) await fillL('Ism va familiya', name);
    if (phone !== undefined) await typePhone('Telefon raqami', phone);
    if (password !== undefined) await fillL('Parol', password);
    if (confirm !== undefined) await fillL('Parolni takrorlang', confirm);
}
async function registerAccount(key, name) {
    if (state[key]) return state[key];
    const phone = randomPhone();
    await gotoRegister();
    await fillRegister({ name, phone, password: NEW_PASSWORD, confirm: NEW_PASSWORD });
    await submit();
    await b.waitFor(`location.pathname==='/garage'`, 20000, 'ro‘yxatdan o‘tgach /garage');
    state[key] = { phone, name }; save();
    return state[key];
}
const loginAs = (phone, password = PASSWORD) => b.login('garage', phone, password);
/** Garajdagi mashina sahifasining URL'ini VIN bo‘yicha topadi. */
async function vehicleHref(vin) {
    if (await b.path() !== '/garage') await b.goto('/garage');
    return b.eval(`(()=>{const a=[...document.querySelectorAll('a[href*="/garage/vehicles/"]')].find(a=>a.innerText.includes(${J(vin)}));return a?new URL(a.href).pathname:null})()`);
}
async function addVehicleForm({ vin, brand = 'Toyota', model = 'Corolla', year = '2019', color = 'Oq', plate, engine }) {
    await b.goto('/garage/vehicles/create');
    await b.waitText('Mashina qo‘shish');
    if (vin !== undefined) await fillL('VIN kodi', vin);
    await fillL('Marka', brand); await fillL('Model', model); await fillL('Ishlab chiqarilgan yil', year); await fillL('Rang', color);
    if (plate) await fillL('Davlat raqami', plate);
    if (engine) await fillL('Dvigatel', engine);
}

// =============================================================================================
// 1. RO‘YXATDAN O‘TISH
// =============================================================================================
if (on(1)) {
    console.log('\n# 1. Ro‘yxatdan o‘tish');
    await b.step('1.1 bo‘sh forma → har maydon yonida o‘zbekcha xato', async () => {
        await gotoRegister();
        await submit();
        const lim = await throttled(); if (lim) return lim;
        const e = { name: await errL('Ism va familiya'), phone: await errL('Telefon raqami'), pass: await errL('Parol') };
        await shot('01-register-empty');
        if (!e.name || !e.phone || !e.pass) throw new Error('xato yo‘q: ' + J(e));
        const all = Object.values(e).join(' | ');
        if (/\b(required|field|must|The )\b/i.test(all)) throw new Error('inglizcha xato: ' + all);
        return all;
    });
    await b.step('1.2 band telefon (demo owner) → xato', async () => {
        await gotoRegister();
        await fillRegister({ name: 'Sinov Band', phone: USERS.owner, password: NEW_PASSWORD, confirm: NEW_PASSWORD });
        await submit();
        const lim = await throttled(); if (lim) return lim;
        const e = await errL('Telefon raqami');
        if (!/allaqachon/.test(e)) throw new Error('kutilgan "allaqachon…", keldi: ' + e);
        if (await b.path() !== '/register') throw new Error('sahifa o‘zgardi');
        return e;
    });
    await b.step('1.3 qisqa parol (7 belgi) → xato', async () => {
        await gotoRegister();
        await fillRegister({ name: 'Sinov Qisqa', phone: randomPhone(), password: 'abc1234', confirm: 'abc1234' });
        const live = await errL('Parol');
        await submit();
        const lim = await throttled(); if (lim) return lim;
        const e = await errL('Parol');
        if (await b.path() !== '/register') throw new Error('qisqa parol bilan akkaunt ochildi!');
        if (!e) throw new Error('server xatosi ko‘rinmadi');
        if (/\b(must|characters|The )\b/i.test(e)) throw new Error('inglizcha: ' + e);
        return `jonli: "${live}" · server: "${e}"`;
    });
    await b.step('1.4 parollar mos emas → xato', async () => {
        await gotoRegister();
        await fillRegister({ name: 'Sinov Mos', phone: randomPhone(), password: NEW_PASSWORD, confirm: NEW_PASSWORD + 'x' });
        const live = await errL('Parolni takrorlang');
        if (!/bir xil emas/.test(live)) throw new Error('jonli xato yo‘q: ' + live);
        return live;
    });
    await b.step('1.5 noto‘g‘ri telefon (5 raqam) → xato', async () => {
        await gotoRegister();
        await fillRegister({ name: 'Sinov Tel', phone: '+99890123', password: NEW_PASSWORD, confirm: NEW_PASSWORD });
        await submit();
        const lim = await throttled(); if (lim) return lim;
        const e = await errL('Telefon raqami');
        if (!/noto‘g‘ri|noto‘g‘ri/.test(e)) throw new Error('keldi: ' + e);
        return e;
    });
    await b.step('1.6 telefon niqobi: harflar tashlanadi, to‘liq raqam paste → mamlakat kodi olinadi', async () => {
        await gotoRegister();
        const id = await idOf('Telefon raqami');
        await b.type(sel(id), 'ab90x123-45-67zz');
        const v1 = await valueL('Telefon raqami');
        await b.fill(sel(id), '');
        await b.type(sel(id), '+998 90 765 43 21');
        const v2 = await valueL('Telefon raqami');
        if (v1.replace(/\D/g, '') !== '901234567') throw new Error('harfli kiritish: ' + v1);
        if (v2.replace(/\D/g, '') !== '907654321') throw new Error('to‘liq raqam: ' + v2);
        return `${v1} | ${v2}`;
    });
    await b.step('1.7 to‘g‘ri ro‘yxatdan o‘tish (A) → /garage, xush kelibsiz, bo‘sh garaj', async () => {
        const fresh = !state.A;
        const a = await registerAccount('A', 'Sinov Egasi Birinchi');
        if (!fresh) return 'avvalgi ishga tushirishdan: ' + a.phone;
        const t = await b.text();
        await shot('01-register-success');
        if (!t.includes('Xush kelibsiz')) throw new Error('"Xush kelibsiz" toast yo‘q');
        if (!t.includes('Garajingiz hozircha bo‘sh')) throw new Error('onboarding yo‘q');
        return a.phone;
    });
    await b.step('1.8 ikkinchi akkaunt (B)', async () => (await registerAccount('B', 'Sinov Xaridor Ikkinchi')).phone);
    await b.step('1.9 kirgan holda /register va /login → /garage ga qaytaradi', async () => {
        await loginAs(state.A.phone, NEW_PASSWORD);
        await b.goto('/register'); const p1 = await b.path();
        await b.goto('/login'); const p2 = await b.path();
        if (p1 !== '/garage' || p2 !== '/garage') throw new Error(`${p1} ${p2}`);
    });
}

// =============================================================================================
// 2. KIRISH / CHIQISH
// =============================================================================================
if (on(2)) {
    console.log('\n# 2. Kirish / chiqish');
    await b.step('2.1 noto‘g‘ri parol → o‘zbekcha xato, /login da qoladi', async () => {
        await b.logout(); await b.goto('/login');
        await typePhone('Telefon raqami', state.B?.phone || USERS.buyer);
        await fillL('Parol', 'notogri-parol-1');
        await submit();
        const e = await errL('Telefon raqami');
        await shot('02-login-wrong');
        if (!/noto‘g‘ri/.test(e)) throw new Error('keldi: ' + e);
        if (await b.path() !== '/login') throw new Error('sahifa: ' + await b.path());
        const pw = await valueL('Parol');
        if (pw !== '') throw new Error('parol maydoni tozalanmadi');
        return e;
    });
    await b.step('2.2 bo‘sh forma → xatolar', async () => {
        await b.logout(); await b.goto('/login');
        await submit();
        const e1 = await errL('Telefon raqami'), e2 = await errL('Parol');
        if (!e1 || !e2) throw new Error(J([e1, e2]));
        if (/\b(required|field|The )\b/i.test(e1 + e2)) throw new Error('inglizcha: ' + e1 + e2);
        return e1 + ' | ' + e2;
    });
    await b.step('2.3 mavjud bo‘lmagan raqam → bir xil xabar (raqam borligi oshkor bo‘lmaydi)', async () => {
        await b.logout(); await b.goto('/login');
        await typePhone('Telefon raqami', '+998917770001');
        await fillL('Parol', 'whatever-123');
        await submit();
        const e = await errL('Telefon raqami');
        if (e !== "Telefon raqami yoki parol noto‘g‘ri.") throw new Error(e);
    });
    await b.step('2.4 "Parolni ko‘rsatish" tugmasi', async () => {
        await b.logout(); await b.goto('/login');
        await fillL('Parol', 'abc');
        const id = await idOf('Parol');
        await b.eval(`document.querySelector('button[aria-label="Parolni ko‘rsatish"]').click()`);
        await sleep(200);
        const t = await b.eval(`document.getElementById(${J(id)}).type`);
        if (t !== 'text') throw new Error('type=' + t);
    });
    for (const remember of [true, false]) {
        await b.step(`2.5 kirish, "meni eslab qol"=${remember} → remember cookie ${remember ? 'bor' : 'yo‘q'}`, async () => {
            await b.logout(); await b.goto('/login');
            await typePhone('Telefon raqami', USERS.owner);
            await fillL('Parol', PASSWORD);
            const checked = await b.eval(`document.querySelector('input[type=checkbox]').checked`);
            if (checked !== remember) { await b.eval(`document.querySelector('input[type=checkbox]').click()`); await sleep(200); }
            await submit();
            await b.waitFor(`location.pathname==='/garage'`, 15000, '/garage');
            const { cookies } = await b.send('Network.getCookies', { urls: [BASE] });
            const rem = cookies.find((c) => c.name.startsWith('remember_web'));
            if (!!rem !== remember) throw new Error('remember cookie: ' + (rem ? 'bor' : 'yo‘q'));
            const sess = cookies.find((c) => /session/.test(c.name));
            if (sess && !sess.httpOnly) throw new Error('sessiya cookie httpOnly emas');
            return rem ? `expires ${new Date(rem.expires * 1000).toISOString().slice(0, 10)}` : '';
        });
    }
    await b.step('2.6 chiqish (profil → Chiqish) → bosh sahifa; /garage → /login', async () => {
        await uiLogout();
        const p = await b.path();
        await b.goto('/garage');
        const p2 = await b.path();
        if (p2 !== '/login') throw new Error(`chiqqach /garage → ${p2}`);
        return `chiqqach: ${p}`;
    });
    await b.step('2.7 chiqqach mashina sahifasi va POST ham yopiq', async () => {
        await b.goto('/garage/vehicles/create');
        if (await b.path() !== '/login') throw new Error(await b.path());
    });
    await b.step('2.8 intended: /garage/vehicles/create → login → o‘sha sahifaga qaytadi', async () => {
        await b.logout(); await b.goto('/garage/vehicles/create');
        await typePhone('Telefon raqami', USERS.owner); await fillL('Parol', PASSWORD); await submit();
        await b.waitFor(`location.pathname!=='/login'`, 15000);
        const p = await b.path();
        if (p !== '/garage/vehicles/create') throw new Error(p);
    });
}

// =============================================================================================
// 3. MASHINA QO‘SHISH (A akkaunti)
// =============================================================================================
if (on(3)) {
    console.log('\n# 3. Mashina qo‘shish');
    await registerAccount('A', 'Sinov Egasi Birinchi');
    await registerAccount('B', 'Sinov Xaridor Ikkinchi');
    // POST /garage/vehicles limiti 10/daqiqa (foydalanuvchi bo‘yicha) — salbiy holatlarning bir qismi B nomidan.
    await loginAs(state.B.phone, NEW_PASSWORD);

    await b.step('3.1 bo‘sh forma → majburiy maydon xatolari (o‘zbekcha)', async () => {
        await b.goto('/garage/vehicles/create');
        await submit();
        const e = [await errL('VIN kodi'), await errL('Marka'), await errL('Model'), await errL('Ishlab chiqarilgan yil'), await errL('Rang')];
        await shot('03-create-empty');
        if (e.some((x) => !x)) throw new Error(J(e));
        if (/\b(required|field|The )\b/i.test(e.join(' '))) throw new Error('inglizcha: ' + e.join(' | '));
        return e.join(' | ');
    });
    await b.step('3.2 VIN 16 belgi → xato', async () => {
        await addVehicleForm({ vin: 'JTDBR32E72012345' });
        await submit();
        const e = await errL('VIN kodi');
        if (!/17/.test(e)) throw new Error(e);
        return e;
    });
    await b.step('3.3 VIN ichida I harfi → jonli ogohlantirish + server xatosi', async () => {
        await addVehicleForm({ vin: 'JTDBR32E7#0123456' });
        const live = await b.text();
        if (!live.includes('VIN’da ruxsat etilmagan belgi bor')) throw new Error('jonli ogohlantirish yo‘q');
        await submit();
        // Server javobini kutamiz (darhol o'qilsa xato hali chizilmagan bo'lishi mumkin).
        let e = '';
        for (let i = 0; i < 30 && !/lotin harflari/.test(e); i++) { await sleep(200); e = (await errL('VIN kodi')) || ''; }
        if (!/lotin harflari/.test(e)) throw new Error('server xatosi: "' + e + '"');
        return e;
    });
    await b.step('3.4 band VIN (Cobalt) → "band" xabari, claim tugmasi YO‘Q', async () => {
        await addVehicleForm({ vin: COBALT_VIN });
        await submit();
        await b.waitText('Bu VIN band');
        await shot('03-vin-taken');
        const t = await b.text();
        if (t.includes('O‘zimga biriktirish')) throw new Error('band mashinada claim tugmasi bor!');
        if (/Aziz|900000030|90 000 00 30/.test(await html())) throw new Error('egasining ma\'lumoti oshkor bo‘ldi');
        if (await valueL('Marka') !== 'Toyota') return 'DIQQAT: forma maydonlari tozalanib ketdi';
    });
    await loginAs(state.A.phone, NEW_PASSWORD);
    for (const [n, year, bad] of [['3.5', '1979', true], ['3.6', String(new Date().getFullYear() + 2), true]]) {
        await b.step(`${n} yil ${year} → chegaradan tashqari xato`, async () => {
            await addVehicleForm({ vin: randomVin(), year });
            await submit();
            const e = await errL('Ishlab chiqarilgan yil');
            if (bad && !e) throw new Error('xato yo‘q; path=' + await b.path());
            if (/\b(must|between|The )\b/i.test(e)) throw new Error('inglizcha: ' + e);
            return e;
        });
    }
    await b.step('3.7 noto‘g‘ri davlat raqami (kirill/belgilar) → xato', async () => {
        await addVehicleForm({ vin: randomVin(), plate: 'AB#1' });
        await submit();
        const e = await errL('Davlat raqami');
        if (!e) throw new Error('xato yo‘q; path=' + await b.path());
        return e;
    });
    await b.step('3.8 yangi to‘g‘ri VIN → mashina sahifasi, "Tekshiruvda", texpasport banneri', async () => {
        if (state.V1) return 'avval yaratilgan: ' + state.V1.vin;
        const vin = randomVin(true);
        await addVehicleForm({ vin, brand: 'Toyota', model: 'Corolla', year: '2019', color: 'Kumushrang', plate: '01 a 777 aa', engine: '1.6 benzin' });
        if (!(await b.text()).includes('VIN formati to‘g‘ri')) throw new Error('"VIN formati to‘g‘ri" maslahati yo‘q');
        await submit();
        await b.waitFor(`/\\/garage\\/vehicles\\/[^/]+$/.test(location.pathname)&&!location.pathname.endsWith('/create')`, 15000, 'mashina sahifasi');
        const t = await b.text();
        state.V1 = { vin, path: await b.path() }; save();
        await shot('03-vehicle-created');
        if (!t.includes('Mashina garajingizga qo')) throw new Error('muvaffaqiyat xabari yo‘q');
        if (t.includes('nazorat belgisi mos kelmadi')) throw new Error('to‘g‘ri VIN uchun nazorat belgisi ogohlantirishi chiqdi');
        if (!t.includes('01 A 777 AA')) throw new Error('davlat raqami formatlanmagan/yo‘q');
        if (!t.includes('texpasport suratini yuklang')) throw new Error('texpasport banneri yo‘q');
        return vin;
    });
    await b.step('3.9 kichik harfli VIN → avtomatik UPPER; nazorat belgisi noto‘g‘ri → ogohlantirish bilan saqlanadi', async () => {
        if (state.V2) return 'avval yaratilgan: ' + state.V2.vin;
        const vin = randomVin(false);
        await addVehicleForm({ vin: vin.toLowerCase(), brand: 'Kia', model: 'K5', year: '2022', color: 'Qora' });
        const shown = await valueL('VIN kodi');
        if (shown !== vin) throw new Error(`maydonda: ${shown}`);
        if (!(await b.text()).includes('Nazorat belgisi mos emas')) throw new Error('jonli nazorat belgisi ogohlantirishi yo‘q');
        await submit();
        await b.waitFor(`!location.pathname.endsWith('/create')`, 15000, 'saqlash');
        const t = await b.text();
        state.V2 = { vin, path: await b.path() }; save();
        if (!t.includes(vin)) throw new Error('sahifada UPPER VIN yo‘q');
        if (!t.includes('nazorat belgisi mos kelmadi')) throw new Error('server ogohlantirishi yo‘q');
        return vin;
    });
    await b.step('3.10 o‘zining VIN\'ini qayta qo‘shish → "band"', async () => {
        await addVehicleForm({ vin: state.V1.vin });
        await submit();
        await b.waitText('Bu VIN band');
    });
    await b.step('3.11 egasiz VIN (Gentra) → "tarixi bor" → biriktirish → tarix ko‘rinadi', async () => {
        if (state.gentraClaimed) {
            const href = await vehicleHref(GENTRA_VIN);
            if (!href) throw new Error('Gentra avval biriktirilgan, lekin garajda yo‘q');
            return 'avval biriktirilgan';
        }
        await addVehicleForm({ vin: GENTRA_VIN, brand: 'X', model: 'Y', year: '2020', color: 'Z' });
        await submit();
        await b.waitText('Bu mashinaning tarixi bor');
        await shot('03-vin-unclaimed');
        const t = await b.text();
        if (!/Chevrolet Gentra/.test(t)) throw new Error('mashina kartasi yo‘q');
        await b.clickText('O‘zimga biriktirish');
        await b.waitFor(`/\\/garage\\/vehicles\\/[^/]+$/.test(location.pathname)&&!location.pathname.endsWith('/create')`, 15000, 'claim');
        state.gentraClaimed = true; state.gentra = { path: await b.path() }; save();
        await b.waitText('Xizmat tarixi');
        await sleep(1500);
        const t2 = await b.text();
        await shot('03-gentra-claimed');
        if (!t2.includes('Mashina sizga biriktirildi')) throw new Error('xabar yo‘q');
        const visits = await b.eval(`document.querySelectorAll('article').length`);
        if (visits < 1) throw new Error('tarix ko‘rinmadi (article=0)');
        return `${visits} ta tashrif`;
    });
    await b.step('3.12 garaj ro‘yxati: 3 ta mashina, sog‘lom', async () => {
        await b.goto('/garage');
        const n = await b.eval(`document.querySelectorAll('a[href*="/garage/vehicles/"]:not([href$="/create"])').length`);
        await shot('03-garage-A');
        const p = await b.health(); if (p.length) throw new Error(p.join('; '));
        if (n < 3) throw new Error('mashinalar: ' + n);
        return n + ' ta';
    });
}


/** Sahifadan XSRF bilan JSON so‘rov (UI chetlab o‘tib server himoyasini tekshirish uchun). */
async function api(method, urlPath, body = {}) {
    return b.eval(`(async()=>{const x=decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/)||[])[1]||'');const r=await fetch(${J(urlPath)},{method:${J(method)},headers:{'Content-Type':'application/json','Accept':'application/json','X-Requested-With':'XMLHttpRequest','X-XSRF-TOKEN':x},body:${J(method)}==='GET'?undefined:JSON.stringify(${J(body)})});let t=await r.text();return {status:r.status,body:t.slice(0,50000)}})()`);
}
async function openVehicle(pathname) {
    await b.goto(pathname);
    await b.waitText('Xizmat tarixi');
    await b.waitFor(`!document.querySelector('[aria-busy=true]')`, 15000, 'tarix yuklanishi');
    await sleep(500);
}
const quick = (label) => b.clickText(label, 'button');
const articleCount = () => b.eval(`document.querySelectorAll('article').length`);
/** i-tashrif kartasini ochadi va matnini qaytaradi. */
async function expandVisit(i) {
    await b.eval(`(()=>{const a=document.querySelectorAll('article')[${i}];a.scrollIntoView({block:'center'});const t=a.querySelector('button[aria-expanded]');if(t.getAttribute('aria-expanded')!=='true')t.click()})()`);
    await sleep(700);
    return b.eval(`document.querySelectorAll('article')[${i}].innerText`);
}
const SHARE_LABEL = 'QA sinov xaridori';
const randomToken = (n = 43) => Array.from({ length: n }, () => 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'[rnd(56)]).join('');
async function createShare(label, daysLabel) {
    await quick('Xaridorga ulashish'); await sleep(700);
    if (daysLabel) { await b.clickText(daysLabel, '[role=dialog] label'); }
    if (label) await fillL('Yorliq', label);
    await submit();
    await b.waitFor(`([...document.querySelectorAll('[role=dialog]')].pop()?.innerText||'').includes('Havola tayyor')`, 8000, 'Havola tayyor');
    await sleep(400);
    return b.eval(`[...document.querySelectorAll('[role=dialog]')].pop().querySelector('.select-all').innerText.trim()`);
}
const sharesText = () => b.eval(`document.querySelector('#shares-title').closest('section').innerText.replace(/\\s+/g,' ')`);
const clipboard = () => b.eval(`navigator.clipboard.readText().catch(e=>'ERR '+e.message)`);

// =============================================================================================
// 4. MASHINA SAHIFASI (demo owner, Cobalt — faqat o‘qish)
// =============================================================================================
if (on(4)) {
    console.log('\n# 4. Mashina sahifasi (Cobalt)');
    await loginAs(USERS.owner);
    const cobalt = await vehicleHref(COBALT_VIN);
    state.cobaltPath = cobalt; save();
    await b.step('4.1 garaj kartasi: Cobalt, tasdiqlangan, ogohlantirish satri', async () => {
        const t = await b.text();
        if (!cobalt) throw new Error('Cobalt garajda yo‘q');
        for (const s of ['Chevrolet Cobalt', 'Tasdiqlangan', '01 A 123 BC', 'probeg anomaliyasi']) if (!t.includes(s)) throw new Error('yo‘q: ' + s);
        const p = await b.health(); if (p.length) throw new Error(p.join('; '));
    });
    await openVehicle(cobalt);
    await b.step('4.2 statistika: tashriflar/probeg/egalar/anomaliya garaj va tarix bilan mos', async () => {
        const t = (await b.eval(`document.querySelector('main').innerText`)).replace(/\s+/g, ' ');
        const n = await articleCount();
        const m = t.match(/Tashriflar (\d+) Oxirgi probeg ([\d ]+km) Egalar soni (\d+) Anomaliyalar (\d+)/);
        if (!m) throw new Error('statistika bloki topilmadi');
        if (m[1] !== '6' || m[2] !== '68 400 km' || m[3] !== '1' || m[4] !== '1') throw new Error(m[0]);
        if (n !== 6) throw new Error('timeline kartalari: ' + n);
        return m[0];
    });
    await b.step('4.3 probeg grafigi: 6 nuqta, 1 anomaliya (qizil), tooltip', async () => {
        const g = await b.eval(`(()=>{const w=document.querySelector('[role=img][aria-label^="Probeg grafigi"]');if(!w)return null;const dots=[...w.querySelectorAll('circle')].map(c=>({x:c.getBoundingClientRect().x+c.getBoundingClientRect().width/2,y:c.getBoundingClientRect().y+c.getBoundingClientRect().height/2,fill:c.getAttribute('fill'),r:c.getAttribute('r')}));w.scrollIntoView({block:'center'});return {label:w.getAttribute('aria-label'),dots:dots.length,fills:[...new Set(dots.map(d=>d.fill))]}})()`);
        if (!g) throw new Error('grafik yo‘q');
        if (!/6 ta nuqta/.test(g.label) || !/1 ta anomaliya/.test(g.label)) throw new Error(g.label);
        // anomaliya nuqtasi ustiga sichqoncha
        await sleep(700); // silliq scroll tugashi
        const pt = await b.eval(`(()=>{const w=document.querySelector('[role=img][aria-label^="Probeg grafigi"]');const c=[...w.querySelectorAll('circle')].find(c=>/f43f5e/i.test(c.getAttribute('fill')||'')&&!c.getAttribute('fill-opacity'));if(!c)return {red:false};const r=c.getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2,red:true}})()`);
        if (!pt.red) throw new Error('qizil (anomaliya) nuqta topilmadi; fills=' + g.fills.join(','));
        for (const dx of [-30, -10, -2, 0]) { await b.send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: pt.x + dx, y: pt.y + 8 }); await sleep(120); }
        await sleep(600);
        const tip = await b.eval(`(()=>{const t=document.querySelector('.recharts-tooltip-wrapper');return t&&getComputedStyle(t).visibility!=='hidden'?t.innerText.replace(/\\s+/g,' '):''})()`);
        await shot('04-chart-tooltip');
        await b.send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: 5, y: 5 });
        if (!tip) throw new Error('tooltip chiqmadi');
        if (!/34 100/.test(tip)) throw new Error('tooltip anomaliya nuqtasiniki emas: ' + tip);
        return tip;
    });
    await b.step('4.4 timeline kartalarini ochish: ishlar, narx, usta, tasdiqlagan; yopish', async () => {
        const out = [];
        for (let i = 0; i < 6; i++) {
            const t = await expandVisit(i);
            for (const s of ['BAJARILGAN ISHLAR', 'Usta:', 'Tasdiqlagan:', 'Bajarilgan sana:', 'Kiritilgan sana:']) if (!t.toUpperCase().includes(s.toUpperCase())) throw new Error(`karta ${i}: "${s}" yo‘q`);
            if (/undefined|null|NaN|Invalid Date/.test(t)) throw new Error(`karta ${i}: xom qiymat: ` + t.match(/.{0,30}(undefined|null|NaN|Invalid Date).{0,30}/)[0]);
            out.push((t.match(/Jami\s+([\d\s]+so‘m)/) || [])[1] || '—');
        }
        await shot('04-timeline-open');
        await b.eval(`document.querySelectorAll('article')[0].querySelector('button[aria-expanded]').click()`); await sleep(500);
        const closed = await b.eval(`document.querySelectorAll('article')[0].querySelector('button[aria-expanded]').getAttribute('aria-expanded')`);
        if (closed !== 'false') throw new Error('karta yopilmadi');
        return 'jami: ' + out.join(' | ');
    });
    await b.step('4.5 "Jami" = ko‘rsatilgan ish narxlari yig‘indisi (har kartada)', async () => {
        const bad = [];
        for (let i = 0; i < 6; i++) {
            const t = await expandVisit(i);
            const body = t.slice(t.toUpperCase().indexOf('BAJARILGAN ISHLAR'));
            const jamiM = body.match(/Jami\s+([\d\s]+)so‘m/);
            if (!jamiM) continue;
            const before = body.slice(0, body.indexOf('Jami'));
            const prices = before.split('\n').map((l) => l.trim()).filter((l) => /^(=\s*)?[\d ]+so‘m$/.test(l)).map((l) => Number(l.replace(/\D/g, '')));
            const sum = prices.reduce((a, c) => a + c, 0), jami = Number(jamiM[1].replace(/\s/g, ''));
            if (sum !== jami) bad.push(`karta ${i}: satrlar ${prices.join('+')}=${sum}, Jami=${jami}`);
        }
        if (bad.length) throw new Error(bad.join(' ; '));
    });
    await b.step('4.6 TrustBadge popover: omillar ro‘yxati, Escape yopadi', async () => {
        await b.eval(`(()=>{const x=document.querySelectorAll('article')[2].querySelector('button[aria-label*="Tafsilotlar"]');x.scrollIntoView({block:'center'});x.click()})()`);
        await sleep(600);
        const p = await b.eval(`(()=>{const d=document.querySelector('[aria-label="Ishonch bali tafsilotlari"]');if(!d)return null;const r=d.getBoundingClientRect();return {t:d.innerText,x:r.x,right:r.right,top:r.top,bottom:r.bottom,vw:innerWidth}})()`);
        await shot('04-trust-popover');
        if (!p) throw new Error('popover ochilmadi');
        if (p.x < 0 || p.right > p.vw) throw new Error('popover ekrandan chiqib ketgan');
        if (!/anomali/i.test(p.t)) throw new Error('anomaliya omili yo‘q: ' + p.t.replace(/\s+/g, ' ').slice(0, 200));
        await b.press('Escape');
        if (await b.eval(`!!document.querySelector('[aria-label="Ishonch bali tafsilotlari"]')`)) throw new Error('Escape yopmadi');
        return p.t.replace(/\s+/g, ' ').slice(0, 260);
    });
    await b.step('4.7 dalil: chek havolasi egasiga ochiladi (200, rasm), mehmonga yopiq', async () => {
        for (let i = 0; i < 6; i++) await expandVisit(i);
        const info = await b.eval(`(()=>{const bs=[...document.querySelectorAll('article button:has(img[loading="lazy"])')];return {photos:bs.length,missing:document.querySelectorAll('article [aria-label$="(mavjud emas)"]').length,docs:[...document.querySelectorAll('article a[href*="/evidence/"]')].map(a=>new URL(a.href).pathname+new URL(a.href).search)}})()`);
        if (!info.docs.length && !info.photos) throw new Error('hech qanday dalil yo‘q');
        state.evidenceUrl = info.docs[0] || null; save();
        if (info.docs[0]) {
            const r = await b.eval(`(async()=>{const r=await fetch(${J(info.docs[0])});const bl=await r.blob();return {status:r.status,type:r.headers.get('content-type'),size:bl.size,cd:r.headers.get('content-disposition'),nosniff:r.headers.get('x-content-type-options')}})()`);
            if (r.status !== 200 || !/^image\//.test(r.type) || r.size < 50) throw new Error(J(r));
            return `surat=${info.photos}, chek=${info.docs.length}: ${J(r)}`;
        }
        return `surat=${info.photos}`;
    });
    await b.step('4.7b dalil SURATI lightbox (demo ma\'lumotda type=photo dalil bo‘lsa)', async () => {
        const n = await b.eval(`document.querySelectorAll('article button:has(img[loading="lazy"])').length`);
        if (!n) return 'O‘TKAZIB YUBORILDI: demo seed\'da surat (photo) turidagi dalil yo‘q — lightbox sinalmadi';
        await b.eval(`(()=>{const x=document.querySelector('article button:has(img[loading="lazy"])');x.scrollIntoView({block:'center'});x.click()})()`);
        await sleep(900);
        const lb = await b.eval(`(()=>{const d=document.querySelector('[aria-label="Dalil surati"]');if(!d)return null;const i=d.querySelector('img');return {ok:i&&i.complete&&i.naturalWidth>0,w:i?.naturalWidth}})()`);
        await shot('04-lightbox');
        if (!lb || !lb.ok) throw new Error('lightbox: ' + J(lb));
        await b.press('Escape'); await sleep(500);
        if (await b.eval(`!!document.querySelector('[aria-label="Dalil surati"]')`)) throw new Error('Escape lightbox\'ni yopmadi');
    });
    await b.step('4.8 VIN nusxalash → toast + clipboard', async () => {
        await b.eval(`(()=>{const x=document.querySelector('button[aria-label^="VIN "]');x.scrollIntoView({block:'center'});x.click()})()`);
        await b.waitText('VIN nusxalandi', 5000);
        const c = await clipboard();
        if (c !== COBALT_VIN) throw new Error('clipboard: ' + c);
    });
    await b.step('4.9 Mashina QR kodi: QR chizilgan, havola /v/{id}; mehmonga faqat marka/model', async () => {
        await quick('Mashina QR kodi');
        await sleep(700);
        const q = await b.eval(`(()=>{const d=[...document.querySelectorAll('[role=dialog]')].pop();if(!d)return null;const g=d.querySelector('svg[role=img], canvas');return {t:d.innerText,qr:!!g,w:g?.getBoundingClientRect().width}})()`);
        await shot('04-qr-sheet');
        if (!q || !q.qr || q.w < 150) throw new Error('QR yo‘q: ' + J(q));
        await b.clickText('Nusxalash', '[role=dialog] button');
        const url = await clipboard();
        if (!/\/v\/[0-9A-Z]{20,}$/.test(url)) throw new Error('clipboard: ' + url);
        await closeDialog();
        state.cobaltQr = new URL(url).pathname; save();
        return url;
    });
    await b.step('4.10 Cobalt\'da noto‘g‘ri davlat raqami → xato, o‘zgarmaydi', async () => {
        await b.eval(`document.querySelector('button[aria-label="Davlat raqamini o‘zgartirish"]').click()`);
        await sleep(600);
        const dt = await dialogText();
        if (!dt.includes('Joriy raqam') || !dt.includes('01 A 123 BC')) throw new Error('joriy raqam ko‘rinmadi');
        await fillL('Yangi raqam', '!!');
        await submit();
        const e = await errL('Yangi raqam');
        await shot('04-plate-invalid');
        if (!e || /\b(required|The )\b/i.test(e)) throw new Error('xato: ' + e);
        await closeDialog();
        if (!(await b.text()).includes('01 A 123 BC')) throw new Error('raqam o‘zgarib ketdi');
        return e;
    });
    await b.step('4.11 ochiq nizoli yozuvda "tasdiqlash/e\'tiroz" tugmalari yo‘q; nizo matni egasiga ko‘rinadi', async () => {
        const t = await expandVisit(0);
        if (!t.includes('Ochiq nizo')) throw new Error('"Ochiq nizo" belgisi yo‘q');
        if (t.includes('Hammasi to‘g‘ri') || t.includes('E‘tiroz bildirish')) throw new Error('nizodagi yozuvda amal tugmasi bor');
        if (!t.includes('Hisobda 4 ta yangi shina')) throw new Error('nizo matni yo‘q');
    });
    await healthCheck('Cobalt sahifasi');
}

// =============================================================================================
// 4b. DAVLAT RAQAMI (A, o‘z mashinasi V1)
// =============================================================================================
if (on(4)) {
    console.log('\n# 4b. Davlat raqamini o‘zgartirish (A, V1)');
    await loginAs(state.A.phone, NEW_PASSWORD);
    await openVehicle(state.V1.path);
    const openPlate = async () => { await b.eval(`document.querySelector('button[aria-label="Davlat raqamini o‘zgartirish"]').click()`); await sleep(600); };
    await b.step('4b.1 noto‘g‘ri format (3 belgi) → xato', async () => {
        await openPlate(); await fillL('Yangi raqam', 'A1B'); await submit();
        const e = await errL('Yangi raqam'); await closeDialog();
        if (!/noto‘g‘ri/.test(e)) throw new Error(e);
        return e;
    });
    await b.step('4b.2 to‘g‘ri raqam (kichik harf, bo‘shliqlar) → yangilanadi, eski raqam tarixda chizilgan', async () => {
        const plate = '30 ' + 'abcdefgh'[rnd(8)] + ' ' + String(100 + rnd(899)) + ' xy';
        const want = plate.toUpperCase();
        await openPlate(); await fillL('Yangi raqam', plate); await submit();
        await b.waitText('Davlat raqami yangilandi', 8000);
        await sleep(600);
        if (await dialogOpen()) throw new Error('varaq yopilmadi');
        const r = await b.eval(`(()=>{const s=document.querySelector('#plates-title').closest('section');return {t:s.innerText.replace(/\\s+/g,' '),struck:[...s.querySelectorAll('.line-through')].map(e=>e.innerText.trim())}})()`);
        await shot('04b-plate-history');
        if (!r.t.includes(want)) throw new Error('tarixda yangi raqam yo‘q: ' + r.t);
        if (r.struck.length < 1) throw new Error('eski raqam chizilmagan');
        if (!/hozir/.test(r.t)) throw new Error('"hozir" yo‘q');
        state.V1.plate = want; save();
        return r.t;
    });
    await b.step('4b.3 xuddi shu raqamni qayta kiritish → dublikat tarix yozuvi yaratilmaydi', async () => {
        const before = await b.eval(`document.querySelector('#plates-title').closest('section').querySelectorAll('.font-mono').length`);
        await openPlate(); await fillL('Yangi raqam', state.V1.plate); await submit(); await sleep(800);
        const dt = (await dialogOpen()) ? await dialogText() : '';
        await closeDialog();
        const after = await b.eval(`document.querySelector('#plates-title').closest('section').querySelectorAll('.font-mono').length`);
        if (after !== before) throw new Error(`tarix satrlari ${before} → ${after} (bir xil raqam uchun yangi yozuv)`);
        return dt ? 'xabar: ' + dt.replace(/\s+/g, ' ').slice(-90) : 'jim qabul qilindi, tarix o‘zgarmadi';
    });
    await b.step('4b.4 boshqa mashinaning AKTIV raqamini olish rad etilishi kerak (raqam egallash)', async () => {
        // Demo ma'lumotga tegmaslik uchun "jabrlanuvchi" — A ning o‘zi biriktirgan Gentra; unga noyob raqam beramiz.
        const victim = '40Z' + String(100 + rnd(899)) + 'QA';
        const gentra = state.gentra?.path || await vehicleHref(GENTRA_VIN);
        await openVehicle(gentra);
        await openPlate(); await fillL('Yangi raqam', victim); await submit(); await sleep(800); await closeDialog();
        await openVehicle(state.V1.path);
        await openPlate(); await fillL('Yangi raqam', victim); await submit(); await sleep(1000);
        const e = (await dialogOpen()) ? await errL('Yangi raqam').catch(() => '') : '';
        await closeDialog();
        const hero = await b.eval(`document.querySelector('button[aria-label="Davlat raqamini o‘zgartirish"]').innerText.replace(/\\s/g,'')`);
        if (hero !== victim) return 'rad etildi: ' + e;
        // Oqibat: usta shu raqam bo‘yicha qidirsa qaysi mashina chiqadi?
        let found = '';
        try {
            await b.login('workshop', USERS.proMechanic);
            await b.goto(`/workshop/avto-usta-pro/find-vehicle?q=${victim}`); await sleep(1500);
            found = (await b.eval(`document.querySelector('main').innerText`)).replace(/\s+/g, ' ');
            await shot('04b-plate-hijack-search');
        } catch (err) { found = 'qidiruvni tekshirib bo‘lmadi: ' + err.message; }
        await loginAs(state.A.phone, NEW_PASSWORD); await openVehicle(state.V1.path);
        await openPlate(); await fillL('Yangi raqam', state.V1.plate); await submit(); await sleep(800); await closeDialog(); // qaytarish
        const who = /Toyota Corolla/.test(found) ? 'Toyota Corolla (raqamni EGALLAGAN mashina)' : /Gentra/.test(found) ? 'Chevrolet Gentra (asl)' : found.slice(0, 120);
        throw new Error(`ikki mashinada bir vaqtda bir xil aktiv raqam (${victim}) qabul qilindi; usta shu raqamni qidirganda chiqadi: ${who}`);
    });
}

// =============================================================================================
// 5. YOZUVNI TASDIQLASH / E'TIROZ
// Demo seed'dagi barcha tashriflar 30 kundan oldin tasdiqlangan → e'tiroz tugmasi hech birida yo‘q.
// Shuning uchun yangi tashrif haqiqiy yo‘l bilan yaratiladi: usta (Avto Usta Pro) egasiz pasport ochadi,
// surat bilan tashrif kiritadi, ustaxona admini tasdiqlaydi, so‘ng A mashinani o‘ziga biriktiradi.
// =============================================================================================
const WS = '/workshop/avto-usta-pro';
const fiModal = `[...document.querySelectorAll('.fi-modal-window')].filter(m=>m.offsetParent!==null).pop()`;
async function fiConfirm() {
    await b.waitFor(`!!(${fiModal})`, 8000, 'Filament tasdiq oynasi');
    await sleep(400);
    await b.eval(`(()=>{const m=${fiModal};const x=m.querySelector('button[type=submit]')||[...m.querySelectorAll('.fi-modal-footer button')][0];x.click()})()`);
    await sleep(2000);
}
async function seedFreshVisit() {
    if (state.D?.confirmed) return;
    state.D = state.D || { vin: randomVin(true) }; save();
    const vin = state.D.vin;
    if (!state.D.visitPath) {
        await b.login('workshop', USERS.proMechanic);
        await b.goto(`${WS}/find-vehicle?q=${vin}`); await sleep(1200);
        if ((await b.text()).includes('Yangi pasport yaratish')) {
            await b.clickText('Yangi pasport yaratish'); await sleep(1500);
            for (const [f, v] of [['brand', 'Hyundai'], ['model', 'Elantra'], ['year', '2021'], ['color', 'Kulrang'], ['plate', '50Q' + String(100 + rnd(899)) + 'QA']]) await b.fill(`[id="mountedActionSchema0.${f}"]`, v);
            await b.eval(`(${fiModal}).querySelector('button[type=submit]').click()`);
            await b.waitFor(`[...document.querySelectorAll('main a')].some(a=>a.innerText.includes('Tashrif ochish'))`, 10000, 'pasport yaratilishi');
        }
        const href = await b.eval(`[...document.querySelectorAll('main a')].find(a=>a.innerText.includes('Tashrif ochish'))?.href`);
        if (!href) throw new Error('"Tashrif ochish" havolasi yo‘q');
        await b.goto(href); await sleep(1500);
        await b.fill('main input[id$="odometer_km"]', '41200');
        await b.clickText('Keyingi', 'main button'); await sleep(1500);
        const pick = async (suffix, text) => {
            await b.eval(`document.querySelector('main button[id$=".${suffix}"]').click()`); await sleep(700);
            const ok = await b.eval(`(()=>{const o=[...document.querySelectorAll('[role=option]')].find(o=>o.offsetParent!==null&&o.innerText.trim().startsWith(${J(text)}));if(!o)return false;o.click();return true})()`);
            if (!ok) throw new Error('variant topilmadi: ' + text);
            await sleep(700);
        };
        await pick('category', 'Motor moyi'); await pick('action', 'Almashtirildi');
        await b.fill('main input[id$=".description"]', 'QA: motor moyi almashtirildi');
        await b.fill('main input[id$=".part_name"]', 'Moy 5W-30');
        await b.fill('main input[id$=".part_number"]', 'QA-PN-777');
        await b.fill('main input[id$=".quantity"]', '2');
        await b.fill('main input[id$=".price"]', '150000');
        await sleep(500);
        await b.clickText('Keyingi', 'main button'); await sleep(1500);
        await b.attachImage('main input.filepond--browser', 'dalil-surat.jpg', 'QA DALIL SURATI');
        await b.waitFor(`!!document.querySelector('main .filepond--item[data-filepond-item-state="processing-complete"]')`, 20000, 'surat yuklanishi');
        await sleep(500);
        await b.clickText('Yaratish', 'main button');
        await b.waitFor(`/\\/visits\\/[^/]+$/.test(location.pathname)&&!location.pathname.endsWith('/create')`, 15000, 'tashrif saqlanishi');
        await sleep(1000);
        state.D.visitPath = await b.path(); save();
        await b.clickText('Tasdiqqa yuborish'); await fiConfirm();
        state.D.submitted = true; save();
    }
    await b.login('workshop', USERS.proAdmin);
    await b.goto(state.D.visitPath); await sleep(1200);
    await b.clickText('Tasdiqlash'); await fiConfirm();
    await b.goto(state.D.visitPath); await sleep(800);
    if (!/Tasdiqlangan/.test(await b.text())) throw new Error('tashrif tasdiqlanmadi');
    state.D.confirmed = true; save();
}
if (on(5)) {
    console.log('\n# 5. Tasdiqlash va e\'tiroz (yangi tashrif: usta → admin → ega)');
    await b.step('5.0 tayyorlov: usta egasiz pasport + suratli tashrif yaratadi, admin tasdiqlaydi', async () => { await seedFreshVisit(); return state.D.vin; });
    await loginAs(state.A.phone, NEW_PASSWORD);
    await b.step('5.0b A yangi tasdiqlangan tashrifli mashinani o‘ziga biriktiradi', async () => {
        if (state.D.path) return 'avval biriktirilgan';
        await b.goto('/garage/vehicles/create'); await b.waitText('Mashina qo‘shish');
        await fillL('VIN kodi', state.D.vin); await fillL('Marka', 'x'); await fillL('Model', 'x'); await fillL('Ishlab chiqarilgan yil', '2021'); await fillL('Rang', 'x');
        await submit();
        await b.waitText('Bu mashinaning tarixi bor');
        await b.clickText('O‘zimga biriktirish');
        await b.waitFor(`/\\/garage\\/vehicles\\/[^/]+$/.test(location.pathname)&&!location.pathname.endsWith('/create')`, 15000, 'claim');
        state.D.path = await b.path(); save();
    });
    await openVehicle(state.D.path);
    let card = await expandVisit(0);
    await shot('05-fresh-visit');
    const score = () => b.eval(`Number((document.querySelectorAll('article')[0].querySelector('button[aria-label*="Tafsilotlar"]').getAttribute('aria-label').match(/(\\d+) ball/)||[])[1])`);
    await b.step('5.1 yangi yozuv egasiga to‘liq ko‘rinadi: narx × soni, qism raqami, surat', async () => {
        for (const k of ['QA: motor moyi almashtirildi', 'QA-PN-777', ...(state.ack2Done ? [] : ['Hammasi to‘g‘ri']), ...(state.disputeDone ? [] : ['E‘tiroz bildirish'])]) if (!card.includes(k)) throw new Error('yo‘q: ' + k);
        const rows = card.split('\n').map((l) => l.trim()).filter((l) => /^(=\s*)?[\d ]+so‘m$/.test(l));
        return `narx satrlari: ${rows.join(' | ')} (soni=2, birlik narxi=150 000)`;
    });
    await b.step('5.2 dalil SURATI: thumbnail yuklangan, lightbox ochiladi, Escape yopadi', async () => {
        const info = await b.eval(`(()=>{const bs=[...document.querySelectorAll('article button:has(img[loading="lazy"])')];const imgs=bs.map(x=>x.querySelector('img')).filter(Boolean);return {n:bs.length,broken:imgs.filter(i=>!(i.complete&&i.naturalWidth>0)).length}})()`);
        if (!info.n) throw new Error('surat tugmasi yo‘q');
        if (info.broken) throw new Error('thumbnail yuklanmagan');
        await b.eval(`(()=>{const x=document.querySelector('article button:has(img[loading="lazy"])');x.scrollIntoView({block:'center'});x.click()})()`);
        await sleep(1000);
        const lb = await b.eval(`(()=>{const d=document.querySelector('[aria-label="Dalil surati"]');if(!d)return null;const i=d.querySelector('img');return {ok:!!i&&i.complete&&i.naturalWidth>0,w:i?.naturalWidth}})()`);
        await shot('05-lightbox');
        if (!lb || !lb.ok) throw new Error('lightbox: ' + J(lb));
        await b.press('Escape'); await sleep(600);
        if (await b.eval(`!!document.querySelector('[aria-label="Dalil surati"]')`)) throw new Error('Escape yopmadi');
        return lb.w + 'px';
    });
    await b.step('5.3 e\'tiroz: qisqa sabab → tugma o‘chiq + hisoblagich; server ham rad etadi (o‘zbekcha)', async () => {
        if (state.disputeDone) return 'avval bajarilgan';
        await b.eval(`[...document.querySelectorAll('article')[0].querySelectorAll('button')].find(x=>x.innerText.includes('E‘tiroz bildirish')).click()`);
        await sleep(700);
        await b.fill('#dispute-reason', 'qisqa');
        const d = await b.eval(`(()=>{const dlg=[...document.querySelectorAll('[role=dialog]')].pop();const btn=dlg.querySelector('button[type=submit]');return {disabled:btn.disabled,t:dlg.innerText}})()`);
        await shot('05-dispute-short');
        if (!d.disabled) throw new Error('5 belgi bilan tugma faol');
        if (!d.t.includes('kamida 10 belgi (5)')) throw new Error('hisoblagich yo‘q');
        const ids = await b.eval(`(async()=>{const r=await fetch(location.pathname,{headers:{'X-Inertia':'true','X-Inertia-Version':(()=>{const e=document.querySelector('[data-page]');try{return (e?.tagName==='SCRIPT'?JSON.parse(e.textContent):JSON.parse(e?.dataset.page||'{}')).version||''}catch{return ''}})(),'X-Inertia-Partial-Component':'Garage/VehicleShow','X-Inertia-Partial-Data':'visits','X-Requested-With':'XMLHttpRequest'}});const j=await r.json().catch(()=>null);return j?.props?.visits?.map(v=>v.public_id)||[]})()`);
        state.D.visitId = ids[0]; save();
        if (!ids[0]) return 'UI tekshirildi; tashrif id olinmadi — server tekshiruvi o‘tkazib yuborildi';
        const r = await api('POST', `/garage/visits/${ids[0]}/dispute`, { reason: 'qisqa' });
        const r2 = await api('POST', `/garage/visits/${ids[0]}/dispute`, { reason: '          ' });
        if (r.status !== 422 || r2.status !== 422) throw new Error(`server: ${r.status}/${r2.status}`);
        if (/\b(must be|The |characters)\b/.test(r.body)) throw new Error('inglizcha: ' + r.body);
        return r.body.slice(0, 110);
    });
    await b.step('5.4 "Hammasi to‘g‘ri" → "Egasi tasdiqlagan", ball oshadi, tugma yo‘qoladi', async () => {
        if (state.ack2Done) return 'avval bajarilgan';
        await closeDialog();
        const s0 = await score();
        await b.eval(`[...document.querySelectorAll('article')[0].querySelectorAll('button')].find(x=>x.innerText.includes('Hammasi to‘g‘ri')).click()`);
        await b.waitText('Yozuv siz tomondan tasdiqlandi', 8000); await sleep(800);
        const t = await b.eval(`document.querySelectorAll('article')[0].innerText`);
        const s1 = await score();
        state.ack2Done = true; save();
        if (!t.includes('Egasi tasdiqlagan')) throw new Error('belgi yo‘q');
        if (t.includes('Hammasi to‘g‘ri')) throw new Error('tugma qoldi');
        if (!(s1 > s0)) throw new Error(`ball oshmadi: ${s0} → ${s1}`);
        return `ball ${s0} → ${s1}`;
    });
    await b.step('5.5 e\'tiroz: to‘g‘ri sabab → "Ochiq nizo", ball qizil, garajda ogohlantirish', async () => {
        if (state.disputeDone) return 'avval bajarilgan';
        await closeDialog();
        card = await expandVisit(0);
        if (!card.includes('E‘tiroz bildirish')) throw new Error('tasdiqlagandan keyin e\'tiroz tugmasi yo‘qoldi');
        await b.eval(`[...document.querySelectorAll('article')[0].querySelectorAll('button')].find(x=>x.innerText.includes('E‘tiroz bildirish')).click()`);
        await sleep(700);
        await b.fill('#dispute-reason', 'QA sinovi: bu tashrifdagi moy miqdori noto‘g‘ri yozilgan deb hisoblayman.');
        await submit();
        await b.waitText('E\'tiroz qabul qilindi', 8000); await sleep(900);
        state.disputeDone = true; save();
        if (await dialogOpen()) throw new Error('oyna yopilmadi');
        const t = await expandVisit(0);
        await shot('05-dispute-done');
        if (!t.includes('Ochiq nizo')) throw new Error('"Ochiq nizo" yo‘q');
        if (t.includes('E‘tiroz bildirish')) throw new Error('tugma qoldi (ikkinchi nizo ochish mumkin)');
        if (!t.includes('QA sinovi')) throw new Error('o‘z nizo matni ko‘rinmadi');
        if (!/Past ishonch/.test(t)) throw new Error('ochiq nizoda ishonch "past" bo‘lmadi');
        await b.goto('/garage');
        if (!/e[‘'ʻ]tirozdagi yozuv/.test(await b.text())) throw new Error('garaj kartasida ogohlantirish yo‘q');
    });
    await b.step('5.6 ikkinchi e\'tiroz (server) → rad etiladi', async () => {
        if (!state.D.visitId) return 'id yo‘q';
        const r = await api('POST', `/garage/visits/${state.D.visitId}/dispute`, { reason: 'ikkinchi marta e\'tiroz bildirib ko‘rish' });
        if (![403, 422].includes(r.status)) throw new Error('status ' + r.status);
        return r.status + ' ' + r.body.slice(0, 90);
    });
    await b.step('5.7 muddati o‘tgan (30 kundan eski) yozuvda e\'tiroz tugmasi yo‘q, lekin tasdiqlash bor (Gentra)', async () => {
        const gentra = state.gentra?.path || await vehicleHref(GENTRA_VIN);
        await openVehicle(gentra);
        const n = await articleCount();
        let ack = 0, disp = 0;
        for (let i = 0; i < n; i++) { const t = await expandVisit(i); if (t.includes('Hammasi to‘g‘ri')) ack++; if (t.includes('E‘tiroz bildirish')) disp++; }
        if (disp) throw new Error('eski yozuvda e\'tiroz tugmasi bor');
        if (!state.ackDone && ack) {
            await b.eval(`[...document.querySelectorAll('article button')].find(x=>x.innerText.includes('Hammasi to‘g‘ri')).click()`);
            await b.waitText('Yozuv siz tomondan tasdiqlandi', 8000); state.ackDone = true; save();
        }
        return `${n} ta yozuv, tasdiqlash tugmasi: ${ack}, e'tiroz: ${disp}`;
    });
    await b.step('5.8 boshqa odamning yozuvini tasdiqlash/e\'tiroz (server) → 403', async () => {
        await loginAs(USERS.owner);
        await b.goto(state.cobaltPath || await vehicleHref(COBALT_VIN)); await sleep(2000);
        // Tashrif ID'lari bazadan (Inertia qisman so'rovi versiya almashsa 409 qaytarib, bo'sh natija berardi).
        const { execFileSync } = await import('node:child_process');
        const ids = execFileSync('docker', ['exec', 'avtopasport-postgres-1', 'sh', '-c', `psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -At -c "select v.public_id from service_visits v join vehicles c on c.id=v.vehicle_id where c.vin='${COBALT_VIN}' and v.status in ('confirmed','disputed') order by v.visit_date desc, v.id desc"`], { encoding: 'utf8', timeout: 15000 }).trim().split('\n').filter(Boolean);
        if (!ids.length) throw new Error('tashrif id\'larini olib bo‘lmadi');
        await loginAs(state.A.phone, NEW_PASSWORD);
        const r1 = await api('POST', `/garage/visits/${ids[3]}/acknowledge`);
        const r2 = await api('POST', `/garage/visits/${ids[3]}/dispute`, { reason: 'begona odam e\'tirozi — o‘tmasligi kerak' });
        if (r1.status !== 403 || r2.status !== 403) throw new Error(`ack ${r1.status}, dispute ${r2.status}`);
        return `ack ${r1.status}, dispute ${r2.status}`;
    });
    await b.step('5.9 xaridor ko‘rinishi: nizo matni, narx va qism raqami yo‘q; surat imzolangan havola bilan', async () => {
        await openVehicle(state.D.path);
        const url = await createShare('QA nizo tekshiruvi', '1 kun');
        await closeDialog();
        await b.logout();
        await b.goto(url); await b.waitText('Probeg dinamikasi'); await sleep(800);
        await expandVisit(0);
        const t = await b.text(), h = await html();
        await shot('05-public-disputed');
        const leaks = ['QA sinovi', 'QA-PN-777', '150000', '300000', '150 000', state.A.phone.slice(1), 'Sinov Egasi'].filter((k) => h.includes(k));
        const img = await b.eval(`(()=>{const i=document.querySelector('article img');return i?{ok:i.complete&&i.naturalWidth>0,signed:/signature=/.test(i.src)}:null})()`);
        await loginAs(state.A.phone, NEW_PASSWORD); await openVehicle(state.D.path);
        await b.eval(`document.querySelector('#shares-title').closest('section').querySelector('button[aria-label*="QA nizo tekshiruvi"]').click()`); await sleep(600);
        await b.clickText('Ha, bekor qilish', '[role=dialog] button'); await sleep(1200);
        if (leaks.length) throw new Error('OSHKOR: ' + leaks.join(', '));
        if (!/nizo/i.test(t)) throw new Error('xaridorga ochiq nizo belgisi ko‘rinmadi');
        if (img && !img.ok) throw new Error('xaridor sahifasida surat yuklanmadi');
        return img ? `surat ko‘rinadi (imzolangan=${img.signed})` : 'xaridorga surat ko‘rsatilmaydi';
    });
}

// =============================================================================================
// 6. USTAGA RUXSAT KODI (A, V1)
// =============================================================================================
if (on(6)) {
    console.log('\n# 6. Ustaga ruxsat kodi');
    await loginAs(state.A.phone, NEW_PASSWORD);
    await openVehicle(state.V1.path);
    const code = () => b.eval(`(([...document.querySelectorAll('[role=dialog] [aria-label^="Ruxsat kodi"]')].pop()?.innerText)||'').replace(/\\s/g,'')`);
    const timer = () => b.eval(`(()=>{const m=([...document.querySelectorAll('[role=dialog]')].pop()?.innerText||'').match(/(\\d+):(\\d\\d)\\s*qoldi/);return m?Number(m[1])*60+Number(m[2]):null})()`);
    let first;
    await b.step('6.1 "Kod olish" → 6 xonali kod, taymer ~10:00 va kamayadi', async () => {
        await quick('Ustaga ruxsat'); await sleep(600);
        const intro = await dialogText();
        if (!intro.includes('10 daqiqa')) throw new Error('tushuntirish yo‘q');
        await b.clickText('Kod olish', '[role=dialog] button');
        await b.waitFor(`!!document.querySelector('[role=dialog] [aria-label^="Ruxsat kodi"]')`, 8000, 'kod');
        first = await code();
        const t1 = await timer(); await sleep(2200); const t2 = await timer();
        await shot('06-grant-code');
        if (!/^\d{6}$/.test(first)) throw new Error('kod: ' + first);
        if (!(t1 > 585 && t1 <= 600)) throw new Error('taymer boshlanishi: ' + t1);
        if (!(t2 < t1)) throw new Error(`taymer kamaymadi: ${t1} → ${t2}`);
        return `kod ******, taymer ${t1}s → ${t2}s`;
    });
    await b.step('6.2 "Nusxalash" → clipboard = kod', async () => {
        await b.clickText('Nusxalash', '[role=dialog] button');
        await b.waitText('Kod nusxalandi', 5000);
        if (await clipboard() !== first) throw new Error('clipboard mos emas');
    });
    await b.step('6.3 "Yangi kod" → boshqa kod, taymer qayta boshlanadi', async () => {
        await sleep(1500);
        await b.clickText('Yangi kod', '[role=dialog] button');
        await b.waitFor(`(([...document.querySelectorAll('[role=dialog] [aria-label^="Ruxsat kodi"]')].pop()?.innerText)||'').replace(/\\s/g,'')!==${J(first)}`, 8000, 'yangi kod');
        const second = await code(), t = await timer();
        if (!/^\d{6}$/.test(second)) throw new Error('kod: ' + second);
        if (!(t > 590)) throw new Error('taymer: ' + t);
        state.grant = { old: first, cur: second, vin: state.V1.vin, at: Date.now() }; save();
    });
    await b.step('6.3b eski kod bazada bekor qilingan (docker psql, faqat o‘qish)', async () => {
        const { execFileSync } = await import('node:child_process');
        let out;
        try {
            out = execFileSync('docker', ['exec', 'avtopasport-postgres-1', 'sh', '-c', `psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -At -c "select count(*) filter (where g.revoked_at is null and g.redeemed_at is null and g.code_expires_at > now()), count(*) from vehicle_access_grants g join vehicles v on v.id=g.vehicle_id where v.vin='${state.V1.vin}'"`], { encoding: 'utf8', timeout: 15000 }).trim();
        } catch (e) { return 'O‘TKAZIB YUBORILDI (docker yo‘q): ' + e.message.split('\n')[0].slice(0, 80); }
        const [live, total] = out.split('|').map(Number);
        if (live !== 1) throw new Error(`amaldagi kodlar soni ${live} (kutilgan 1), jami ${total}`);
        return `amaldagi kod: 1, jami berilgan: ${total}`;
    });
    await b.step('6.4 varaqni yopib-ochish → kod hali ko‘rinadi; sahifa yangilansa — yo‘q (faqat bir marta)', async () => {
        await closeDialog(); await quick('Ustaga ruxsat'); await sleep(600);
        const c = await code();
        await closeDialog();
        await openVehicle(state.V1.path);
        await quick('Ustaga ruxsat'); await sleep(600);
        const c2 = await code();
        const h = await html();
        await closeDialog();
        if (c2) throw new Error('yangilangandan keyin ham kod ko‘rinyapti');
        if (h.includes(state.grant.cur)) throw new Error('kod sahifa HTML\'ida qolgan');
        return c ? 'yopib-ochganda saqlanadi' : 'yopib-ochganda yo‘qoladi';
    });
    await b.step('6.5 begona mashinaga kod so‘rash (server) → 403', async () => {
        const r = await api('POST', `${state.cobaltPath || '/garage/vehicles/01M8HG32E572H78XJABGK3H43Y'}/grant-code`);
        if (r.status !== 403) throw new Error('status ' + r.status);
    });
}



// =============================================================================================
// 7. XARIDOR HAVOLASI (demo owner, Cobalt) + MEHMON KO‘RINISHI
// =============================================================================================
if (on(7)) {
    console.log('\n# 7. Xaridor havolasi');
    await loginAs(USERS.owner);
    const cobalt = state.cobaltPath || await vehicleHref(COBALT_VIN);
    await openVehicle(cobalt);
    let url;
    await b.step('7.1 yorliq 101 belgi → xato (server), havola yaratilmaydi', async () => {
        await quick('Xaridorga ulashish'); await sleep(700);
        await fillL('Yorliq', 'x'.repeat(101));
        await submit();
        const e = await errL('Yorliq');
        await closeDialog();
        if (!e) throw new Error('xato ko‘rinmadi');
        if (/\b(must|greater|The )\b/i.test(e)) throw new Error('inglizcha: ' + e);
        return e;
    });
    await b.step('7.2 muddat buzilgan (365 kun, server) → 422', async () => {
        const r = await api('POST', `${cobalt}/shares`, { days: 365, label: 'hack' });
        if (r.status !== 422) throw new Error('status ' + r.status + ' ' + r.body.slice(0, 120));
        return r.body.slice(0, 120);
    });
    await b.step('7.3 havola yaratish (yorliq, 3 kun) → URL + QR + nusxalash', async () => {
        await openVehicle(cobalt);
        url = await createShare(SHARE_LABEL, '3 kun');
        const d = await b.eval(`(()=>{const d=[...document.querySelectorAll('[role=dialog]')].pop();const q=d.querySelector('svg[role=img]');return {t:d.innerText,qr:q?q.getBoundingClientRect().width:0}})()`);
        await shot('07-share-created');
        if (!/\/s\/[A-Za-z0-9_-]{20,100}$/.test(url)) throw new Error('URL: ' + url);
        if (d.qr < 150) throw new Error('QR yo‘q');
        const exp = new Date(Date.now() + 3 * 864e5);
        const dd = String(exp.getDate()).padStart(2, '0') + '.' + String(exp.getMonth() + 1).padStart(2, '0');
        if (!d.t.includes(dd)) throw new Error('muddat (3 kun → ' + dd + ') ko‘rinmadi: ' + d.t.replace(/\s+/g, ' ').slice(-80));
        await b.clickText('Nusxalash', '[role=dialog] button');
        if (await clipboard() !== url) throw new Error('clipboard mos emas');
        state.share = { url: new URL(url).pathname }; save();
    });
    await b.step('7.4 to‘liq URL faqat bir marta: yopib-ochganda va yangilaganda yo‘q', async () => {
        if (!url) throw new Error('havola yaratilmagan');
        const token = url.split('/s/')[1];
        await closeDialog(); await sleep(500);
        await quick('Xaridorga ulashish'); await sleep(700);
        const again = await dialogText();
        await closeDialog();
        if (again.includes(token)) throw new Error('varaq qayta ochilganda URL ko‘rinyapti');
        await openVehicle(cobalt);
        if ((await html()).includes(token)) throw new Error('token sahifa HTML\'ida qolgan');
        const r = await api('GET', `${cobalt}/shares`);
        if (r.body.includes(token)) throw new Error('token /shares JSON\'ida');
        const t = await sharesText();
        if (!t.includes(SHARE_LABEL) || !/QA sinov xaridori 0 ko‘rish/.test(t)) throw new Error('ro‘yxat: ' + t);
        return t;
    });

    // --- mehmon ---
    await b.logout();
    let guestHtml = '', guestText = '';
    await b.step('7.5 MEHMON: havola ochiladi (200), hisobot ko‘rinadi', async () => {
        if (!url) throw new Error('havola yaratilmagan');
        const st = await b.goto(url);
        await b.waitText('Probeg dinamikasi');
        await sleep(1200);
        guestHtml = await html(); guestText = await b.text();
        await b.setViewport(1280, 2400); await sleep(400);
        await shot('07-public-desktop');
        await b.setViewport(1280, 900);
        if (st !== 200) throw new Error('status ' + st);
        for (const s of ['Chevrolet Cobalt', 'Probeg dinamikasi', 'Ogohlantirishlar bor']) if (!guestText.includes(s)) throw new Error('yo‘q: ' + s);
        const p = await b.health(); if (p.length) throw new Error(p.join('; '));
        return `${await b.eval(`document.querySelectorAll('article').length`)} ta tashrif`;
    });
    await b.step('7.6 MEHMON: egasining ismi/telefoni YO‘Q (HTML, data-page, xom javob)', async () => {
        const raw = (await rawFetch(new URL(url).pathname)).body;
        const all = guestHtml + '\n' + raw;
        const hits = ['900000030', '90 000 00 30', 'Aziz', 'Nematov', '900000031', 'Malika'].filter((k) => all.includes(k));
        if (hits.length) throw new Error('OSHKOR: ' + hits.map((k) => k + ' → …' + all.slice(Math.max(0, all.indexOf(k) - 60), all.indexOf(k) + 40).replace(/\s+/g, ' ')).join(' || '));
        if (all.includes(SHARE_LABEL)) throw new Error('egasining shaxsiy yorlig‘i xaridorga ko‘rinadi');
    });
    await b.step('7.7 MEHMON: davlat raqami maskalangan', async () => {
        if (!guestText.includes('01 A *** BC')) throw new Error('maskalangan raqam ko‘rinmadi');
        const raw = (await rawFetch(new URL(url).pathname)).body;
        for (const k of ['01A123BC', '01 A 123 BC', 'A123B']) if ((guestHtml + raw).includes(k)) throw new Error('to‘liq raqam oshkor: ' + k);
    });
    await b.step('7.8 MEHMON: narxlar, qism raqami, nizo matni yo‘q; usta ismi qisqartirilgan', async () => {
        for (let i = 0; i < await articleCount(); i++) await expandVisit(i);
        const t = await b.text(), h = await html(), raw = (await rawFetch(new URL(url).pathname)).body;
        await b.setViewport(1280, 3600); await sleep(400); await shot('07-public-expanded'); await b.setViewport(1280, 900);
        const all = h + raw;
        if (/so‘m|so‘m/.test(t)) throw new Error('narx ko‘rinadi');
        const leaks = ['Rustam Qodirov', 'Jasur Ergashev', 'Otabek Yusupov', 'Sardor Toshmatov', 'K015603XS', '93165300', 'Hisobda 4 ta yangi shina', '3200000', '1250000', '"price":1', '"total_price":1', 'Keyingi moy almashtirish'].filter((k) => all.includes(k));
        if (leaks.length) throw new Error('OSHKOR (HTML/props): ' + leaks.join(', '));
        const usta = (t.match(/Usta:\s*\n?([^\n]+)/) || [])[1] || '';
        if (!usta) throw new Error('usta satri yo‘q');
        if (!/\.$/.test(usta.trim()) && usta.trim().split(' ').length > 1) throw new Error('usta ismi qisqartirilmagan: ' + usta);
        return 'usta: ' + usta + (/Kafolat|kafolatlanmaydi/.test(t) ? ' · ogohlantirish matni bor' : ' · DIQQAT: "kafolatlanmaydi" ogohlantirishi yo‘q');
    });
    await b.step('7.9 MEHMON: noindex (meta + X-Robots-Tag), no-store, no-referrer', async () => {
        const r = await rawFetch(new URL(url).pathname);
        const meta = await b.eval(`document.querySelector('meta[name=robots]')?.content||''`);
        if (!/noindex/.test(r.robots || '')) throw new Error('X-Robots-Tag: ' + r.robots);
        if (!/noindex/.test(meta)) throw new Error('meta robots: "' + meta + '"');
        if (!/no-store/.test(r.cache || '')) throw new Error('Cache-Control: ' + r.cache);
        return `header "${r.robots}", meta "${meta}"`;
    });
    await b.step('7.10 MEHMON: chek dalili imzolangan havola bilan ochiladi; imzosiz/buzilgan → yopiq', async () => {
        const hrefs = await b.eval(`[...document.querySelectorAll('article a[href*="/evidence/"], article img[src*="/evidence/"]')].map(a=>a.href||a.src)`);
        if (!hrefs.length) return 'xaridor sahifasida dalil havolasi yo‘q (chek mehmonga berilmaydi)';
        const u = new URL(hrefs[0]);
        const ok = await rawFetch(u.pathname + u.search);
        const bare = await b.eval(`fetch(${J(u.pathname)},{redirect:'manual'}).then(r=>r.status||r.type)`);
        const bad = await b.eval(`fetch(${J(u.pathname + u.search.replace(/signature=.{4}/, 'signature=dead'))},{redirect:'manual'}).then(r=>r.status||r.type)`);
        if (ok.status !== 200) throw new Error('imzolangan: ' + ok.status);
        if (bare === 200 || bad === 200) throw new Error(`imzosiz=${bare}, buzilgan=${bad}`);
        return `imzolangan 200, imzosiz ${bare}, buzilgan ${bad}`;
    });
    await b.step('7.11 MEHMON: egasining ichki dalil havolasi (imzosiz) → yopiq', async () => {
        if (!state.evidenceUrl) return 'dalil yo‘q';
        const st = await b.eval(`fetch(${J(state.evidenceUrl.split('?')[0])},{redirect:'manual'}).then(r=>r.status||r.type)`);
        if (st === 200) throw new Error('mehmonga 200');
        return String(st);
    });
    await b.step('7.12 noto‘g‘ri token → 404 (o‘zbekcha sahifa); qisqa token → 404', async () => {
        const st = await b.goto('/s/' + randomToken());
        const t = await b.text();
        await shot('07-share-404');
        const st2 = await b.goto('/s/abc');
        if (st !== 404 || st2 !== 404) throw new Error(`${st} / ${st2}`);
        if (/Not Found|NOT FOUND/.test(t) && !/topilmadi/i.test(t)) throw new Error('404 sahifa inglizcha: ' + t.replace(/\s+/g, ' ').slice(0, 120));
        return t.replace(/\s+/g, ' ').slice(0, 120);
    });
    await b.step('7.13 mashina QR landing (/v/{id}) mehmonga: faqat marka/model, VIN/raqam/egasi yo‘q', async () => {
        const st = await b.goto(state.cobaltQr || '/v/' + cobalt.split('/').pop());
        const t = await b.text(), h = await html();
        await shot('07-qr-landing');
        if (st !== 200) throw new Error('status ' + st);
        if (!t.includes('Chevrolet Cobalt')) throw new Error('marka/model yo‘q');
        const leaks = [COBALT_VIN, '01A123BC', '01 A 123 BC', 'Aziz', '900000030', '68 400'].filter((k) => h.includes(k));
        if (leaks.length) throw new Error('oshkor: ' + leaks.join(', '));
        const p = await b.health(); if (p.length) throw new Error(p.join('; '));
    });

    // --- ega: ko‘rishlar soni va bekor qilish ---
    await loginAs(USERS.owner);
    await openVehicle(cobalt);
    await b.step('7.14 ro‘yxatda ko‘rishlar soni oshgan', async () => {
        const t = await sharesText();
        const m = t.match(/QA sinov xaridori (\d+) ko‘rish/);
        if (!m) throw new Error(t);
        if (Number(m[1]) < 1) throw new Error('ko‘rishlar 0');
        return m[1] + ' ko‘rish (mehmon 1 marta ochdi + 4 ta fetch)';
    });
    await b.step('7.15 bekor qilish: tasdiq oynasi → "Yo‘q" bekor qilmaydi → "Ha" bekor qiladi', async () => {
        const click = () => b.eval(`(()=>{const x=[...document.querySelectorAll('#shares-title')].pop().closest('section').querySelector('button[aria-label*=${J(SHARE_LABEL)}]');x.scrollIntoView({block:'center'});x.click()})()`);
        await click(); await sleep(600);
        const dt = await dialogText();
        await shot('07-revoke-dialog');
        if (!dt.includes('Havolani bekor qilasizmi?')) throw new Error('tasdiq oynasi yo‘q');
        await b.clickText('Yo‘q', '[role=dialog] button'); await sleep(600);
        if (!(await sharesText()).includes(SHARE_LABEL)) throw new Error('"Yo‘q" bosilganda ham o‘chdi');
        await click(); await sleep(600);
        await b.clickText('Ha, bekor qilish', '[role=dialog] button');
        await b.waitText('Havola bekor qilindi', 8000); await sleep(800);
        const t = await sharesText();
        if (t.includes(SHARE_LABEL)) throw new Error('ro‘yxatda qoldi');
        if (!t.includes('OLX xaridori')) throw new Error('demo havola ham yo‘qoldi!');
    });
    await b.step('7.16 begona havolani bekor qilish (A nomidan, server) → 403/404', async () => {
        const links = JSON.parse((await api('GET', `${cobalt}/shares`)).body).data;
        const olx = links.find((l) => l.label === 'OLX xaridori');
        await loginAs(state.A.phone, NEW_PASSWORD);
        const r = await api('DELETE', `/garage/shares/${olx.public_id}`);
        const r2 = await api('GET', `${cobalt}/shares`);
        const r3 = await api('POST', `${cobalt}/shares`, { days: 7 });
        if (![403, 404].includes(r.status) || r2.status !== 403 || r3.status !== 403) throw new Error(`delete ${r.status}, list ${r2.status}, create ${r3.status}`);
        return `delete ${r.status}, list ${r2.status}, create ${r3.status}`;
    });
    await b.logout();
    await b.step('7.17 MEHMON: bekor qilingan havola → 410, chiroyli sahifa', async () => {
        if (!url) throw new Error('havola yo‘q');
        const st = await b.goto(url);
        const t = await b.text();
        await shot('07-share-gone');
        if (st !== 410) throw new Error('status ' + st);
        if (!t.includes('Havola endi faol emas')) throw new Error(t.slice(0, 100));
        if (/Chevrolet|Cobalt|XWBJA/.test(await html())) throw new Error('410 sahifada mashina ma\'lumoti qolgan');
        const p = await b.health({ allowStatus: [410] }); if (p.length) throw new Error(p.join('; '));
        const r = await rawFetch(new URL(url).pathname);
        return `X-Robots-Tag: ${r.robots}`;
    });
}

// =============================================================================================
// 8. EGALIKNI TOPSHIRISH (A → B, mashina V2)
// =============================================================================================
if (on(8)) {
    console.log('\n# 8. Egalikni topshirish');
    const v2 = state.V2.path;
    const startTransfer = async (phone) => {
        await quick('Egalikni topshirish'); await sleep(700);
        await typePhone('Yangi egasining telefoni', phone);
        await submit(); // "Davom etish" → tasdiq bosqichi
    };
    const main = () => b.eval(`document.querySelector('main').innerText.replace(/\\s+/g,' ')`);
    const fmt = (p) => `+998 ${p.slice(4, 6)} ${p.slice(6, 9)} ${p.slice(9, 11)} ${p.slice(11)}`;
    if (state.transferDone) {
        b.ok('8.x topshirish avvalgi ishga tushirishda to‘liq bajarilgan (V2 endi B da) — qayta bajarilmaydi');
    } else {
        await loginAs(state.A.phone, NEW_PASSWORD);
        await openVehicle(v2);
        await b.step('8.1 to‘liq bo‘lmagan raqam → "Davom etish" o‘chiq', async () => {
            await quick('Egalikni topshirish'); await sleep(700);
            await typePhone('Yangi egasining telefoni', '+99890123');
            const dis = await b.eval(`[...document.querySelectorAll('[role=dialog]')].pop().querySelector('button[type=submit]').disabled`);
            await closeDialog();
            if (!dis) throw new Error('tugma faol');
        });
        await b.step('8.2 o‘ziga o‘zi topshirish → xato, taklif yaratilmaydi', async () => {
            await startTransfer(state.A.phone);
            const conf = await dialogText();
            if (!conf.includes('Raqamni tekshiring')) throw new Error('ikki bosqichli tasdiq yo‘q');
            await shot('08-transfer-confirm');
            await submit(); await sleep(800);
            const t = await b.text();
            const e = (await dialogOpen()) ? await errL('Yangi egasining telefoni').catch(() => '') : '';
            await shot('08-transfer-self');
            await closeDialog();
            if (!/o‘zingizga topshirib bo‘lmaydi/.test(t + e)) throw new Error('xabar yo‘q');
            if ((await main()).includes('Topshirish taklifi kutilmoqda')) throw new Error('taklif yaratildi!');
            return e ? 'maydon yonida' : 'toast orqali (maydon yonida emas)';
        });
        const ghost = '+99891' + String(1000000 + rnd(8999999));
        await b.step('8.3 ro‘yxatdan o‘tmagan raqam → taklif "ro‘yxatdan o‘tmagan" izohi bilan', async () => {
            await startTransfer(ghost); await submit(); await sleep(900);
            const t = await b.text(), m = await main();
            await shot('08-transfer-unregistered');
            if (!/hali ro‘yxatdan o‘tmagan/.test(t)) throw new Error('toast yo‘q');
            if (!m.includes('Topshirish taklifi kutilmoqda') || !m.includes(fmt(ghost))) throw new Error('karta yo‘q');
            if (!m.includes('Bu raqam hali ro‘yxatdan o‘tmagan')) throw new Error('izoh yo‘q');
            if (!m.includes('Taklifni yangilash')) throw new Error('"Taklifni yangilash" yo‘q');
        });
        await b.step('8.4 faol taklif turganda boshqa raqamga → varaqda "avval bekor qiling"; server ham rad etadi', async () => {
            await quick('Egalikni topshirish'); await sleep(700);
            const dt = await dialogText(); await closeDialog();
            if (!dt.includes('hali kutilmoqda')) throw new Error('varaq: ' + dt.slice(0, 120));
            const r = await api('POST', `${v2}/transfer`, { phone: state.B.phone });
            if (r.status !== 422 || !/faol taklif bor/.test(r.body)) throw new Error(r.status + ' ' + r.body.slice(0, 150));
        });
        await b.step('8.5 "Taklifni yangilash" (hali ro‘yxatdan o‘tmagan) → muddat uzaytirildi xabari', async () => {
            await b.clickText('Taklifni yangilash', 'main button');
            await b.waitText('Taklif muddati uzaytirildi', 8000);
        });
        await b.step('8.6 egasi bekor qiladi → karta yo‘qoladi', async () => {
            await sleep(500);
            await b.clickText('Bekor qilish', 'main [role=status] button');
            await b.waitText('Topshirish taklifi bekor qilindi', 8000); await sleep(600);
            if ((await main()).includes('Topshirish taklifi kutilmoqda')) throw new Error('karta qoldi');
        });
        await b.step('8.7 A → B taklif: muvaffaqiyat xabari, karta', async () => {
            await startTransfer(state.B.phone); await submit(); await sleep(900);
            const t = await b.text(), m = await main();
            if (!/Topshirish taklifi .* raqamiga yuborildi/.test(t)) throw new Error('toast yo‘q');
            if (!m.includes(fmt(state.B.phone))) throw new Error('karta yo‘q');
            if (m.includes('Taklifni yangilash')) throw new Error('ro‘yxatdan o‘tgan raqam uchun "yangilash" tugmasi');
        });
        await b.step('8.8 B garajida ko‘rinadi (belgi bilan) → rad etadi', async () => {
            await loginAs(state.B.phone, NEW_PASSWORD);
            const m = await main();
            await shot('08-incoming');
            if (!m.includes('Sizga topshirilayotgan mashinalar') || !m.includes(state.V2.vin)) throw new Error('kiruvchi taklif yo‘q');
            if (/Sinov Egasi|\+998 91/.test(m.replace(fmt(state.B.phone), ''))) throw new Error('yuboruvchining ma\'lumoti ko‘rinadi (kutilmagan)');
            await b.clickText('Rad etish', 'main button');
            await b.waitText('Taklif rad etildi', 8000); await sleep(600);
            if ((await main()).includes(state.V2.vin)) throw new Error('rad etilgach ham ko‘rinadi');
        });
        await b.step('8.9 B boshqa odamning mashina sahifasiga kira olmaydi (taklif bo‘lsa ham)', async () => {
            const st = await b.goto(v2);
            if (st !== 403) throw new Error('status ' + st);
        });
        await b.step('8.10 A: rad etilgach karta yo‘q; qayta taklif → A bekor qiladi → B da yo‘q', async () => {
            await loginAs(state.A.phone, NEW_PASSWORD); await openVehicle(v2);
            if ((await main()).includes('Topshirish taklifi kutilmoqda')) throw new Error('rad etilgan taklif hali ko‘rinadi');
            await startTransfer(state.B.phone); await submit(); await sleep(900);
            await b.clickText('Bekor qilish', 'main [role=status] button');
            await b.waitText('Topshirish taklifi bekor qilindi', 8000);
            await loginAs(state.B.phone, NEW_PASSWORD);
            if ((await main()).includes(state.V2.vin)) throw new Error('bekor qilingan taklif B da ko‘rinadi');
        });
        let shareUrl, tid;
        await b.step('8.11 A: V2 uchun xaridor havolasi yaratadi (topshirgach bekor bo‘lishi kerak) va yana taklif', async () => {
            await loginAs(state.A.phone, NEW_PASSWORD); await openVehicle(v2);
            shareUrl = await createShare('topshirishdan oldin', '30 kun');
            await closeDialog();
            await b.logout();
            const st = await b.goto(shareUrl);
            if (st !== 200) throw new Error('havola ' + st);
            await shot('08-public-empty-history');
            const p = await b.health(); if (p.length) throw new Error('bo‘sh tarixli xaridor sahifasi: ' + p.join('; '));
            await loginAs(state.A.phone, NEW_PASSWORD); await openVehicle(v2);
            await startTransfer(state.B.phone); await submit(); await sleep(900);
            if (!(await main()).includes('Topshirish taklifi kutilmoqda')) throw new Error('taklif yo‘q');
        });
        await b.step('8.12 begona (demo owner) taklifni qabul qila olmaydi', async () => {
            await loginAs(state.B.phone, NEW_PASSWORD);
            tid = await b.eval(`(async()=>{const r=await fetch('/garage',{headers:{'X-Inertia':'true','X-Requested-With':'XMLHttpRequest','X-Inertia-Version':(JSON.parse(document.querySelector('[data-page]')?.dataset.page||'{}').version)||''}});const j=await r.json().catch(()=>null);return j?.props?.incomingTransfers?.[0]?.public_id||null})()`);
            if (!tid) return 'transfer id olinmadi — o‘tkazib yuborildi';
            await loginAs(USERS.owner);
            const r = await api('POST', `/garage/transfers/${tid}/accept`);
            const r2 = await api('POST', `/garage/transfers/${tid}/cancel`);
            if (![403, 404, 422].includes(r.status) || ![403, 404, 422].includes(r2.status)) throw new Error(`accept ${r.status}, cancel ${r2.status}`);
            return `accept ${r.status}, cancel ${r2.status}`;
        });
        await b.step('8.13 B qabul qiladi → mashina sahifasi, "Tabriklaymiz", egalar soni 2', async () => {
            await loginAs(state.B.phone, NEW_PASSWORD);
            await b.clickText('Qabul qilish', 'main button');
            await b.waitFor(`location.pathname.startsWith('/garage/vehicles/')`, 10000, 'mashina sahifasi');
            await b.waitText('Tabriklaymiz'); await sleep(1200);
            const m = await main();
            await shot('08-accepted');
            state.transferDone = true; state.V2.owner = 'B'; state.V2.shareUrl = shareUrl; save();
            if (!/Egalar soni 2/.test(m)) throw new Error('egalar soni: ' + (m.match(/Egalar soni \d+/) || [''])[0]);
            if (m.includes('topshirishdan oldin')) throw new Error('eski egasining havolasi yangi egada ko‘rinadi');
            state.V2.badgeAfterTransfer = /Tasdiqlangan/.test(m.slice(0, 200)) ? 'Tasdiqlangan' : /Tekshiruvda/.test(m.slice(0, 200)) ? 'Tekshiruvda' : m.slice(0, 120); save();
            return 'holat belgisi: ' + state.V2.badgeAfterTransfer;
        });
    }
    await b.step('8.14 topshirilgach: B garajida bor, A garajida yo‘q, A uchun sahifa 403', async () => {
        await loginAs(state.B.phone, NEW_PASSWORD);
        if (!(await b.text()).includes(state.V2.vin)) throw new Error('B garajida yo‘q');
        await loginAs(state.A.phone, NEW_PASSWORD);
        if ((await b.text()).includes(state.V2.vin)) throw new Error('A garajida qolgan');
        const st = await b.goto(v2);
        if (st !== 403) throw new Error('A uchun status ' + st);
        const r = await api('POST', `${v2}/grant-code`), r2 = await api('POST', `${v2}/plate`, { plate: '01A111AA' });
        if (r.status !== 403 || r2.status !== 403) throw new Error(`grant ${r.status}, plate ${r2.status}`);
    });
    await b.step('8.15 eski egasining xaridor havolasi bekor bo‘lgan → 410', async () => {
        if (!state.V2.shareUrl) throw new Error('havola saqlanmagan');
        await b.logout();
        const st = await b.goto(state.V2.shareUrl);
        if (st !== 410) throw new Error('status ' + st);
    });
    await b.step('8.16 TEKSHIRILMAGAN egalikni topshirish yangi egani "Tasdiqlangan" qilmasligi kerak', async () => {
        // A ning V2 egaligi "Tekshiruvda" (texpasport ko‘rilmagan) edi. Topshirilgach B da ham moderator tasdig‘isiz bo‘lishi kerak.
        await loginAs(state.B.phone, NEW_PASSWORD);
        await b.goto('/garage');
        const card = await b.eval(`[...document.querySelectorAll('a[href*="/garage/vehicles/"]')].find(a=>a.innerText.includes(${J(state.V2.vin)}))?.innerText.replace(/\\s+/g,' ')||''`);
        await shot('08-garage-B-after');
        if (/Tasdiqlangan/.test(card)) throw new Error('moderator ko‘rmagan mashina topshirishdan keyin "Tasdiqlangan" bo‘lib qoldi: ' + card.slice(0, 80));
        return card.slice(0, 80);
    });
}

// =============================================================================================
// 9. TEXPASPORT YUKLASH (A, V1)
// =============================================================================================
if (on(9)) {
    console.log('\n# 9. Texpasport yuklash');
    await loginAs(state.A.phone, NEW_PASSWORD);
    await openVehicle(state.V1.path);
    const GALLERY = '[role=dialog] input[type=file]:not([capture])';
    const openDoc = async () => {
        const label = (await b.text()).includes('Texpasportni yuklash') ? 'Texpasportni yuklash' : 'Boshqa surat yuklash';
        await b.clickText(label, 'main button'); await sleep(700);
    };
    const attach = (name, type, content) => b.eval(`(()=>{const i=document.querySelector(${J(GALLERY)});if(!i)return false;const f=new File([${J(content)}],${J(name)},{type:${J(type)}});const dt=new DataTransfer();dt.items.add(f);i.files=dt.files;i.dispatchEvent(new Event('change',{bubbles:true}));return true})()`);
    const alertText = () => b.eval(`([...document.querySelectorAll('[role=dialog] [role=alert]')].pop()?.innerText||'').trim()`);
    await b.step('9.1 varaq: tushuntirish, tugma faylsiz o‘chiq', async () => {
        await openDoc();
        const d = await b.eval(`(()=>{const d=[...document.querySelectorAll('[role=dialog]')].pop();return {t:d.innerText,dis:d.querySelector('button[type=submit]').disabled,acc:[...d.querySelectorAll('input[type=file]')].map(i=>i.accept)}})()`);
        await shot('09-doc-sheet');
        if (!d.t.includes('faqat moderator ko‘radi')) throw new Error('maxfiylik izohi yo‘q');
        if (!d.dis) throw new Error('faylsiz tugma faol');
        return d.acc.join(' | ');
    });
    await b.step('9.2 matn fayl (.txt) → rad etiladi (brauzerda)', async () => {
        if (!(await attach('hujjat.txt', 'text/plain', 'bu matn fayli'))) throw new Error('fayl inputi topilmadi');
        await sleep(400);
        const a = await alertText();
        const dis = await b.eval(`[...document.querySelectorAll('[role=dialog]')].pop().querySelector('button[type=submit]').disabled`);
        if (!/Faqat surat/.test(a)) throw new Error('xato: ' + a);
        if (!dis) throw new Error('tugma faollashdi');
        return a;
    });
    await b.step('9.3 soxta rasm (matn, lekin .jpg + image/jpeg) → server rad etadi, o‘zbekcha xato', async () => {
        await attach('soxta.jpg', 'image/jpeg', 'bu aslida rasm emas, oddiy matn '.repeat(20));
        await sleep(400);
        await submit(); await sleep(800);
        const a = (await dialogOpen()) ? await alertText() : '';
        const t = await b.text();
        await shot('09-doc-fake');
        if (/Texpasport surati (yuklandi|yangilandi)/.test(t)) throw new Error('soxta fayl qabul qilindi!');
        if (!a && !/rasm|surat|fayl/i.test(t)) throw new Error('xato ko‘rinmadi');
        if (/\b(must be|The |mimes|validation\.)\b/i.test(a)) throw new Error('xom/inglizcha xato: ' + a);
        return a || 'toast';
    });
    await b.step('9.4 haqiqiy rasm → preview, "Moderatorga yuborish" → banner "moderator tekshirmoqda"', async () => {
        if (!(await dialogOpen())) await openDoc();
        if (await b.eval(`!![...document.querySelectorAll('[role=dialog] button')].find(x=>x.innerText.includes('Olib tashlash'))`)) { await b.clickText('Olib tashlash', '[role=dialog] button'); await sleep(300); }
        if (!(await b.attachImage(GALLERY, 'texpasport.jpg', 'TEXPASPORT ' + state.V1.vin))) throw new Error('input yo‘q');
        await sleep(600);
        const pv = await b.eval(`(()=>{const d=[...document.querySelectorAll('[role=dialog]')].pop();const i=d.querySelector('img[alt="Tanlangan hujjat"]');return {img:!!i&&i.naturalWidth>0,t:d.innerText}})()`);
        await shot('09-doc-preview');
        if (!pv.img) throw new Error('preview yo‘q');
        if (!/texpasport\.jpg/.test(pv.t) || !/KB|MB/.test(pv.t)) throw new Error('fayl nomi/hajmi yo‘q');
        await submit();
        await b.waitText('Moderator tekshirgach egalik tasdiqlanadi', 15000); await sleep(800);
        const m = await b.eval(`document.querySelector('main').innerText`);
        await shot('09-doc-uploaded');
        if (await dialogOpen()) throw new Error('varaq yopilmadi');
        if (!m.includes('Hujjat yuborilgan, moderator tekshirmoqda')) throw new Error('banner o‘zgarmadi');
        if (!m.includes('Boshqa surat yuklash')) throw new Error('"Boshqa surat yuklash" yo‘q');
    });
    await b.step('9.5 hujjat faylini ega ham, begona ham to‘g‘ridan-to‘g‘ri ocholmaydi (faqat moderator)', async () => {
        const res = [];
        for (const id of [1, 2, 3, 4, 5, 6]) res.push((await b.eval(`fetch('/admin-files/ownership/${id}',{redirect:'manual'}).then(r=>r.status||r.type)`)));
        if (res.includes(200)) throw new Error('200 qaytdi: ' + res.join(','));
        return res.join(',');
    });
    await b.step('9.6 begona mashinaga hujjat yuklash (server) → 403', async () => {
        const r = await api('POST', `${state.cobaltPath}/ownership-document`, {});
        if (r.status !== 403) throw new Error('status ' + r.status);
    });
    await b.step('9.7 tasdiqlangan egalik (Cobalt, demo owner): banner yo‘q', async () => {
        await loginAs(USERS.owner); await openVehicle(state.cobaltPath);
        const m = await b.eval(`document.querySelector('main').innerText`);
        if (/texpasport suratini yuklang|Hujjat yuborilgan/.test(m)) throw new Error('banner bor');
    });
    await b.step('9.8 buyer (BYD): sariq banner yoki "yuborilgan" banneri ko‘rinadi', async () => {
        await loginAs(USERS.buyer);
        const href = await b.eval(`(()=>{const a=[...document.querySelectorAll('a[href*="/garage/vehicles/"]')].find(a=>a.innerText.includes('BYD'));return a?new URL(a.href).pathname:null})()`);
        if (!href) throw new Error('BYD garajda yo‘q');
        state.bydPath = href; save();
        await openVehicle(href);
        const m = await b.eval(`document.querySelector('main').innerText`);
        await shot('09-byd');
        const p = await b.health(); if (p.length) throw new Error(p.join('; '));
        if (!/texpasport suratini yuklang|Hujjat yuborilgan, moderator tekshirmoqda|Egalik tasdiqlanmadi/.test(m)) throw new Error('egalik banneri yo‘q');
        return (m.match(/Egalik tasdiqlanmagan[^\n]*|Hujjat yuborilgan[^\n]*|Egalik tasdiqlanmadi[^\n]*/) || [''])[0];
    });
}

// =============================================================================================
// 10. BEGONA RESURSLARGA KIRISH
// =============================================================================================
if (on(10)) {
    console.log('\n# 10. Ruxsatlar');
    if (!state.bydPath) {
        await loginAs(USERS.buyer);
        state.bydPath = await b.eval(`(()=>{const a=[...document.querySelectorAll('a[href*="/garage/vehicles/"]')].find(a=>a.innerText.includes('BYD'));return a?new URL(a.href).pathname:null})()`); save();
    }
    await loginAs(USERS.owner);
    await b.step('10.1 owner → buyer\'ning BYD sahifasi → 403 (o‘zbekcha sahifa, ma\'lumot oshkor emas)', async () => {
        const st = await b.goto(state.bydPath);
        const t = await b.text(), h = await html();
        await shot('10-403');
        if (st !== 403) throw new Error('status ' + st);
        if (/BYD|Song Plus|Malika/.test(h)) throw new Error('403 sahifada mashina/ega ma\'lumoti');
        if (/Forbidden|THIS ACTION IS UNAUTHORIZED/i.test(t) && !/ruxsat|taqiq/i.test(t)) throw new Error('403 inglizcha: ' + t.replace(/\s+/g, ' ').slice(0, 100));
        return t.replace(/\s+/g, ' ').slice(0, 100);
    });
    await b.step('10.2 owner → BYD ustida amallar (server) → 403', async () => {
        const out = {};
        for (const [k, m, u, body] of [['plate', 'POST', '/plate', { plate: '01A111AA' }], ['grant', 'POST', '/grant-code', {}], ['share', 'POST', '/shares', { days: 7 }], ['shares', 'GET', '/shares', {}], ['transfer', 'POST', '/transfer', { phone: USERS.owner }], ['claim', 'POST', '/claim', {}]]) out[k] = (await api(m, state.bydPath + u, body)).status;
        const bad = Object.entries(out).filter(([, v]) => v !== 403);
        if (bad.length) throw new Error(J(out));
        return J(out);
    });
    await b.step('10.3 /admin → 403', async () => {
        const st = await b.goto('/admin');
        await shot('10-admin-403');
        if (st !== 403) throw new Error(`status ${st}, path ${await b.path()}`);
    });
    await b.step('10.4 /workshop → ustaxona yaratish sahifasi (oddiy foydalanuvchi)', async () => {
        const st = await b.goto('/workshop');
        const p = await b.path(), t = await b.text();
        await shot('10-workshop');
        const pr = await b.health(); if (pr.length) throw new Error(pr.join('; '));
        if (st !== 200) throw new Error('status ' + st);
        if (!/ustaxona/i.test(t)) throw new Error('ustaxona yaratish sahifasi emas: ' + p);
        return p + ' — ' + t.replace(/\s+/g, ' ').slice(0, 90);
    });
    await b.step('10.5 demo ustaxona paneliga begona → 403/404', async () => {
        const st = await b.goto('/workshop/turbo-servis');
        if (![403, 404].includes(st)) throw new Error('status ' + st + ' path ' + await b.path());
        return String(st);
    });
    await b.step('10.6 mavjud bo‘lmagan mashina id → 404', async () => {
        const st = await b.goto('/garage/vehicles/01ZZZZZZZZZZZZZZZZZZZZZZZZ');
        const t = await b.text();
        await shot('10-404');
        if (st !== 404) throw new Error('status ' + st);
        return t.replace(/\s+/g, ' ').slice(0, 100);
    });
    await b.step('10.7 CSRF: tokensiz POST → 419', async () => {
        const st = await b.eval(`fetch('/garage/vehicles',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:'{}'}).then(r=>r.status)`);
        if (st !== 419) throw new Error('status ' + st);
    });
}

// =============================================================================================
// 11. MOBIL (375×812) + YORUG'/QORONG‘I
// =============================================================================================
if (on(11)) {
    console.log('\n# 11. Mobil va mavzular');
    await b.setViewport(375, 812, true);
    const setTheme = async (dark) => {
        const isDark = await b.eval(`document.documentElement.classList.contains('dark')`);
        if (isDark === dark) return;
        // Haqiqiy almashtirgich: ko‘rinadigan tema tugmasi (header) yoki profil varag‘idagi.
        const ok = await b.eval(`(()=>{const x=[...document.querySelectorAll('button[aria-label*="rejim"]')].find(e=>e.offsetParent!==null);if(x){x.click();return true}return false})()`);
        if (!ok) {
            await b.eval(`[...document.querySelectorAll('button[aria-haspopup=dialog]')].find(e=>e.offsetParent!==null)?.click()`); await sleep(600);
            await b.eval(`[...document.querySelectorAll('[role=dialog] button')].find(x=>/rejim/.test(x.innerText))?.click()`); await sleep(300);
            await closeDialog();
        }
        await sleep(400);
        // "Tizim rejimi" oraliq holati bo‘lsa yana bir bosish
        for (let i = 0; i < 2 && (await b.eval(`document.documentElement.classList.contains('dark')`)) !== dark; i++) {
            await b.eval(`[...document.querySelectorAll('button[aria-label*="rejim"]')].find(e=>e.offsetParent!==null)?.click()`); await sleep(400);
        }
        if ((await b.eval(`document.documentElement.classList.contains('dark')`)) !== dark) throw new Error('mavzu almashmadi → ' + (dark ? 'dark' : 'light'));
    };
    /** Mobil tekshiruv: toshish, kichik tugmalar (<40px), ko‘rinadigan matn kontrasti taxminiy. */
    const mobileAudit = async () => b.eval(`(()=>{const vw=innerWidth;const over=[...document.querySelectorAll('body *')].filter(e=>{const r=e.getBoundingClientRect();return r.width>0&&r.right>vw+2&&getComputedStyle(e).position!=='fixed'&&!e.closest('[aria-hidden=true]')&&!e.closest('.recharts-wrapper')&&!e.closest('[class*=overflow-x-auto]')&&!e.closest('[class*=blur]')}).slice(0,4).map(e=>e.tagName+'.'+String(e.className).slice(0,50)+' right='+Math.round(e.getBoundingClientRect().right));const small=[...document.querySelectorAll('button, a[href]')].filter(e=>{if(e.offsetParent===null)return false;const r=e.getBoundingClientRect();return r.width>0&&(r.height<36)&&!e.closest('p')&&!e.closest('footer')}).slice(0,6).map(e=>(e.getAttribute('aria-label')||e.innerText||'').trim().slice(0,30)+' h='+Math.round(e.getBoundingClientRect().height));return {scrollW:document.documentElement.scrollWidth,vw,over,small}})()`);
    const tabBar = () => b.eval(`(()=>{const n=document.querySelector('nav[aria-label="Pastki menyu"]');if(!n||n.offsetParent===null&&getComputedStyle(n).position!=='fixed')return null;const r=n.getBoundingClientRect();return {bottom:Math.round(innerHeight-r.bottom),h:Math.round(r.height),items:[...n.querySelectorAll('a,button')].map(x=>x.innerText.trim().replace(/\\s+/g,' '))}})()`);
    const pages = [];
    const mobilePage = async (name, opener, { tab = true, allowStatus = [200] } = {}) => {
        for (const dark of [false, true]) {
            await b.step(`11 mobil ${name} (${dark ? 'qorong‘i' : 'yorug\''})`, async () => {
                await opener();
                await setTheme(dark);
                await sleep(500);
                const file = `11-m-${name}-${dark ? 'dark' : 'light'}`;
                await shot(file);
                const p = await b.health({ allowStatus });
                const a = await mobileAudit();
                if (a.scrollW > a.vw + 4) p.push(`toshish ${a.scrollW - a.vw}px: ${a.over.join(' ; ')}`);
                if (tab) { const tb = await tabBar(); if (!tb) p.push('pastki tab bar yo‘q'); else if (tb.bottom !== 0 || tb.items.length !== 3) p.push('tab bar: ' + J(tb)); }
                if (p.length) throw new Error(p.join('; '));
                pages.push(file);
                return a.small.length ? 'kichik bosiladigan elementlar: ' + a.small.join(' | ') : '';
            });
        }
    };
    await b.logout();
    await mobilePage('landing', () => b.goto('/'), { tab: false });
    await mobilePage('login', () => b.goto('/login'), { tab: false });
    await mobilePage('register', () => b.goto('/register'), { tab: false });
    if (state.share?.url) await mobilePage('share-gone', () => b.goto(state.share.url), { tab: false, allowStatus: [410] });

    // xaridor sahifasi uchun yangi havola (Cobalt), keyin bekor qilinadi
    await loginAs(USERS.owner);
    const cobalt = state.cobaltPath || await vehicleHref(COBALT_VIN);
    await mobilePage('garage', () => b.goto('/garage'));
    await mobilePage('vehicle', () => openVehicle(cobalt));
    await b.step('11 mobil: mashina sahifasida kartani ochish, TrustBadge popover ekranga sig‘adi', async () => {
        await openVehicle(cobalt);
        await expandVisit(0);
        await shot('11-m-vehicle-card-open');
        await b.eval(`(()=>{const x=document.querySelectorAll('article')[1].querySelector('button[aria-label*="Tafsilotlar"]');x.scrollIntoView({block:'center'});x.click()})()`); await sleep(700);
        const r = await b.eval(`(()=>{const d=document.querySelector('[aria-label="Ishonch bali tafsilotlari"]');if(!d)return null;const r=d.getBoundingClientRect();return {l:Math.round(r.left),r:Math.round(r.right),vw:innerWidth}})()`);
        await shot('11-m-trust-popover');
        await b.press('Escape');
        if (!r) throw new Error('popover ochilmadi');
        if (r.l < 0 || r.r > r.vw) throw new Error('popover ekrandan chiqdi: ' + J(r));
        const a = await mobileAudit(); if (a.scrollW > a.vw + 4) throw new Error('karta ochilganda toshish: ' + a.over.join(' ; '));
    });
    await b.step('11 mobil: pastki tab bar bosiladi (Qo‘shish → forma, Profil → varaq, Garaj)', async () => {
        await b.goto('/garage');
        await b.eval(`[...document.querySelectorAll('nav[aria-label="Pastki menyu"] a')].find(a=>a.innerText.includes('Qo‘shish')).click()`);
        await b.waitFor(`location.pathname==='/garage/vehicles/create'`, 8000, 'Qo‘shish');
        await sleep(600); await shot('11-m-create');
        const a = await mobileAudit(); if (a.scrollW > a.vw + 4) throw new Error('create toshish: ' + a.over.join(' ; '));
        await b.eval(`document.querySelector('nav[aria-label="Pastki menyu"] button').click()`); await sleep(700);
        const dt = await dialogText();
        await shot('11-m-profile');
        if (!dt.includes('Chiqish') || !dt.includes('Aziz Nematov')) throw new Error('profil varag‘i: ' + dt.slice(0, 80));
        await closeDialog();
        await b.eval(`[...document.querySelectorAll('nav[aria-label="Pastki menyu"] a')].find(a=>a.innerText.includes('Garaj')).click()`);
        await b.waitFor(`location.pathname==='/garage'`, 8000, 'Garaj');
        return dt.replace(/\s+/g, ' ').slice(0, 120);
    });
    await b.step('11 mobil: varaqlar (ruxsat, ulashish, topshirish, QR) pastdan chiqadi va ekranga sig‘adi', async () => {
        await openVehicle(cobalt);
        const out = [];
        for (const label of ['Ustaga ruxsat', 'Xaridorga ulashish', 'Egalikni topshirish', 'Mashina QR kodi']) {
            await b.eval(`(()=>{const x=[...document.querySelectorAll('main button')].find(e=>e.innerText.trim()===${J(label)});x.scrollIntoView({block:'center'});x.click()})()`); await sleep(800);
            const r = await b.eval(`(()=>{const d=[...document.querySelectorAll('[role=dialog]')].pop();if(!d)return null;const r=d.getBoundingClientRect();return {l:Math.round(r.left),r:Math.round(r.right),t:Math.round(r.top),b:Math.round(r.bottom),vw:innerWidth,vh:innerHeight}})()`);
            await shot('11-m-sheet-' + label.split(' ')[0].toLowerCase());
            await closeDialog();
            if (!r) throw new Error(label + ': ochilmadi');
            if (r.l < 0 || r.r > r.vw || r.t < 0 || r.b > r.vh + 1) throw new Error(label + ': ekranga sig‘madi ' + J(r));
            out.push(label.split(' ')[0] + ' ✓');
        }
        return out.join(', ');
    });
    let murl;
    await b.step('11 mobil: xaridor havolasi yaratish (mobil)', async () => {
        await openVehicle(cobalt);
        murl = await createShare('QA mobil', '1 kun');
        await shot('11-m-share-created');
        await closeDialog();
    });
    if (murl) {
        await b.logout();
        await mobilePage('share', async () => { await b.goto(murl); await b.waitText('Probeg dinamikasi'); await sleep(800); }, { tab: false });
        await b.step('11 mobil xaridor sahifasi: maskalangan raqam, kartani ochish, toshish yo‘q', async () => {
            await b.goto(murl); await b.waitText('Probeg dinamikasi'); await sleep(800);
            const n = await articleCount();
            for (let i = 0; i < n; i++) await expandVisit(i);
            await shot('11-m-share-expanded');
            const a = await mobileAudit();
            if (a.scrollW > a.vw + 4) throw new Error('toshish: ' + a.over.join(' ; '));
            if (!(await b.text()).includes('01 A *** BC')) throw new Error('maskalangan raqam yo‘q');
        });
        await loginAs(USERS.owner); await openVehicle(cobalt);
        await b.step('11 mobil: havolani bekor qilish (tozalash)', async () => {
            await b.eval(`(()=>{const x=document.querySelector('#shares-title').closest('section').querySelector('button[aria-label*="QA mobil"]');x.scrollIntoView({block:'center'});x.click()})()`); await sleep(700);
            await shot('11-m-revoke-dialog');
            await b.clickText('Ha, bekor qilish', '[role=dialog] button');
            await b.waitText('Havola bekor qilindi', 8000);
        });
    }
    await b.step('11 mavzu tanlovi sahifa yangilanganda saqlanadi', async () => {
        await b.goto('/garage'); await setTheme(false); await b.goto('/garage');
        const l = await b.eval(`document.documentElement.classList.contains('dark')`);
        await setTheme(true); await b.goto('/garage');
        const d = await b.eval(`document.documentElement.classList.contains('dark')`);
        if (l !== false || d !== true) throw new Error(`light→${l}, dark→${d}`);
    });
    await b.setViewport(1280, 900, false);
    await b.step('11 desktop yorug\' rejim: garaj va mashina sahifasi skrinshot', async () => {
        await b.goto('/garage'); await setTheme(false); await shot('11-d-garage-light');
        await openVehicle(cobalt); await b.setViewport(1280, 2400); await sleep(400); await shot('11-d-vehicle-light'); await b.setViewport(1280, 900);
        const p = await b.health(); if (p.length) throw new Error(p.join('; '));
        await setTheme(true);
    });
}

// =============================================================================================
// 12. UMUMIY SOG‘LOMLIK
// =============================================================================================
if (on(12)) {
    console.log('\n# 12. Sog‘lomlik');
    await b.setViewport(1280, 900, false);
    await b.logout();
    await b.visit('12 landing', '/');
    await b.visit('12 login', '/login');
    await b.visit('12 register', '/register');
    await b.step('12 landing: CTA\'lar ishlaydi, ichki havolalar siniq emas', async () => {
        await b.goto('/');
        await shot('12-landing');
        const links = await b.eval(`[...new Set([...document.querySelectorAll('a[href]')].map(a=>a.getAttribute('href')).filter(h=>h&&!h.startsWith('#')&&!h.startsWith('mailto')&&!h.startsWith('tel')))]`);
        const bad = [];
        for (const l of links) { if (/^https?:/.test(l) && !l.startsWith(BASE)) continue; const st = await b.eval(`fetch(${J(l)},{redirect:'follow'}).then(r=>r.status).catch(()=>0)`); if (st >= 400 || st === 0) bad.push(`${l} → ${st}`); }
        const anchors = await b.eval(`[...document.querySelectorAll('a[href^="#"]')].map(a=>a.getAttribute('href')).filter(h=>h.length>1&&!document.querySelector(h))`);
        if (bad.length || anchors.length) throw new Error('siniq: ' + bad.concat(anchors).join(', '));
        return links.length + ' ta havola';
    });
    await loginAs(state.A.phone, NEW_PASSWORD);
    await b.visit('12 garaj (A)', '/garage');
    await b.visit('12 mashina qo‘shish', '/garage/vehicles/create');
    await b.visit('12 A: V1 sahifasi (tarixsiz mashina, bo‘sh holatlar)', state.V1.path, { waitText: 'Hali tashriflar yo‘q' });
    await b.step('12 bo‘sh holatlar skrinshoti', async () => { await b.setViewport(1280, 1800); await sleep(300); await shot('12-empty-vehicle'); await b.setViewport(1280, 900); });
}

await b.finish();
