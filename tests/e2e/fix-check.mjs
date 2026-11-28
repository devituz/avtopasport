// QA tuzatishlarini haqiqiy brauzerda tekshirish (2026-11-29): raqamni egallash rad etiladi (xato maydon ostida),
// xato sahifalari (404/403), narx satrlari, Dialog yopilishi, VIN ogohlantirishi.
// Ishga tushirish:
//   APP_URL=http://localhost:8770 CDP_PORT=9346 node tests/e2e/fix-check.mjs
// Demo seed ma'lumotlariga tayanadi (Cobalt 01A123BC — owner; BYD — buyer).
import fs from 'node:fs';
import path from 'node:path';
import { Browser, USERS, sleep } from './lib.mjs';

const SHOTS = process.env.SHOTS_DIR
    || '/private/tmp/claude-501/-Users-shohbozbekturgunov--claude-desktop2-spares-spare-rQ8SIC/211b5256-104f-4c56-ab9d-13986bbbc468/scratchpad/e2e-fix';
fs.mkdirSync(SHOTS, { recursive: true });
const shot = (b, name) => b.screenshot(path.join(SHOTS, name + '.png'));

const COBALT_VIN = 'XWBJA69V9KA123456';
const TAKEN = 'Bu davlat raqami boshqa mashinada qayd etilgan';

const b = await new Browser({ port: Number(process.env.CDP_PORT || 9346) }).start();

/** Garajdagi mashina sahifasiga o'tadi (VIN yoki model matni bo'yicha havola). */
async function openVehicle(needle) {
    await b.goto('/garage');
    const href = await b.waitFor(`(()=>{const a=[...document.querySelectorAll('a[href*="/garage/vehicles/"]')].find(a=>!a.href.endsWith('/create')&&a.innerText.includes(${JSON.stringify(needle)}));return a?a.getAttribute('href'):null})()`, 15000, 'garajdagi mashina: ' + needle);
    await b.goto(href);
    return href;
}

// ---------------------------------------------------------------- 4. Xato sahifalari (mehmon)
await b.step('404 (mehmon): o\'zbekcha sahifa, "Bosh sahifa" tugmasi', async () => {
    await b.logout();
    const status = await b.goto('/bunday-sahifa-yoq');
    await b.waitText('Sahifa topilmadi');
    const text = await b.text();
    if (status !== 404) throw new Error('status ' + status);
    if (/NOT FOUND/i.test(text)) throw new Error('inglizcha standart matn qolgan');
    if (!text.includes('Bosh sahifa') || text.includes('Garajga qaytish')) throw new Error('tugmalar noto\'g\'ri');
    const problems = await b.health({ allowStatus: [404] });
    if (problems.length) throw new Error(problems.join('; '));
    await shot(b, '404-guest');
});

// ---------------------------------------------------------------- 1 + 9. Raqamni egallash
await b.step('buyer kiradi', async () => (await b.login('garage', USERS.buyer)));

await b.step('1. Raqamni egallash rad etiladi — xato maydon ostida, varaq ochiq qoladi', async () => {
    await openVehicle('BYD');
    await b.eval(`document.querySelector('button[aria-label="Davlat raqamini o‘zgartirish"]').click()`);
    await b.waitFor(`!!document.querySelector('[role=dialog] input')`, 8000, 'raqam varag\'i');
    await b.fill('[role=dialog] input', '01 A 123 BC');
    await b.clickText('Saqlash', '[role=dialog] button');
    await b.waitFor(`[...document.querySelectorAll('[role=dialog] p[id$="-error"]')].some(p=>p.innerText.includes(${JSON.stringify(TAKEN)}))`, 10000, 'maydon ostidagi xato');
    const invalid = await b.eval(`document.querySelector('[role=dialog] input').getAttribute('aria-invalid')`);
    if (invalid !== 'true') throw new Error('input aria-invalid emas');
    await shot(b, 'plate-taken-field-error');
    return 'xato maydon ostida';
});

await b.step('13. Varaq "Yopish" bilan yopiladi (animatsiyaga bog\'liq emas)', async () => {
    await b.eval(`document.querySelector('[role=dialog] button[aria-label="Yopish"]').click()`);
    await b.waitFor(`!document.querySelector('[role=dialog]')`, 3000, 'dialog yopilishi');
    await sleep(400);
    const left = await b.eval(`!!document.querySelector('[data-dialog-state]')`);
    if (left) throw new Error('dialog qobig\'i DOM\'da qolgan');
    const scroll = await b.eval(`document.body.style.overflow`);
    if (scroll === 'hidden') throw new Error('body scroll qulflangan qolgan');
});

await b.step('2. Kirill harfli raqam rad etiladi (jim tashlanmaydi)', async () => {
    await b.eval(`document.querySelector('button[aria-label="Davlat raqamini o‘zgartirish"]').click()`);
    await b.waitFor(`!!document.querySelector('[role=dialog] input')`, 8000);
    await b.fill('[role=dialog] input', '01-Ф-123');
    await b.clickText('Saqlash', '[role=dialog] button');
    await b.waitFor(`[...document.querySelectorAll('[role=dialog] p[id$="-error"]')].some(p=>p.innerText.includes('Davlat raqami formati noto'))`, 10000, 'format xatosi');
    await shot(b, 'plate-cyrillic-error');
    await b.press('Escape');
    await b.waitFor(`!document.querySelector('[role=dialog]')`, 3000, 'Escape bilan yopilish');
});

await b.step('1. Buyer mashinasining raqami o\'zgarmagan', async () => {
    await openVehicle('BYD');
    const text = await b.eval(`document.querySelector('button[aria-label="Davlat raqamini o‘zgartirish"]').innerText`);
    if (text.replace(/\s/g, '').includes('01A123BC')) throw new Error('raqam egallangan: ' + text);
    return text.trim();
});

// ---------------------------------------------------------------- 9. O'ziga topshirish
await b.step('9. O\'ziga topshirish — xato telefon maydoni ostida', async () => {
    // Cobalt'da seed'dan kutilayotgan taklif bor (forma yopiq) — shuning uchun buyer'ning BYD'sida tekshiriladi.
    await openVehicle('BYD');
    await b.clickText('Egalikni topshirish');
    await b.waitFor(`!!document.querySelector('[role=dialog] input[type=tel]')`, 8000, 'topshirish varag\'i');
    await b.type('[role=dialog] input[type=tel]', USERS.buyer.replace('+998', ''));
    await b.eval(`document.querySelector('[role=dialog] form button[type=submit]').click()`);
    await sleep(500);
    await b.eval(`document.querySelector('[role=dialog] form button[type=submit]').click()`);
    await b.waitFor(`[...document.querySelectorAll('[role=dialog] p[id$="-error"]')].some(p=>p.innerText.includes('o\\'zingizga topshirib'))`, 10000, 'telefon maydoni xatosi');
    await shot(b, 'transfer-self-field-error');
    await b.press('Escape');
});

// ---------------------------------------------------------------- 4. Xato sahifalari (kirgan)
await b.step('404 (kirgan): "Garajga qaytish" tugmasi', async () => {
    const status = await b.goto('/garage/vehicles/01ARZ3NDEKTSV4RRFFQ69G5FAV');
    await b.waitText('Sahifa topilmadi');
    if (status !== 404) throw new Error('status ' + status);
    if (!(await b.has('Garajga qaytish'))) throw new Error('"Garajga qaytish" yo\'q');
    const nav = await b.eval(`document.querySelector('header').innerText`);
    if (nav.includes('Kirish')) throw new Error('sarlavhada "Kirish" (umumiy proplar yo\'q)');
    await shot(b, '404-auth');
});

let cobaltHref = null;
await b.step('owner kiradi, Cobalt sahifasi', async () => {
    await b.login('garage', USERS.owner);
    cobaltHref = await openVehicle('Cobalt');
    return cobaltHref;
});

// ---------------------------------------------------------------- 3. Narx satrlari
await b.step('3. Narx satri: soni × birlik narxi = summa, satrlar yig\'indisi = Jami', async () => {
    await b.waitFor(`document.querySelectorAll('article').length > 0`, 20000, 'tashriflar');
    // Barcha kartalarni ochamiz.
    await b.eval(`[...document.querySelectorAll('article button[aria-label="Batafsil"]')].forEach(x=>x.click())`);
    await sleep(900);
    const rows = await b.eval(`[...document.querySelectorAll('article')].map(a=>({prices:[...a.querySelectorAll('[data-item-price]')].map(p=>p.innerText.replace(/\\s+/g,' ').trim()),total:([...a.querySelectorAll('p')].find(p=>p.innerText.trim().startsWith('Jami'))||{}).innerText||null})).filter(r=>r.prices.length)`);
    if (!rows.length) throw new Error('narxli tashrif topilmadi');
    const num = (s) => Number(s.replace(/[^0-9]/g, ''));
    let multi = 0;
    for (const r of rows) {
        let sum = 0;
        for (const p of r.prices) {
            if (p.includes('×')) {
                multi++;
                const m = /^([\d\s.,]+) × ([\d\s]+) = ([\d\s]+) so/.exec(p);
                if (!m) throw new Error('satr formati: ' + p);
                if (Math.round(Number(m[1].replace(/\s/g, '').replace(',', '.')) * num(m[2])) !== num(m[3])) throw new Error('satr hisobi noto\'g\'ri: ' + p);
                sum += num(m[3]);
            } else sum += num(p);
        }
        if (r.total && num(r.total) !== sum) throw new Error(`Jami mos emas: satrlar ${sum}, jami ${r.total}`);
    }
    if (!multi) throw new Error('soni > 1 bo\'lgan satr topilmadi');
    await b.eval(`(()=>{const el=[...document.querySelectorAll('[data-item-price]')].find(e=>e.innerText.includes('×'));el&&el.scrollIntoView({block:'center',behavior:'instant'})})()`);
    await sleep(1200);
    await shot(b, 'price-lines');
    return `${rows.length} tashrif, ${multi} ta ko'p sonli satr; namunа: ${rows.flatMap((r) => r.prices).find((p) => p.includes('×'))}`;
});

// ---------------------------------------------------------------- 4. 403
await b.step('403: begona mashina — o\'zbekcha sahifa', async () => {
    await b.login('garage', USERS.buyer);
    const status = await b.goto(cobaltHref);
    await b.waitText('Bu sahifaga ruxsat yo‘q');
    if (status !== 403) throw new Error('status ' + status);
    const text = await b.text();
    if (/UNAUTHORIZED|FORBIDDEN/.test(text)) throw new Error('inglizcha standart matn qolgan');
    if (!text.includes('Garajga qaytish')) throw new Error('"Garajga qaytish" yo\'q');
    await shot(b, '403-auth');
    // Qorong'i rejim.
    await b.eval(`document.querySelector('[data-theme-toggle]').click()`);
    await sleep(1200);
    await shot(b, '403-auth-toggled');
    await b.eval(`document.querySelector('[data-theme-toggle]').click()`);
    await b.clickText('Garajga qaytish');
    await b.waitFor(`location.pathname === '/garage'`, 8000, 'garajga qaytish');
});

await b.step('404 (Filament yo\'li): mustaqil blade sahifa', async () => {
    const status = await b.goto('/workshop/bunday/sahifa/yoq/zzz');
    const text = await b.text();
    await shot(b, '404-filament-path');
    if (![403, 404].includes(status)) throw new Error('status ' + status);
    if (/NOT FOUND|UNAUTHORIZED/.test(text)) throw new Error('inglizcha standart matn: ' + text.slice(0, 80));
    return `status ${status}: ${text.split('\n').filter(Boolean).slice(1, 3).join(' | ')}`;
});

// ---------------------------------------------------------------- 10 + 12d. VIN
await b.step('10/12d. Mashina qo\'shish: placeholder va demo VIN ogohlantirishsiz', async () => {
    await b.goto('/garage/vehicles/create');
    const ph = await b.eval(`document.querySelector('input[maxlength="17"]').placeholder`);
    if (ph !== 'Masalan: XWB…') throw new Error('placeholder: ' + ph);
    await shot(b, 'vin-placeholder');
    await b.fill('input[maxlength="17"]', COBALT_VIN);
    await sleep(300);
    const text = await b.text();
    if (text.includes('Nazorat belgisi mos emas')) throw new Error('demo VIN uchun ogohlantirish chiqdi');
    if (!text.includes('VIN formati to‘g‘ri')) throw new Error('"VIN formati to\'g\'ri" yo\'q');
    await b.fill('input[maxlength="17"]', '1M8GDM9A0KP042788');
    await sleep(300);
    if (!(await b.has('Nazorat belgisi mos emas'))) throw new Error('NA VIN uchun ogohlantirish chiqmadi');
});

await b.step('5. Band VIN: toast va karta matni bir xil', async () => {
    await b.goto('/garage/vehicles/create');
    await b.fill('input[maxlength="17"]', COBALT_VIN);
    const set = async (label, value) => b.eval(`(()=>{const l=[...document.querySelectorAll('label')].find(l=>l.innerText.trim()===${JSON.stringify(label)});const el=document.getElementById(l.htmlFor);Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set.call(el,${JSON.stringify(value)});el.dispatchEvent(new Event('input',{bubbles:true}));return true})()`);
    await set('Marka', 'Chevrolet'); await set('Model', 'Cobalt'); await set('Ishlab chiqarilgan yil', '2019'); await set('Rang', 'Oq');
    await b.clickText('Garajga qo‘shish');
    await b.waitFor(`!!document.querySelector('[data-vin-taken]')`, 10000, 'band VIN kartasi');
    const card = await b.eval(`document.querySelector('[data-vin-taken]').innerText.trim()`);
    if (!card.includes('«Egalikni topshirish»')) throw new Error('karta matni: ' + card);
    if (/da['‘’ʻ]vo/i.test(await b.text())) throw new Error('"da\'vo" va\'dasi qolgan');
    await shot(b, 'vin-taken');
    return card.slice(0, 90) + '…';
});

await b.finish();
