// AvtoPasport E2E — USTA (mechanic) va USTAXONA ADMINI rollari (Filament /workshop paneli).
// Ishga tushirish:
//   APP_URL=http://localhost:8770 CDP_PORT=9342 node tests/e2e/roles-workshop.mjs
//   ONLY=find,wizard node ...   — faqat tanlangan bo‘limlar (holat SHOTS/state.json da saqlanadi)
// Yozuvlar faqat "Turbo Servis" da va shu spec yaratgan YANGI mashinalarda yaratiladi.
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { Browser, USERS, BASE, sleep } from './lib.mjs';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const SHOTS = process.env.SHOTS_DIR
    || '/private/tmp/claude-501/-Users-shohbozbekturgunov--claude-desktop2-spares-spare-rQ8SIC/211b5256-104f-4c56-ab9d-13986bbbc468/scratchpad/e2e-workshop';
fs.mkdirSync(SHOTS, { recursive: true });
const STATE_FILE = path.join(SHOTS, 'state.json');
const S = fs.existsSync(STATE_FILE) ? JSON.parse(fs.readFileSync(STATE_FILE, 'utf8')) : {};
const save = () => fs.writeFileSync(STATE_FILE, JSON.stringify(S, null, 2));
const ONLY = (process.env.ONLY || '').split(',').map((s) => s.trim()).filter(Boolean);
const want = (name) => ONLY.length === 0 || ONLY.includes(name);

const T = '/workshop/turbo-servis';
const P = '/workshop/avto-usta-pro';
const COBALT = 'XWBJA69V9KA123456';
const GENTRA = 'XWBJF69V0MA654321';
const BYD = 'LGXCE4CB3R0123457';

// ---------- yordamchilar ----------
const sql = (q) => execFileSync('docker', ['compose', 'exec', '-T', 'postgres', 'psql', '-U', 'avtopasport', '-d', 'avtopasport', '-tAc', q],
    { cwd: ROOT, encoding: 'utf8' }).trim();
const J = JSON.stringify;

/** ISO 3779 check digit bilan to‘g‘ri VIN. */
function makeVin(prefix = 'XWB') {
    const chars = 'ABCDEFGHJKLMNPRSTUVWXYZ0123456789';
    const tr = { A: 1, B: 2, C: 3, D: 4, E: 5, F: 6, G: 7, H: 8, J: 1, K: 2, L: 3, M: 4, N: 5, P: 7, R: 9, S: 2, T: 3, U: 4, V: 5, W: 6, X: 7, Y: 8, Z: 9 };
    const w = [8, 7, 6, 5, 4, 3, 2, 10, 0, 9, 8, 7, 6, 5, 4, 3, 2];
    let v = prefix;
    while (v.length < 17) v += v.length >= 11 ? String(Math.floor(Math.random() * 10)) : chars[Math.floor(Math.random() * chars.length)];
    const a = v.split('');
    const sum = a.reduce((s, c, i) => s + (/\d/.test(c) ? Number(c) : tr[c]) * w[i], 0) % 11;
    a[8] = sum === 10 ? 'X' : String(sum);
    return a.join('');
}

const b = await new Browser().start();
// CDP buyrug‘i javobsiz qolsa (masalan sahifa JS dialogi bilan bloklanganda) test osilib qolmasligi uchun vaqt chegarasi.
{
    const send = b.send.bind(b);
    b.send = (method, params = {}) => Promise.race([
        send(method, params),
        new Promise((_, rej) => setTimeout(() => rej(new Error('CDP javob bermadi (60s): ' + method + ' ' + JSON.stringify(params).slice(0, 80))), 60000)),
    ]);
}
const shot = (name) => b.screenshot(path.join(SHOTS, name + '.png'));
// Yiqilgan qadamda avtomatik skrinshot + oxirgi tarmoq javoblari (diagnostika uchun).
const net = [];
const dialogs = [];
{
    const orig = b.ws.onmessage;
    b.ws.onmessage = (e) => {
        const m = JSON.parse(e.data);
        if (m.method === 'Network.responseReceived' && (m.params.type === 'Document' || /livewire\/update/.test(m.params.response.url))) { net.push(m.params.response.status + ' ' + m.params.response.url.replace(BASE, '').slice(0, 60)); if (net.length > 6) net.shift(); }
        // Brauzerning JS dialoglari (confirm/beforeunload — Filament "saqlanmagan o‘zgarishlar" ogohlantirishi) headless'da
        // sahifani bloklaydi: avtomatik qabul qilamiz va matnini yozib qo‘yamiz.
        if (m.method === 'Page.javascriptDialogOpening') {
            dialogs.push(`${m.params.type}: ${m.params.message || '(brauzerning standart matni)'}`);
            b.send('Page.handleJavaScriptDialog', { accept: true }).catch(() => {});
        }
        if (m.method === 'Network.loadingFailed' && !m.params.canceled) { net.push('FAILED ' + m.params.errorText); if (net.length > 6) net.shift(); }
        orig(e);
    };
    const step = b.step.bind(b); let failN = 0;
    b.step = async (name, fn) => {
        const before = b.results.length;
        await step(name, fn);
        const last = b.results[b.results.length - 1];
        if (b.results.length > before && !last.ok) {
            const f = 'fail-' + String(++failN).padStart(2, '0');
            try { await shot(f); console.log(`     ↳ ${f}.png · yo‘l ${await b.path()} · tarmoq: ${net.join(' | ')} · konsol: ${b.consoleErrors.slice(-2).join(' | ').slice(0, 200)}`); } catch {}
        }
    };
}
const mainText = () => b.eval(`(document.querySelector('main')||document.body).innerText`);
const id = (s) => `[id=${J(s)}]`;
const vis = (sel) => b.eval(`[...document.querySelectorAll(${J(sel)})].some(e=>e.offsetParent!==null)`);
/** Ko‘rinadigan tugma/havola bormi (aniq matn bo‘yicha). */
const hasButton = (text, scope = 'body') => b.eval(`[...document.querySelectorAll(${J(scope)}+' button,'+${J(scope)}+' a,'+${J(scope)}+' [role=menuitem]')].some(e=>e.offsetParent!==null&&(e.innerText||'').trim()===${J(text)})`);
const notifText = () => b.eval(`[...document.querySelectorAll('.fi-no-notification')].map(e=>e.innerText.trim()).join(' || ')`);
const closeNotifs = () => b.eval(`document.querySelectorAll('.fi-no-notification-close-btn').forEach(x=>x.click())`);
const fieldErrors = () => b.eval(`[...document.querySelectorAll('.fi-fo-field-wrp-error-message, .fi-sc-wizard [data-validation-error]')].filter(e=>e.offsetParent!==null).map(e=>e.innerText.trim()).join(' || ')`);
const modalOpen = () => vis('.fi-modal-window');

/**
 * Haqiqiy sichqoncha bosishi (CDP Input.dispatchMouseEvent) — ko‘rinadigan, matni mos eng qisqa element markaziga.
 * lib.clickText (el.click()) Livewire SPA yo‘naltirishidan keyin ba'zan amal tugmasini ishga tushirmaydi (test artefakti),
 * haqiqiy foydalanuvchi bosishi esa ishlaydi — shuning uchun shu yordamchi ishlatiladi.
 */
async function click(text, selector = 'button, a, [role=button], [role=menuitem], label') {
    const r = await b.eval(`(()=>{const t=${J(text)};const els=[...document.querySelectorAll(${J(selector)})].filter(e=>e.offsetParent!==null&&(e.innerText||e.textContent||'').trim().includes(t));const el=els.sort((a,b)=>(a.innerText||'').length-(b.innerText||'').length)[0];if(!el)return null;el.scrollIntoView({block:'center'});const q=el.getBoundingClientRect();const x=q.x+q.width/2,y=q.y+q.height/2;const top=document.elementFromPoint(x,y);const hit=!!top&&(el===top||el.contains(top));if(!hit)el.click();return {x,y,hit,cover:hit?null:(top?top.className.toString().slice(0,60):'null')}})()`);
    if (!r) throw new Error('Element topilmadi: "' + text + '"');
    if (r.hit) { for (const type of ['mousePressed', 'mouseReleased']) await b.send('Input.dispatchMouseEvent', { type, x: r.x, y: r.y, button: 'left', clickCount: 1 }); }
    else covered.push(text + ' ← ' + r.cover);
    await sleep(500);
}
const covered = [];
/**
 * Ochiq modal/dropdown/panelni yopadi. DIQQAT: lib.press('Escape') ishlatilmaydi — headless Chrome'da CDP orqali yuborilgan
 * Escape sahifani `visibilityState: hidden` holatiga o‘tkazadi, shundan keyin requestAnimationFrame to‘xtaydi va Filament
 * modallari (Alpine x-transition) umuman ochilmaydi (server modalni qaytaradi, lekin ekranda chiqmaydi) — test artefakti.
 */
async function dismiss() {
    const r = await b.eval(`(()=>{const m=[...document.querySelectorAll('.fi-modal-window')].filter(e=>e.offsetParent!==null).pop();if(m){const x=[...m.querySelectorAll('button')].find(e=>e.offsetParent!==null&&/^Bekor qilish$/.test(e.innerText.trim()))||m.querySelector('.fi-modal-close-btn');if(x){x.click();return 'modal'}}document.body.dispatchEvent(new MouseEvent('mousedown',{bubbles:true}));document.body.dispatchEvent(new MouseEvent('click',{bubbles:true}));return 'outside'})()`);
    await sleep(600);
    return r;
}
const T0 = Date.now(); const ts = () => ((Date.now() - T0) / 1000).toFixed(0) + 's';
const waitRows = () => b.waitFor(`document.querySelectorAll('main tbody tr').length>0||/Hali tashrif yo‘q|Natija yo‘q|yo‘q/.test((document.querySelector('main .fi-ta-empty-state')||{innerText:''}).innerText)`, 40000, 'jadval qatorlari');
/** Jadvalda "har bir sahifaga" sonini o‘zgartiradi (haqiqiy select orqali). */
async function perPage(n) {
    // "Hammasi" varianti bo‘lsa — shu (har ishga tushirish yangi yozuv qo‘shadi, 50 dan oshib ketishi mumkin).
    const ok = await b.eval(`(()=>{const sel=[...document.querySelectorAll('main select')].find(x=>[...x.options].some(o=>o.value==='10'));if(!sel)return false;const all=[...sel.options].find(o=>o.value==='all');const v=all?'all':'${n}';if(![...sel.options].some(o=>o.value===v))return false;sel.value=v;sel.dispatchEvent(new Event('change',{bubbles:true}));return true})()`);
    await sleep(ok ? 2200 : 300);
    return ok;
}
const waitModal = () => b.waitFor(`[...document.querySelectorAll('.fi-modal-window')].some(e=>e.offsetParent!==null)`, 40000, 'modal');
const waitNoModal = () => b.waitFor(`![...document.querySelectorAll('.fi-modal-window')].some(e=>e.offsetParent!==null)`, 40000, 'modal yopilishi');
const waitIdle = async () => { await sleep(350); await b.waitFor(`!document.querySelector('[wire\\\\:loading][style*="display: inline"], .fi-loading-indicator:not([style*="display: none"])')||true`, 3000).catch(() => {}); await sleep(450); };
/** Modal ichidagi tugmani bosadi. */
/** Brauzerning HTML5 validatsiyasini o‘chiradi — server validatsiyasini sinash uchun. */
const noValidate = () => b.eval(`document.querySelectorAll('form').forEach(f=>f.noValidate=true)`);
const clickModal = (text) => click(text, '.fi-modal-window button');
const health = async (name, opts) => { const p = await b.health(opts); b.check('sog‘lomlik: ' + name, p.length === 0, p.join('; ')); };
/** Sahifadagi ko‘rinadigan inglizcha qoldiqlarni izlaydi (qo‘pol evristika). */
const EN = /\b(Create|Edit|Delete|Save changes|Cancel|Search|Loading|Next|Previous|Submit|Actions|No records|Showing|results|Select an option|Upload|Drag & Drop|Browse|Close|Confirm|Are you sure|January|February|March|April|August|September|October|November|December|Monday|Tuesday|Sign out|Dashboard|Notifications|Mark all as read|Clear|Remove|required|must be|field is)\b/g;
const english = async () => [...new Set(((await b.text()).match(EN) || []))];

/** Filament custom Select: tugma id'si bo‘yicha ochib, variantni matni bo‘yicha tanlaydi. */
async function pickSelect(btnId, optionText, { search = null } = {}) {
    await b.eval(`(()=>{const e=document.querySelector(${J(id(btnId))});e.scrollIntoView({block:'center'});e.click();return true})()`);
    await sleep(500);
    if (search !== null) {
        await b.eval(`(()=>{const w=document.querySelector(${J(id(btnId))}).closest('.fi-select-input');const i=w.querySelector('input.fi-input, input[type=search], input[type=text]');i.focus();return true})()`);
        await b.send('Input.insertText', { text: search });
        await sleep(1800);
    }
    const ok = await b.waitFor(`(()=>{const w=document.querySelector(${J(id(btnId))}).closest('.fi-select-input');const o=[...w.querySelectorAll('[role=option]')].filter(e=>e.offsetParent!==null&&e.innerText.trim().includes(${J(optionText)}))[0];if(!o)return false;o.scrollIntoView({block:'center'});o.click();return true})()`, 8000, 'variant: ' + optionText);
    await sleep(600);
    return ok;
}
const selectOptions = (btnId) => b.eval(`(()=>{const w=document.querySelector(${J(id(btnId))}).closest('.fi-select-input');return [...w.querySelectorAll('[role=option]')].filter(e=>e.offsetParent!==null).map(e=>e.innerText.trim())})()`);

async function findVehicle(q, base = T) {
    await b.goto(base + '/find-vehicle');
    await b.fill('.ap-find-input input', q);
    await b.eval(`document.querySelector('form.ap-find-row button[type=submit]').click()`);
    await b.waitFor(`/Mashina topilmadi|Tashrif ochish|Tarix yopiq|Xizmat tarixi/.test(document.querySelector('main').innerText)`, 15000, 'qidiruv natijasi: ' + q);
    await sleep(400);
    return mainText();
}

/** FindVehicle "topilmadi" holatidan yangi pasport modalini ochib to‘ldiradi va yuboradi. */
async function createPassport(query, f) {
    await findVehicle(query);
    await click('Yangi pasport yaratish');
    await waitModal(); await sleep(600);
    for (const [k, v] of Object.entries(f)) await b.fill(id('mountedActionSchema0.' + k), v);
    await clickModal('Yaratish');
    await sleep(2500);
}


// ---------- tashrif wizard yordamchilari ----------
const wire = (expr) => b.eval(`(async()=>{const c=Livewire.all().find(c=>c.el.closest('main')&&c.snapshot.data.data!==undefined)||Livewire.all().find(c=>c.el.closest('main'));return await (${expr})(c.$wire)})()`);
const itemKeys = () => b.eval(`[...document.querySelectorAll('[id^="form.items."][id$=".description"],[id^="mountedActionSchema0.items."][id$=".description"]')].map(e=>e.id.split('.').slice(-2)[0])`);
const itemPrefix = () => b.eval(`document.querySelector('[id^="mountedActionSchema0.items."]')?'mountedActionSchema0.items.':'form.items.'`);
async function fillItem(key, f) {
    const pre = await itemPrefix();
    if (f.category) await pickSelect(pre + key + '.category', f.category);
    if (f.action) await pickSelect(pre + key + '.action', f.action);
    for (const k of ['description', 'part_name', 'part_number', 'quantity', 'price']) if (f[k] !== undefined) await b.fill(id(pre + key + '.' + k), f[k]);
}
const repeaterBtn = (title, nth = 0) => b.eval(`(()=>{const e=[...document.querySelectorAll('.fi-fo-repeater button')].filter(x=>x.offsetParent!==null&&x.title===${J(title)})[${nth}];if(!e)return false;e.scrollIntoView({block:'center'});e.click();return true})()`);
const wizardNext = async () => { await click('Keyingi', 'main button'); await sleep(1800); };
const activeStep = () => b.eval(`(document.querySelector('.fi-sc-wizard-header-step.fi-active')||{innerText:''}).innerText.trim().split('\\n')[0]`);
/** FilePond inputiga ixtiyoriy turdagi fayl qo‘yadi. kind: 'jpg' | 'png' | 'txt' | 'pdf' | 'fakejpg' (matn, .jpg nomi bilan) */
async function attachFile(nth, name, kind = 'jpg') {
    return b.eval(`(async()=>{
        const inputs=[...document.querySelectorAll('main input[type=file], .fi-modal-window input[type=file]')];const i=inputs[${nth}];if(!i)return 'input yo‘q ('+inputs.length+')';
        let f;const kind=${J(kind)},name=${J(name)};
        if(kind==='jpg'||kind==='png'){const c=document.createElement('canvas');c.width=1000;c.height=700;const g=c.getContext('2d');g.fillStyle='#cfe8dc';g.fillRect(0,0,1000,700);g.fillStyle='#123';g.font='48px sans-serif';g.fillText(name,60,200);const bl=await new Promise(r=>c.toBlob(r,kind==='png'?'image/png':'image/jpeg',0.9));f=new File([bl],name,{type:bl.type});}
        else if(kind==='txt'){f=new File(['bu oddiy matn fayli'],name,{type:'text/plain'});}
        else if(kind==='fakejpg'){f=new File(['<?php echo 1; ?> bu rasm emas'],name,{type:'image/jpeg'});}
        else if(kind==='pdf'){f=new File(['%PDF-1.4\\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\\ntrailer<</Root 1 0 R>>\\n%%EOF'],name,{type:'application/pdf'});}
        const dt=new DataTransfer();dt.items.add(f);i.files=dt.files;i.dispatchEvent(new Event('change',{bubbles:true}));return true})()`);
}
const pondState = () => b.eval(`[...document.querySelectorAll('.filepond--item')].map(e=>(e.querySelector('.filepond--file-info-main')?.innerText||'')+':'+(e.querySelector('.filepond--file-status-main')?.innerText||'')+'/'+(e.getAttribute('data-filepond-item-state')||'')).join(' | ')`);
const waitUploads = (n) => b.waitFor(`[...document.querySelectorAll('.filepond--item')].filter(e=>e.getAttribute('data-filepond-item-state')==='processing-complete').length>=${n}`, 30000, n + ' ta fayl yuklanishi');
const lastVisit = (where = '1=1') => sql(`select public_id||'|'||status||'|'||odometer_km||'|'||visit_date||'|'||created_by_user_id from service_visits where ${where} order by id desc limit 1`).split('|');

{
    const goto = b.goto.bind(b);
    b.goto = async (u) => {
        const st = await goto(u);
        if (await b.eval(`document.visibilityState`).catch(() => 'visible') === 'hidden') { await b.send('Page.bringToFront').catch(() => {}); await sleep(200); console.log('     (!) sahifa "hidden" holatda edi — bringToFront: ' + await b.eval(`document.visibilityState`)); }
        return st;
    };
}
const visitRow = (pid, cols) => sql(`select ${cols} from service_visits v where public_id='${pid}'`);
let currentUser = null;
/**
 * Sessiyalar foydalanuvchi bo‘yicha saqlanadi (cookie jar, roles-admin.mjs dagi kabi): Filament login sahifasining o‘z
 * limiti bor (IP bo‘yicha 5 urinish/daqiqa) — har rol almashganda qayta kirish 5-bo‘limda "Kutish vaqti tugadi: kirish"
 * kaskadini berardi. Bitta sessiya ('web' guard) ham /workshop, ham /garage uchun amal qiladi.
 * Cookie'ni tozalaydigan joylarda (b.logout, ro‘yxatdan o‘tish) `forgetSession()` chaqiriladi.
 */
const jar = new Map();
async function loginAs(key, panel = 'workshop') {
    // Avval bo‘sh sahifa: aks holda ochiq turgan panel sahifasi cookie tozalangach Livewire so‘rovida 419 oladi
    // ("This page has expired" confirm) va login'dan keyingi "intended" URL'ni buzadi. Fon so‘rovlari (polling)
    // cookie'ni qayta yozib sessiyalarni aralashtirmasligi uchun ham.
    await b.send('Page.navigate', { url: 'about:blank' }); await sleep(300);
    const home = panel === 'garage' ? '/garage' : '/' + panel;
    if (currentUser !== null) jar.set(currentUser, (await b.send('Network.getAllCookies')).cookies);
    await b.send('Network.clearBrowserCookies');
    if (jar.has(key)) {
        await b.send('Network.setCookies', { cookies: jar.get(key).map(({ name, value, domain, path, secure, httpOnly, sameSite, expires }) => ({ name, value, domain, path, secure, httpOnly, ...(sameSite ? { sameSite } : {}), ...(expires > 0 ? { expires } : {}) })) });
        await b.goto(home);
        const p = await b.path();
        if (!/\/login\b/.test(p)) { currentUser = key; return p; }
        jar.delete(key);
        await b.send('Page.navigate', { url: 'about:blank' }); await sleep(300);
        await b.send('Network.clearBrowserCookies');
    }
    currentUser = null;
    const p = await b.login(panel, USERS[key] || key);
    currentUser = key;
    return p;
}
/** Mehmon holati: joriy sessiya jar'da saqlanadi (keyin qayta kirish shart emas), cookie'lar tozalanadi. */
async function guestMode() {
    await b.send('Page.navigate', { url: 'about:blank' }); await sleep(300);
    if (currentUser !== null) jar.set(currentUser, (await b.send('Network.getAllCookies')).cookies);
    currentUser = null;
    await b.logout();
}

// =====================================================================================
// 1. USTA: mashinani topish, pasport yaratish, tarix ko‘rinishi, grant kodi
// =====================================================================================
if (want('find')) {
    console.log('\n=== 1. USTA: mashinani topish ===');
    await b.step('usta kiradi → Turbo Servis paneli', async () => {
        const p = await loginAs('turboMechanic');
        if (p !== T) throw new Error('yo‘l: ' + p);
        return p;
    });
    await health('dashboard (usta)');
    await shot('01-dashboard-mechanic');

    await b.step('VIN bo‘yicha topish (Cobalt)', async () => {
        const t = await findVehicle(COBALT);
        if (!t.includes('Chevrolet Cobalt, 2019')) throw new Error(t.slice(0, 200));
    });
    await b.step('VIN kichik harf + bo‘shliq bilan topiladi', async () => {
        const t = await findVehicle('  xwbja69v9ka123456 ');
        if (!t.includes('Chevrolet Cobalt')) throw new Error('topilmadi');
    });
    await b.step('joriy davlat raqami bo‘yicha (BYD 01Z777ZZ)', async () => {
        const t = await findVehicle('01Z777ZZ');
        if (!t.includes('BYD Song Plus')) throw new Error('topilmadi');
    });
    await b.step('davlat raqami bo‘shliq/kichik harf bilan (01 z 777 zz)', async () => {
        const t = await findVehicle('01 z 777 zz');
        if (!t.includes('BYD Song Plus')) throw new Error('topilmadi: ' + t.slice(-200));
    });
    await b.step('grant\'siz egali mashina (Cobalt): "Tarix yopiq", boshqa ustaxona yozuvlari yo‘q', async () => {
        const t = await findVehicle(COBALT);
        if (!t.includes('Tarix yopiq')) throw new Error('Tarix yopiq yo‘q');
        if (/Avto Usta Pro|36 900|34 100|68 400/.test(t)) throw new Error('boshqa ustaxona ma\'lumoti sizib chiqdi');
        if (!t.includes('Ruxsat kodini kiritish')) throw new Error('Ruxsat kodini kiritish tugmasi yo‘q');
    });
    await shot('02-find-cobalt-closed');
    await health('find-vehicle (Cobalt)');
    await b.step('grant\'siz mashinada O‘Z ustaxonasi yozuvlari FindVehicle\'da ko‘rinadi', async () => {
        const t = await mainText();
        // Turbo Servis'ning Cobalt'dagi 3 ta tasdiqlangan yozuvi: 18 200, 27 500, 52 300 km
        if (!/18 200|27 500|52 300/.test(t)) throw new Error('FindVehicle sahifasida o‘z ustaxonasining 3 ta yozuvi ko‘rsatilmaydi (faqat "Tarix yopiq")');
    });
    await b.step('grant\'siz mashinada O‘Z ustaxonasi yozuvlari "Mashinalar → Ko‘rish" da ko‘rinadi', async () => {
        const pid = sql(`select public_id from vehicles where vin='${COBALT}'`);
        await b.goto(`${T}/vehicles/${pid}`); await sleep(800);
        const t = await mainText();
        if (/Avto Usta Pro|36 900|34 100|68 400/.test(t)) throw new Error('boshqa ustaxona ma\'lumoti sizib chiqdi');
        if (!/18 200|27 500|14\.03\.2023/.test(t)) throw new Error('mashina sahifasida o‘z yozuvlari ro‘yxati yo‘q: ' + t.replace(/\n+/g, ' | ').slice(0, 300));
    });
    await shot('03-vehicle-view-cobalt');
    await b.step('grant\'siz mashinada o‘z yozuvlari "Tashriflar" jadvalida ko‘rinadi', async () => {
        // Jadval sana bo‘yicha kamayish tartibida, 10 tadan: 2023-yilgi yozuvlar 2-sahifada — VIN bo‘yicha qidiramiz.
        await b.goto(T + '/visits?search=' + COBALT); await waitRows(); await sleep(800);
        const t = await mainText();
        if (!t.includes('18 200 km') || !t.includes('52 300 km')) throw new Error('jadvalda yo‘q');
        if (/36 900|34 100|68 400|41 500|49 800/.test(t)) throw new Error('boshqa ustaxona yozuvi jadvalda');
    });
    await b.step('aktiv grant\'li mashina (BYD): tarix ochiq', async () => {
        const t = await findVehicle(BYD);
        if (!t.includes('Xizmat tarixi') || t.includes('Tarix yopiq')) throw new Error('tarix yopiq');
    });

    // --- topilmadi → yangi pasport ---
    await b.step('mavjud bo‘lmagan VIN → "Mashina topilmadi" + "Yangi pasport yaratish"', async () => {
        const t = await findVehicle('ZZZ999');
        if (!t.includes('Mashina topilmadi') || !t.includes('Yangi pasport yaratish')) throw new Error(t.slice(-200));
    });
    await b.step('yangi pasport: bo‘sh forma → brauzer majburiy maydonlarni to‘xtatadi', async () => {
        await click('Yangi pasport yaratish'); await waitModal(); await sleep(500);
        await b.fill(id('mountedActionSchema0.plate'), '');
        const invalid = await b.eval(`[...document.querySelectorAll('.fi-modal-window input:invalid')].map(e=>e.id.split('.').pop()).join(',')`);
        await clickModal('Yaratish'); await sleep(1200);
        if (!(await modalOpen())) throw new Error('modal yopilib ketdi');
        for (const f of ['vin', 'brand', 'model', 'year', 'color']) if (!invalid.includes(f)) throw new Error(f + ' majburiy emas');
        return invalid;
    });
    await b.step('yangi pasport: bo‘sh forma (brauzer validatsiyasi chetlab o‘tilganda) → server xatolari', async () => {
        await noValidate();
        await clickModal('Yaratish'); await sleep(2000);
        const e = await fieldErrors();
        if (!(await modalOpen())) throw new Error('modal yopilib ketdi');
        if ((e.match(/\|\|/g) || []).length < 4) throw new Error('5 ta xato kutilgan: ' + e);
        S.emptyFormErrors = e;
        return e.slice(0, 200);
    });
    await b.step('yangi pasport: noto‘g‘ri VIN (16 belgi) rad etiladi', async () => {
        await b.fill(id('mountedActionSchema0.vin'), 'XWBJA69V9KA12345');
        await b.fill(id('mountedActionSchema0.brand'), 'Chevrolet'); await b.fill(id('mountedActionSchema0.model'), 'Spark');
        await b.fill(id('mountedActionSchema0.year'), '2020'); await b.fill(id('mountedActionSchema0.color'), 'Qora');
        await clickModal('Yaratish'); await sleep(1800);
        const e = await fieldErrors();
        if (!(await modalOpen()) || !e) throw new Error('rad etilmadi');
        return e.slice(0, 160);
    });
    await b.step('yangi pasport: VIN ichida ruxsat etilmagan belgi rad etiladi', async () => {
        await b.fill(id('mountedActionSchema0.vin'), 'XWBJA69V9K#12345Y');
        await clickModal('Yaratish'); await sleep(1800);
        const e = await fieldErrors();
        if (!(await modalOpen()) || !/lotin harflari/.test(e)) throw new Error('kutilgan xabar yo‘q: ' + e);
        return e.slice(0, 160);
    });
    await b.step('yangi pasport: yil 1979 va joriy+2 rad etiladi', async () => {
        const vin = makeVin();
        await b.fill(id('mountedActionSchema0.vin'), vin);
        await b.fill(id('mountedActionSchema0.year'), '1979');
        await noValidate();
        await clickModal('Yaratish'); await sleep(1800);
        const e1 = await fieldErrors();
        await b.fill(id('mountedActionSchema0.year'), String(new Date().getFullYear() + 2));
        // Livewire javobidagi morph <form> dagi `novalidate` ni olib tashlaydi — aks holda brauzer (max=joriy+1) yuborishni
        // to‘xtatadi va e2 da eski "1980" xatosi qolib ketadi (test artefakti).
        await noValidate();
        await clickModal('Yaratish'); await sleep(1800);
        const e2 = await fieldErrors();
        if (!(await modalOpen()) || !/1980/.test(e1) || !e2 || /1980/.test(e2)) throw new Error(`rad etilmadi: "${e1}" / "${e2}"`);
        if (Number(sql(`select count(*) from vehicles where vin='${vin}'`)) !== 0) throw new Error('noto‘g‘ri yil bilan yaratildi');
        return e1.slice(0, 80) + ' / ' + e2.slice(0, 80);
    });
    await b.step('yangi pasport: band VIN (Cobalt) rad etiladi', async () => {
        await b.fill(id('mountedActionSchema0.vin'), COBALT);
        await b.fill(id('mountedActionSchema0.year'), '2020');
        await clickModal('Yaratish'); await sleep(2200);
        const n = await notifText(); const e = await fieldErrors();
        if (Number(sql(`select count(*) from vehicles where vin='${COBALT}'`)) !== 1) throw new Error('dublikat yaratildi');
        if (!/band|mavjud|bor/i.test(n + e)) throw new Error(`tushunarli xabar yo‘q: notif="${n}" err="${e}"`);
        S.takenVinMsg = (n + ' ' + e).trim();
        return S.takenVinMsg.slice(0, 160);
    });
    await shot('06-passport-taken-vin');
    await closeNotifs();

    await b.step('yangi pasport: to‘g‘ri VIN → egasiz pasport yaratiladi', async () => {
        if (S.vehA && sql(`select count(*) from vehicles where public_id='${S.vehA}'`) === '1') return 'oldingi ishga tushirishda yaratilgan: ' + S.vinA;
        S.vinA = makeVin(); S.plateA = '01T' + String(Math.floor(100 + Math.random() * 899)) + 'QA';
        await createPassport(S.vinA, { brand: 'Chevrolet', model: 'Tracker', year: '2023', color: 'Kulrang', plate: S.plateA, engine: '1.2 Turbo' });
        await b.waitText('Chevrolet Tracker, 2023');
        const row = sql(`select status, created_by_workshop_id, created_by_user_id from vehicles where vin='${S.vinA}'`);
        if (row !== 'unclaimed|1|4') throw new Error('DB: ' + row);
        const own = sql(`select count(*) from ownerships o join vehicles v on v.id=o.vehicle_id where v.vin='${S.vinA}'`);
        if (own !== '0') throw new Error('egalik yozuvi yaratilgan');
        S.vehA = sql(`select public_id from vehicles where vin='${S.vinA}'`);
        save();
        return S.vinA + ' / ' + S.plateA;
    });
    await shot('07-passport-created');
    await b.step('yangi pasport: VIN prefill (qidiruvdagi to‘g‘ri VIN formaga tushadi) + kichik harf → UPPER', async () => {
        if (S.vehB && sql(`select count(*) from vehicles where public_id='${S.vehB}'`) === '1') return 'oldingi ishga tushirishda yaratilgan: ' + S.vinB;
        const vin = makeVin('LGX');
        await findVehicle(vin.toLowerCase());
        await click('Yangi pasport yaratish'); await waitModal(); await sleep(600);
        const pre = await b.eval(`document.querySelector(${J(id('mountedActionSchema0.vin'))}).value`);
        if (pre !== vin) throw new Error('prefill: ' + pre);
        await b.fill(id('mountedActionSchema0.vin'), vin.toLowerCase());
        for (const [k, v] of Object.entries({ brand: 'BYD', model: 'Chazor', year: '2024', color: 'Oq' })) await b.fill(id('mountedActionSchema0.' + k), v);
        await clickModal('Yaratish'); await b.waitText('BYD Chazor, 2024');
        if (sql(`select vin from vehicles where vin='${vin}'`) !== vin) throw new Error('UPPER saqlanmadi');
        S.vinB = vin; S.vehB = sql(`select public_id from vehicles where vin='${vin}'`); save();
        const t = await mainText();
        if (!t.includes('Egasiz')) throw new Error('holat Egasiz emas');
        if (!t.includes('Hali tashrif yo‘q')) throw new Error('bo‘sh tarix holati yo‘q');
        return vin;
    });
    await b.step('check-digit mos kelmaydigan VIN: faqat ogohlantirish (FR-2.1), yaratish mumkin', async () => {
        // FR-2.1: nazorat belgisi faqat Shimoliy Amerika VIN'larida (WMI 1–5) tekshiriladi — JTD (Yaponiya) emas.
        let vin = makeVin('1G1'); const a = vin.split(''); a[8] = a[8] === '5' ? '6' : '5'; vin = a.join('');
        await createPassport(vin, { vin, brand: 'Chevrolet', model: 'Malibu', year: '2018', color: 'Qizil' });
        const n = await notifText(); const t = await b.text();
        const created = sql(`select count(*) from vehicles where vin='${vin}'`) === '1';
        S.vinBadCheck = vin; S.badCheckMsg = n; save();
        if (!created) throw new Error('yaratilmadi: ' + n + ' ' + (await fieldErrors()));
        if (!/nazorat|check|tekshir/i.test(n + t)) throw new Error('yaratildi, lekin check-digit ogohlantirishi ko‘rsatilmadi (notif: "' + n + '")');
        return n.slice(0, 160);
    });
    await shot('08-passport-bad-checkdigit');
    await closeNotifs();
    await b.step('yaratilgan mashina yangi raqami bo‘yicha topiladi', async () => {
        const t = await findVehicle(S.plateA);
        const dups = sql(`select count(*) from vehicle_plates where plate='${S.plateA}' and valid_to is null`);
        if (!t.includes('Chevrolet Tracker')) throw new Error(dups === '1' ? 'topilmadi' : `raqam bo‘yicha qidiruv asl mashina (Tracker) o‘rniga boshqasini qaytardi — shu raqam ${dups} ta mashinada aktiv (dublikat raqam xatosi oqibati)`);
    });
    await b.step('band davlat raqami (boshqa mashinaning AKTIV raqami) bilan ikkinchi pasport rad etiladi', async () => {
        const vin = makeVin('KNA');
        await createPassport(vin, { vin, brand: 'Kia', model: 'K5', year: '2022', color: 'Qora', plate: S.plateA });
        const n = await notifText(); const e = await fieldErrors();
        const dup = sql(`select count(*) from vehicle_plates where plate='${S.plateA}' and valid_to is null`);
        S.dupPlate = { vin, n, e, dup }; save();
        if (dup !== '1') {
            const t = await findVehicle(S.plateA);
            throw new Error(`aktiv raqam ${S.plateA} ikkinchi mashinaga ham berildi (aktiv yozuvlar: ${dup}); endi raqam bo‘yicha qidiruv ${t.includes('Kia K5') ? 'YANGI (Kia K5)' : 'eski'} mashinani qaytaradi`);
        }
        return (n + e).slice(0, 160);
    });
    await closeNotifs();

    // --- grant kodi ---
    await b.step('ruxsat kodi sahifasi: FindVehicle\'dan VIN bilan ochiladi', async () => {
        await findVehicle(COBALT);
        await click('Ruxsat kodini kiritish'); await b.waitText('6 xonali kod'); await sleep(600);
        const v = await b.eval(`document.querySelector(${J(id('form.vehicle'))})?.value`);
        if (v !== COBALT) throw new Error('VIN prefill: ' + v);
    });
    await health('redeem-grant');
    await shot('09-redeem-grant');
}

// =====================================================================================
// 2. Tashrif wizard'i (usta)
// =====================================================================================
if (want('wizard')) {
    console.log('\n=== 2. USTA: tashrif wizard\'i ===');
    if (currentUser !== 'turboMechanic') await loginAs('turboMechanic');
    await b.step('FindVehicle → "Tashrif ochish" → wizard mashina tanlangan holda ochiladi', async () => {
        await findVehicle(S.vinA);
        await click('Tashrif ochish'); await b.waitText('Yangi tashrif'); await sleep(1000);
        const v = await b.eval(`document.querySelector(${J(id('form.vehicle'))}).innerText.trim()`);
        if (!v.includes(S.vinA)) throw new Error('tanlanmagan: ' + v);
        return v;
    });
    await health('wizard 1-qadam');
    await b.step('1-qadam: bo‘sh probeg → brauzer to‘xtatadi, keyingi qadamga o‘tilmaydi', async () => {
        await wizardNext();
        if ((await activeStep()) !== 'Mashina') throw new Error('qadam: ' + (await activeStep()));
    });
    await b.step('1-qadam: bo‘sh probeg (server) → xato', async () => {
        await noValidate(); await wizardNext();
        const e = await fieldErrors();
        if ((await activeStep()) !== 'Mashina' || !e) throw new Error('xato yo‘q');
        return e;
    });
    for (const [val, label] of [['-5', 'manfiy probeg'], ['2000001', 'juda katta probeg (2 000 001)'], ['999999999999', 'int4 dan katta probeg'], ['123.5', 'kasr probeg']]) {
        await b.step(`1-qadam: ${label} rad etiladi`, async () => {
            await b.fill(id('form.odometer_km'), val); await noValidate(); await wizardNext();
            const e = await fieldErrors();
            if ((await activeStep()) !== 'Mashina') throw new Error('keyingi qadamga o‘tdi!');
            if (!e) throw new Error('xato ko‘rsatilmadi');
            return e.slice(0, 120);
        });
    }
    await b.step('1-qadam: taqvimda kelajak kunlar o‘chirilgan', async () => {
        await b.eval(`document.querySelector(${J(id('form.visit_date'))}).click()`); await sleep(700);
        const r = await b.eval(`(()=>{const p=document.querySelector('.fi-fo-date-time-picker-panel');const days=[...p.querySelectorAll('[role=gridcell][data-date]')];const fut=days.filter(e=>e.dataset.date>${J(new Date(Date.now() + 5 * 3600000).toISOString().slice(0, 10))});return {n:days.length, future:fut.length, dis:fut.every(e=>e.getAttribute('aria-disabled')==='true'), sameMonth: fut.length>0, head:p.innerText.slice(0,120).replace(/\\n/g,' ')}})()`);
        S.datepickerHead = r.head;
        await dismiss();
        if (r.sameMonth && !r.dis) throw new Error('ertangi kun o‘chirilmagan: ' + J(r));
        return J(r).slice(0, 200);
    });
    await b.step('taqvim o‘zbekcha (oy va hafta kunlari)', async () => {
        if (/January|November|Mon\b|Tue\b/.test(S.datepickerHead)) throw new Error('taqvim inglizcha: ' + S.datepickerHead.slice(0, 100));
    });
    await b.step('1-qadam: kelajak sana (server, $wire orqali) rad etiladi', async () => {
        await b.fill(id('form.odometer_km'), '12000');
        const future = new Date(Date.now() + 5 * 86400000).toISOString().slice(0, 10);
        await wire(`w=>w.$set('data.visit_date', ${J(future)})`); await sleep(600);
        await wizardNext();
        const e = await fieldErrors();
        if ((await activeStep()) !== 'Mashina') throw new Error('kelajak sana bilan keyingi qadamga o‘tdi');
        if (!e) throw new Error('xato ko‘rsatilmadi');
        const today = new Date(Date.now() + 5 * 3600000).toISOString().slice(0, 10); // Asia/Tashkent
        await wire(`w=>w.$set('data.visit_date', ${J(today)})`); await sleep(500);
        S.today = today;
        return e.slice(0, 140);
    });
    await shot('10-wizard-step1');
    await b.step('1-qadam to‘g‘ri → 2-qadam (Ishlar)', async () => {
        await b.fill(id('form.workshop_note'), 'E2E: birinchi tashrif, moy almashtirish');
        await wizardNext();
        if ((await activeStep()) !== 'Ishlar') throw new Error('qadam: ' + (await activeStep()) + ' xato: ' + (await fieldErrors()));
    });
    await b.step('2-qadam: bo‘sh ish → xatolar, keyingi qadamga o‘tilmaydi', async () => {
        await noValidate(); await wizardNext();
        const e = await fieldErrors();
        if ((await activeStep()) !== 'Ishlar' || !e) throw new Error('rad etilmadi');
        return e.slice(0, 160);
    });
    await shot('11-wizard-step2-errors');
    await b.step('2-qadam: yagona ishni o‘chirib bo‘sh ro‘yxat bilan o‘tib bo‘lmaydi', async () => {
        const clicked = await repeaterBtn("O‘chirish"); await sleep(1200);
        const n = (await itemKeys()).length;
        await noValidate(); await wizardNext();
        const e = await fieldErrors(); const st = await activeStep();
        if (st !== 'Ishlar') throw new Error('bo‘sh ishlar bilan keyingi qadamga o‘tdi');
        if (n === 0) { await click("Yana ish qo‘shish"); await sleep(1200); }
        return `o‘chirish tugmasi: ${clicked}, qolgan ishlar: ${n}, xato: ${e.slice(0, 80)}`;
    });
    await b.step('2-qadam: birinchi ish to‘ldiriladi (qidiruvli Select)', async () => {
        const [k] = await itemKeys();
        await fillItem(k, { category: 'Motor moyi', action: 'Almashtirildi', description: 'Motor moyi va filtri almashtirildi', part_name: 'Mobil 1 5W-30', part_number: 'MB-5W30-4L', quantity: '4', price: '480000' });
    });
    await b.step('2-qadam: soni 0 va manfiy narx rad etiladi', async () => {
        const [k] = await itemKeys();
        await b.fill(id('form.items.' + k + '.quantity'), '0'); await b.fill(id('form.items.' + k + '.price'), '-100');
        await noValidate(); await wizardNext();
        const e = await fieldErrors();
        if ((await activeStep()) !== 'Ishlar') throw new Error('o‘tib ketdi');
        if ((e.match(/\|\|/g) || []).length < 1) throw new Error('2 ta xato kutilgan: ' + e);
        await b.fill(id('form.items.' + k + '.quantity'), '4'); await b.fill(id('form.items.' + k + '.price'), '480000');
        return e.slice(0, 160);
    });
    await b.step('2-qadam: "Yana ish qo‘shish" → 2 ta ish', async () => {
        await click("Yana ish qo‘shish"); await sleep(1200);
        const keys = await itemKeys();
        if (keys.length !== 2) throw new Error('ishlar: ' + keys.length);
        await fillItem(keys[1], { category: 'Tormoz', action: 'Tekshirildi', description: 'Old tormoz kolodkalari tekshirildi' });
    });
    await b.step('2-qadam: klonlash → 3 ta ish, klon qiymatlari ko‘chadi', async () => {
        await repeaterBtn('Nusxalash (klonlash)', 0); await sleep(1500);
        const keys = await itemKeys();
        if (keys.length !== 3) throw new Error('ishlar: ' + keys.length);
        const descs = await b.eval(`[...document.querySelectorAll('[id^="form.items."][id$=".description"]')].map(e=>e.value)`);
        if (descs.filter((d) => d === 'Motor moyi va filtri almashtirildi').length !== 2) throw new Error('klon: ' + J(descs));
        S.cloneOrder = descs;
        return J(descs);
    });
    await b.step('2-qadam: klonni o‘chirish → 2 ta ish qoladi', async () => {
        const descs = S.cloneOrder; const idx = descs.lastIndexOf('Motor moyi va filtri almashtirildi');
        await repeaterBtn("O‘chirish", idx); await sleep(1500);
        const left = await b.eval(`[...document.querySelectorAll('[id^="form.items."][id$=".description"]')].map(e=>e.value)`);
        if (left.length !== 2 || !left.includes('Old tormoz kolodkalari tekshirildi')) throw new Error(J(left));
    });
    await shot('12-wizard-step2-filled');
    await b.step('2-qadam → 3-qadam (Dalillar)', async () => {
        await wizardNext();
        if ((await activeStep()) !== 'Dalillar') throw new Error('qadam: ' + (await activeStep()) + ' xato: ' + (await fieldErrors()));
    });
    await health('wizard 3-qadam');
    await b.step('3-qadam: .txt fayl (Suratlar) rad etiladi', async () => {
        const r = await attachFile(0, 'zarar.txt', 'txt'); if (r !== true) throw new Error(r);
        await sleep(2500);
        const st = await pondState(); const e = await fieldErrors(); const t = await mainText();
        S.txtReject = st + ' ## ' + e;
        if (/processing-complete/.test(st)) throw new Error('txt qabul qilindi: ' + st);
        if (!/turi|type|noto‘g‘ri|yaroqsiz|invalid/i.test(st + e + t)) throw new Error('rad etish xabari yo‘q: ' + st);
        return st.slice(0, 200);
    });
    await shot('13-wizard-txt-rejected');
    await b.step('3-qadam: rad etilgan faylni olib tashlash', async () => {
        await b.eval(`document.querySelectorAll('.filepond--action-remove-item').forEach(x=>x.click())`); await sleep(1200);
        const st = await pondState(); if (st) throw new Error('qoldi: ' + st);
    });
    await b.step('3-qadam: 2 ta surat (jpg, png) + chek (pdf) yuklanadi', async () => {
        let r = await attachFile(0, 'moy-oldin.jpg', 'jpg'); if (r !== true) throw new Error(r);
        await waitUploads(1);
        r = await attachFile(0, 'moy-keyin.png', 'png'); if (r !== true) throw new Error(r);
        await waitUploads(2);
        r = await attachFile(1, 'chek.pdf', 'pdf'); if (r !== true) throw new Error(r);
        await waitUploads(3);
        return await pondState();
    });
    await shot('14-wizard-step3-uploaded');
    await b.step('3-qadam: "Yaratish" → qoralama saqlanadi, ko‘rish sahifasiga o‘tadi', async () => {
        await click('Yaratish', 'main button'); 
        await b.waitFor(`/\\/visits\\/[0-9A-Z]{26}$/.test(location.pathname)`, 20000, 'ko‘rish sahifasi');
        await sleep(1200);
        const [pid, status, km, date, creator] = lastVisit(`vehicle_id=(select id from vehicles where vin='${S.vinA}')`);
        if (status !== 'draft' || km !== '12000' || creator !== '4') throw new Error(J([pid, status, km, date, creator]));
        if (!(await b.path()).endsWith(pid)) throw new Error('boshqa sahifa: ' + (await b.path()));
        S.wz = pid; S.visit1Date = date; if (!S.visit1 || visitRow(S.visit1, 'status') !== 'confirmed') S.visit1 = pid; else S.visitExtra = pid; save();
        const items = sql(`select count(*) from service_items where service_visit_id=(select id from service_visits where public_id='${pid}')`);
        const ev = sql(`select string_agg(type||':'||mime, ',' order by id) from service_evidence where service_visit_id=(select id from service_visits where public_id='${pid}')`);
        if (items !== '2') throw new Error('ishlar soni: ' + items);
        if ((ev.match(/photo:/g) || []).length !== 2 || !/receipt:application\/pdf/.test(ev)) throw new Error('dalillar: ' + ev);
        return `${pid} · ${date} · dalillar: ${ev}`;
    });
    await b.step('tashrif sanasi DB\'da bugungi (Asia/Tashkent) sana', async () => {
        if (S.visit1Date !== S.today) throw new Error(`DB: ${S.visit1Date}, kutilgan: ${S.today}`);
    });
    await health('tashrif ko‘rish (qoralama)');
    await shot('15-visit-draft-view');
    await b.step('ko‘rish sahifasi: ishlar, dalil suratlari yuklanadi, holat Qoralama', async () => {
        const t = await mainText();
        for (const x of ['Qoralama', 'Motor moyi va filtri almashtirildi', 'Old tormoz kolodkalari tekshirildi', '12 000']) if (!t.includes(x)) throw new Error('yo‘q: ' + x);
        const links = await b.eval(`[...document.querySelectorAll('main a[href*="/evidence/"]')].map(a=>a.href)`);
        if (links.length !== 3) throw new Error('dalil havolalari: ' + links.length);
        S.evidenceUrl = links[0]; save();
        const r = await b.eval(`(async()=>{const out=[];for(const u of ${J(links)}){const r=await fetch(u,{credentials:'include'});const bl=await r.blob();out.push(r.status+':'+bl.type+':'+bl.size)}return out.join(', ')})()`);
        if (!/^200:image\/(jpeg|png|webp):\d{4,}, 200:image\/(jpeg|png|webp):\d{4,}, 200:application\/pdf:\d+$/.test(r)) throw new Error('dalil fayllari: ' + r);
        return r;
    });
    await b.step('ko‘rish sahifasida dalil suratlari miniatyura (ImageEntry) sifatida ko‘rinadi (ARCHITECTURE §14.3)', async () => {
        const imgs = await b.eval(`[...document.querySelectorAll('main .fi-section img')].length`);
        if (imgs < 2) throw new Error('suratlar faqat fayl nomi havolasi sifatida ko‘rsatiladi, miniatyura yo‘q (img: ' + imgs + ')');
    });
    await b.step('qoralamada usta uchun: Tahrirlash + Tasdiqqa yuborish BOR; Tasdiqlash/Qaytarish/Tuzatish/O‘chirish YO‘Q', async () => {
        const have = {}; for (const x of ['Tahrirlash', 'Tasdiqqa yuborish', 'Tasdiqlash', 'Qaytarish', 'Tuzatish kiritish', "O‘chirish"]) have[x] = await hasButton(x, 'main');
        if (!have['Tahrirlash'] || !have['Tasdiqqa yuborish'] || have['Tasdiqlash'] || have['Qaytarish'] || have['Tuzatish kiritish'] || have["O‘chirish"]) throw new Error(J(have));
    });
    await b.step('qoralamani tahrirlash: probeg va tavsif o‘zgaradi, 3-ish qo‘shiladi, yana surat', async () => {
        await click('Tahrirlash', 'main a, main button'); await b.waitText('Qoralamani tahrirlash'); await sleep(1200);
        const keys = await itemKeys();
        if (keys.length !== 2) throw new Error('formada ishlar: ' + keys.length);
        const km = await b.eval(`document.querySelector(${J(id('form.odometer_km'))}).value`);
        if (km !== '12000') throw new Error('probeg forma: ' + km);
        await b.fill(id('form.odometer_km'), '12500');
        await b.fill(id('form.items.' + keys[1] + '.description'), 'Old tormoz kolodkalari tekshirildi (60% qolgan)');
        await click("Yana ish qo‘shish"); await sleep(1200);
        const k3 = (await itemKeys())[2];
        await fillItem(k3, { category: 'Shinalar', action: 'Sozlandi', description: 'Shinalar bosimi sozlandi' });
        await health('qoralamani tahrirlash');
        await shot('16-visit-edit');
        const r = await attachFile(0, 'qoshimcha.jpg', 'jpg'); if (r !== true) throw new Error(r);
        await waitUploads(1);
        await click('Saqlash', 'main button');
        await b.waitFor(`/\\/visits\\/[0-9A-Z]{26}$/.test(location.pathname)`, 20000, 'saqlash');
        await sleep(1000);
        const row = sql(`select odometer_km||'|'||(select count(*) from service_items where service_visit_id=v.id)||'|'||(select count(*) from service_evidence where service_visit_id=v.id) from service_visits v where public_id='${S.wz}'`);
        if (row !== '12500|3|4') throw new Error('DB: ' + row);
        if (sql(`select count(*) from service_items where service_visit_id=(select id from service_visits where public_id='${S.wz}') and description like '%60% qolgan%'`) !== '1') throw new Error('tavsif saqlanmadi');
        return row;
    });
    await b.step('tahrirlashda kelajak sana ($wire) va manfiy probeg rad etiladi', async () => {
        await b.goto(`${T}/visits/${S.wz}/edit`); await b.waitText('Qoralamani tahrirlash'); await sleep(800);
        const future = new Date(Date.now() + 3 * 86400000).toISOString().slice(0, 10);
        await wire(`w=>w.$set('data.visit_date', ${J(future)})`);
        await b.fill(id('form.odometer_km'), '-1'); await noValidate();
        await click('Saqlash', 'main button'); await sleep(2000);
        const e = await fieldErrors();
        const row = sql(`select odometer_km||'|'||visit_date from service_visits where public_id='${S.wz}'`);
        if (row !== `12500|${S.today}`) throw new Error('DB o‘zgardi: ' + row);
        if ((e.match(/\|\|/g) || []).length < 1) throw new Error('2 ta xato kutilgan: ' + e);
        return e.slice(0, 160);
    });
    await b.step('tasdiqqa yuborish (modal tasdiq bilan)', async () => {
        await b.goto(`${T}/visits/${S.wz}`); await b.waitText('Tasdiqqa yuborish');
        await click('Tasdiqqa yuborish', 'main button'); await waitModal(); await sleep(400);
        await shot('17-submit-modal');
        await clickModal('Yuborish'); await b.waitText('Tashrif tasdiqqa yuborildi', 40000);
        await sleep(1200);
        const st = sql(`select status||'|'||(submitted_at is not null) from service_visits where public_id='${S.wz}'`);
        if (st !== 'submitted|true') throw new Error('DB: ' + st);
    });
    await shot('18-visit-submitted-mechanic');
    await b.step('yuborilgandan keyin: Tahrirlash/Yuborish/Tasdiqlash/Qaytarish tugmalari YO‘Q', async () => {
        await b.goto(`${T}/visits/${S.wz}`); await b.waitText('Yuborilgan').catch(() => {}); await sleep(600);
        const have = {}; for (const x of ['Tahrirlash', 'Tasdiqqa yuborish', 'Tasdiqlash', 'Qaytarish', 'Tuzatish kiritish', "O‘chirish"]) have[x] = await hasButton(x, 'main');
        if (Object.values(have).some(Boolean)) throw new Error(J(have));
        return (await mainText()).split('\n').slice(0, 6).join(' | ');
    });
    await b.step('yuborilgan tashrif /edit URL to‘g‘ridan-to‘g‘ri ochilmaydi', async () => {
        const st = await b.goto(`${T}/visits/${S.wz}/edit`); await sleep(600);
        const p = await b.path(); const t = await b.text();
        if (st === 200 && p.endsWith('/edit') && t.includes('Qoralamani tahrirlash')) throw new Error('tahrir sahifasi ochildi (HTTP 200)');
        return `HTTP ${st}, yo‘l ${p}`;
    });
    await b.step('jadvalda yuborilgan tashrifda "Tahrirlash" yo‘q, nav badge = tasdiq kutayotganlar', async () => {
        await b.goto(T + '/visits'); await waitRows(); await sleep(600);
        const row = await b.eval(`(()=>{const r=[...document.querySelectorAll('main tr')].find(r=>r.innerText.includes(${J(S.vinA)}));return r?r.innerText.replace(/\\s+/g,' '):null})()`);
        if (!row) throw new Error('qator yo‘q');
        if (row.includes('Tahrirlash')) throw new Error('Tahrirlash bor: ' + row);
        const badge = await b.eval(`(()=>{const a=[...document.querySelectorAll('.fi-sidebar-item')].find(e=>e.innerText.includes('Tashriflar'));return a?a.innerText.replace(/\\s+/g,' '):''})()`);
        const n = sql(`select count(*) from service_visits where workshop_id=1 and status='submitted'`);
        if (!badge.includes(n)) throw new Error(`badge "${badge}" != ${n}`);
        return row.slice(0, 120) + ' · badge ' + badge;
    });
    save();
}

// =====================================================================================
// 2b. Yordamchi: yangi EGA akkaunti (Inertia) — egali mashina, eski raqam, ruxsat kodi
// =====================================================================================
const dialogText = () => b.eval(`[...document.querySelectorAll('[role=dialog]')].filter(e=>e.offsetParent!==null||e.getClientRects().length).map(e=>e.innerText).join(' ## ')`);
async function issueGrantCode() {
    await loginAs(S.u1Phone, 'garage');
    await b.goto('/garage/vehicles/' + S.vehC); await sleep(1200);
    await click('Ustaga ruxsat'); await sleep(900);
    if (!/\d\s*\d\s*\d\s*\d\s*\d\s*\d/.test(await dialogText())) { await click('Kod olish').catch(() => {}); await sleep(1800); }
    const t = await dialogText();
    const m = t.replace(/\s+/g, '').match(/(\d{6})/);
    if (!m) throw new Error('kod topilmadi: ' + t.slice(0, 200));
    return m[1];
}
async function typeCode(code) {
    await b.eval(`document.querySelector('.fi-one-time-code-input-digit').focus()`);
    for (const ch of code) { await b.send('Input.insertText', { text: ch }); await sleep(120); }
    await sleep(300);
}
if (want('owner')) {
    console.log('\n=== 2b. Yangi ega akkaunti (egali mashina, eski raqam, grant) ===');
    await b.step('yangi foydalanuvchi /register orqali ochiladi', async () => {
        if (S.u1Phone && sql(`select count(*) from users where phone='${S.u1Phone}'`) === '1') return 'mavjud: ' + S.u1Phone;
        await guestMode();
        S.u1Phone = '+99893' + String(Math.floor(1000000 + Math.random() * 8999999));
        await b.goto('/register');
        await b.waitFor(`!!document.querySelector('input[type=tel]')&&document.querySelectorAll('input[type=password]').length===2`, 25000, 'register formasi');
        await sleep(600);
        await b.eval(`document.querySelector('form input:not([type=tel]):not([type=password])').setAttribute('data-name','1')`);
        await b.fill('[data-name="1"]', 'E2E Ega Ustaxonachi');
        await b.type('input[type=tel]', S.u1Phone.replace('+998', ''));
        const pw = await b.eval(`[...document.querySelectorAll('input[type=password]')].map((e,i)=>{e.setAttribute('data-pw',i);return i}).length`);
        if (pw !== 2) throw new Error('parol maydonlari: ' + pw);
        await b.fill('[data-pw="0"]', 'password'); await b.fill('[data-pw="1"]', 'password');
        await b.eval(`document.querySelector('form button[type=submit]').click()`);
        await b.waitFor(`location.pathname.startsWith('/garage')`, 20000, 'ro‘yxatdan o‘tish');
        currentUser = S.u1Phone; // ro‘yxatdan o‘tgach shu foydalanuvchi sessiyasi ochiq
        S.u1Id = sql(`select id from users where phone='${S.u1Phone}'`); save();
        if (!S.u1Id) throw new Error('DB\'da user yo‘q');
        return S.u1Phone + ' (id ' + S.u1Id + ')';
    });
    // Idempotentlik: oldingi ishga tushirishdagi vehC'ga Turbo‘da 24 soatlik grant bor va tashrifi nizoli —
    // "grant'siz tarix yopiq", ruxsat kodi, tasdiqlash va nizo oqimlari har safar YANGI mashinada sinaladi.
    S.vehC = null; S.visitC = null; S.vinC = null;
    await b.step('ega garajda mashina qo‘shadi (raqam bilan)', async () => {
        await loginAs(S.u1Phone, 'garage');
        S.vinC = makeVin('XWB'); S.plateC1 = '40E' + String(Math.floor(100 + Math.random() * 899)) + 'KA'; S.plateC2 = '40E' + String(Math.floor(100 + Math.random() * 899)) + 'MB';
        await b.goto('/garage/vehicles/create');
        await b.waitFor(`document.querySelectorAll('form input').length>=7`, 25000, 'mashina formasi'); await sleep(500);
        const ins = await b.eval(`[...document.querySelectorAll('form input')].map((e,i)=>{e.setAttribute('data-f',i);return e.placeholder})`);
        const vals = [S.vinC, 'Chevrolet', 'Onix', '2023', 'Qora', S.plateC1, '1.0 Turbo'];
        for (let i = 0; i < vals.length; i++) await b.fill(`[data-f="${i}"]`, vals[i]);
        await b.eval(`document.querySelector('form button[type=submit]').click()`);
        await b.waitFor(`/\\/garage\\/vehicles\\/[0-9A-Z]{26}/.test(location.pathname)||location.pathname==='/garage'`, 20000, 'mashina saqlanishi');
        await sleep(800);
        S.vehC = sql(`select public_id from vehicles where vin='${S.vinC}'`); save();
        if (!S.vehC) throw new Error('mashina yaratilmadi: ' + (await b.text()).slice(0, 300));
        return S.vinC + ' ' + S.plateC1 + ' ' + J(ins).slice(0, 80);
    });
    await b.step('ega davlat raqamini almashtiradi (eski raqam tarixda qoladi)', async () => {
        if (sql(`select count(*) from vehicle_plates where plate='${S.plateC2}'`) === '1') return 'mavjud';
        await b.goto('/garage/vehicles/' + S.vehC); await sleep(1200);
        await b.eval(`(()=>{const e=[...document.querySelectorAll('button')].find(x=>x.innerText.replace(/\\s/g,'')===${J(S.plateC1)});e.click();return true})()`);
        await sleep(900);
        const ok = await b.eval(`(()=>{const d=[...document.querySelectorAll('[role=dialog]')].pop();if(!d)return 'dialog yo‘q';const i=d.querySelector('input');if(!i)return 'input yo‘q: '+d.innerText.slice(0,100);i.setAttribute('data-plate','1');return true})()`);
        if (ok !== true) throw new Error(ok);
        await b.fill('[data-plate="1"]', S.plateC2);
        await b.eval(`[...document.querySelectorAll('[role=dialog]')].pop().querySelector('button[type=submit]').click()`);
        await sleep(2000);
        const rows = sql(`select string_agg(plate||':'||coalesce(valid_to::text,'aktiv'), ',' order by id) from vehicle_plates where vehicle_id=(select id from vehicles where vin='${S.vinC}')`);
        if (!rows.includes(S.plateC2 + ':aktiv') || !new RegExp(S.plateC1 + ':\\d{4}').test(rows)) throw new Error('plates: ' + rows);
        return rows;
    });

    if (!S.vehC) { b.fail('2b bo‘limi to‘xtatildi: ega mashinasi yaratilmadi'); await b.finish(); }
    await loginAs('turboMechanic');
    await b.step('usta: ESKI davlat raqami bo‘yicha topadi', async () => {
        const t = await findVehicle(S.plateC1);
        if (!t.includes('Chevrolet Onix') || !t.includes(S.vinC)) throw new Error('topilmadi: ' + t.slice(-200));
        if (!t.replace(/\s/g, '').includes(S.plateC2)) throw new Error('joriy raqam ko‘rsatilmadi');
    });
    await b.step('usta: yangi (joriy) raqam bo‘yicha ham topadi', async () => {
        const t = await findVehicle(S.plateC2.toLowerCase());
        if (!t.includes('Chevrolet Onix')) throw new Error('topilmadi');
    });
    await b.step('egali, grant\'siz mashina: "Tarix yopiq", shaxsiy ma\'lumot (egasi ismi/telefoni) yo‘q', async () => {
        const t = await findVehicle(S.vinC);
        if (!t.includes('Tarix yopiq')) throw new Error('tarix ochiq');
        if (t.includes('E2E Ega') || t.includes(S.u1Phone) || t.includes(S.u1Phone.slice(4))) throw new Error('egasi ma\'lumoti ko‘rinadi');
    });
    await shot('19-find-owned-closed');
    await b.step('noto‘g‘ri ruxsat kodi → xato, ruxsat berilmaydi (1-urinish)', async () => {
        await click('Ruxsat kodini kiritish'); await b.waitText('6 xonali kod'); await sleep(700);
        await typeCode('000000');
        await click('Ruxsat olish', 'main button'); await sleep(2500);
        const n = await notifText();
        const g = sql(`select count(*) from vehicle_access_grants where vehicle_id=(select id from vehicles where vin='${S.vinC}') and redeemed_at is not null`);
        if (g !== '0') throw new Error('grant berildi!');
        if (!n) throw new Error('xato xabari yo‘q');
        S.wrongCodeMsg = n;
        return n.replace(/\n/g, ' ').slice(0, 160);
    });
    await shot('20-redeem-wrong-code');
    await closeNotifs();
    await b.step('kod kiritilmasa / 5 xonali kod → validatsiya', async () => {
        await typeCode('12345'); await noValidate();
        await click('Ruxsat olish', 'main button'); await sleep(2000);
        const e = await fieldErrors(); const n = await notifText();
        const g = sql(`select count(*) from vehicle_access_grants where vehicle_id=(select id from vehicles where vin='${S.vinC}') and redeemed_at is not null`);
        if (g !== '0') throw new Error('grant berildi!');
        if (!e && !n) throw new Error('hech qanday xabar yo‘q');
        return (e + ' ' + n).replace(/\n/g, ' ').slice(0, 160);
    });
    await closeNotifs();
    await b.step('mavjud bo‘lmagan mashina uchun kod → "topilmadi" (2-urinish)', async () => {
        await b.goto(T + '/redeem-grant'); await sleep(900);
        await b.fill(id('form.vehicle'), 'XWB00000000000000'); await typeCode('123456');
        await click('Ruxsat olish', 'main button'); await sleep(2500);
        const n = await notifText();
        if (!/topilmadi/i.test(n)) throw new Error('xabar: ' + n);
        return n.replace(/\n/g, ' ').slice(0, 120);
    });
    await closeNotifs();
    await b.step('ega kod oladi → usta to‘g‘ri kod bilan ruxsat oladi → tarix ochiladi', async () => {
        const code = await issueGrantCode();
        await loginAs('turboMechanic');
        await b.goto(T + '/redeem-grant?vin=' + S.vinC); await sleep(900);
        await typeCode(code);
        await click('Ruxsat olish', 'main button');
        await b.waitText('Xizmat tarixi', 15000);
        const t = await mainText();
        if (t.includes('Tarix yopiq')) throw new Error('tarix yopiq qoldi');
        const g = sql(`select workshop_id||'|'||(expires_at > now() + interval '23 hours')||'|'||(expires_at < now() + interval '25 hours') from vehicle_access_grants where vehicle_id=(select id from vehicles where vin='${S.vinC}') and redeemed_at is not null`);
        if (g !== '1|true|true') throw new Error('grant: ' + g);
        return 'grant 24 soat: ' + g;
    });
    await shot('21-find-owned-granted');
    await b.step('ishlatilgan kodni qayta ishlatib bo‘lmaydi (3-urinish, boshqa ustaxona tekshirilmaydi)', async () => {
        return 'o‘tkazib yuborildi: limitni tejash uchun (5/10 daq)';
    });
    await b.step('grant faqat Turbo Servis uchun: Avto Usta Pro ustasi uchun tarix yopiq (o‘qish)', async () => {
        await loginAs('proMechanic');
        const t = await findVehicle(S.vinC, P);
        if (!t.includes('Tarix yopiq')) throw new Error('Pro ustasi tarixni ko‘rdi');
        await loginAs('turboMechanic');
    });
    save();
}

// =====================================================================================
// 3. USTA nimani qila OLMAYDI
// =====================================================================================
/** Wizard orqali tez qoralama yaratadi; public_id qaytaradi. */
async function quickVisit(vehPid, km, desc = 'E2E ish', note = '') {
    await b.goto(`${T}/visits/create?vehicle=${vehPid}`); await b.waitText('Yangi tashrif'); await sleep(1000);
    await b.fill(id('form.odometer_km'), String(km));
    if (note) await b.fill(id('form.workshop_note'), note);
    await wizardNext();
    if ((await activeStep()) !== 'Ishlar') throw new Error('1-qadam: ' + (await fieldErrors()));
    const [k] = await itemKeys();
    await fillItem(k, { category: 'Diagnostika', action: 'Tekshirildi', description: desc });
    await wizardNext();
    if ((await activeStep()) !== 'Dalillar') throw new Error('2-qadam: ' + (await fieldErrors()));
    await click('Yaratish', 'main button');
    await b.waitFor(`/\\/visits\\/[0-9A-Z]{26}$/.test(location.pathname)`, 20000, 'qoralama saqlanishi');
    await sleep(800);
    return (await b.path()).split('/').pop();
}
async function submitCurrent() {
    await click('Tasdiqqa yuborish', 'main button'); await waitModal(); await sleep(400);
    await clickModal('Yuborish'); await b.waitText('Tashrif tasdiqqa yuborildi', 40000); await sleep(900);
    return notifText();
}
/** Qoralama bo‘lsa — yaratuvchisi nomidan tasdiqqa yuboradi. Notification matnini qaytaradi. */
async function ensureSubmitted(pid, asKey) {
    if (visitRow(pid, 'status') !== 'draft') return '';
    if (currentUser !== asKey) await loginAs(asKey);
    await b.goto(`${T}/visits/${pid}`); await sleep(1000);
    return submitCurrent();
}
const buttonsOnView = async () => { const have = {}; for (const x of ['Tahrirlash', 'Tasdiqqa yuborish', 'Tasdiqlash', 'Qaytarish', 'Tuzatish kiritish', "O‘chirish"]) have[x] = await hasButton(x, 'main'); return have; };

if (want('cannot')) {
    console.log('\n=== 3. USTA nimani qila olmaydi ===');
    await b.step('tayyorgarlik: admin o‘z qoralamasini yaratadi (vehB)', async () => {
        if (S.adminDraft && visitRow(S.adminDraft, 'status') === 'draft') return 'mavjud ' + S.adminDraft;
        await loginAs('turboAdmin');
        S.adminDraft = await quickVisit(S.vehB, 5000, 'Admin qoralamasi: dastlabki ko‘rik'); save();
        return S.adminDraft;
    });
    await loginAs('turboMechanic');
    await b.step('usta navigatsiyasida "Xodimlar" yo‘q', async () => {
        await b.goto(T); await sleep(800);
        const nav = await b.eval(`document.querySelector('.fi-sidebar-nav').innerText.replace(/\\s+/g,' ')`);
        if (/Xodimlar/.test(nav)) throw new Error(nav);
        return nav;
    });
    await b.step('usta: /members → 403/404', async () => {
        const st = await b.goto(T + '/members'); await sleep(500);
        if (![403, 404].includes(st)) throw new Error('HTTP ' + st);
        S.forbiddenText = (await b.text()).replace(/\s+/g, ' ').slice(0, 200);
        return 'HTTP ' + st + ' · ' + S.forbiddenText.slice(0, 80);
    });
    await shot('22-mechanic-members-403');
    await b.step('403 sahifasi o‘zbekcha (inglizcha "Forbidden" emas)', async () => {
        if (/forbidden|not found|unauthorized/i.test(S.forbiddenText) && !/ruxsat|taqiq|topilmadi/i.test(S.forbiddenText)) throw new Error(S.forbiddenText);
        return S.forbiddenText.slice(0, 100);
    });
    await b.step('usta: ustaxona profilini tahrirlash sahifasi (/profile) → 403/404', async () => {
        const st = await b.goto(T + '/profile'); await sleep(500);
        if (![403, 404].includes(st)) throw new Error('HTTP ' + st + ' ' + (await mainText()).slice(0, 100));
        return 'HTTP ' + st;
    });
    await b.step('usta: ustaxona menyusida "profil/sozlamalar" bandi yo‘q', async () => {
        await b.goto(T); await sleep(600);
        await b.eval(`(document.querySelector('.fi-tenant-menu-trigger')||document.querySelector('.fi-tenant-menu button')||document.querySelector('.fi-sidebar-header button')).click()`);
        await sleep(800);
        const t = await b.eval(`[...document.querySelectorAll('.fi-dropdown-panel')].filter(e=>e.offsetParent!==null).map(e=>e.innerText).join(' | ').replace(/\\s+/g,' ')`);
        await shot('23-mechanic-tenant-menu');
        await dismiss();
        S.mechTenantMenu = t;
        if (/profil|sozlama|tahrir/i.test(t)) throw new Error(t);
        return t || '(menyu bo‘sh)';
    });
    await b.step('usta: adminning qoralamasini ko‘radi, lekin "Tahrirlash" yo‘q', async () => {
        await b.goto(`${T}/visits/${S.adminDraft}`); await sleep(900);
        const have = await buttonsOnView();
        if (have['Tahrirlash'] || have['Tasdiqlash'] || have['Qaytarish'] || have["O‘chirish"]) throw new Error(J(have));
        return J(have);
    });
    await b.step('usta: adminning qoralamasi /edit → 403', async () => {
        const st = await b.goto(`${T}/visits/${S.adminDraft}/edit`); await sleep(500);
        if (st !== 403) throw new Error('HTTP ' + st);
    });
    await b.step('usta: jadvalda adminning qoralamasi qatorida "Tahrirlash" yo‘q, o‘chirish/bulk yo‘q', async () => {
        await b.goto(T + '/visits?search=' + S.vinB); await waitRows(); await perPage(50); await sleep(700);
        const r = await b.eval(`(()=>{const rows=[...document.querySelectorAll('main tbody tr')];const r=rows.find(r=>r.innerText.includes('5 000 km'));return {row:r?r.innerText.replace(/\\s+/g,' '):null, checks:document.querySelectorAll('main table input[type=checkbox]').length, del:[...document.querySelectorAll('main tbody button, main tbody a')].filter(e=>/o‘chirish|delete/i.test((e.innerText||'')+(e.title||'')+(e.getAttribute('aria-label')||''))).length, titles:[...new Set([...document.querySelectorAll('main tbody button, main tbody a')].map(e=>(e.innerText||e.title||e.getAttribute('aria-label')||'').trim()))]}})()`);
        if (!r.row) throw new Error('qator topilmadi');
        if (r.row.includes('Tahrirlash')) throw new Error('Tahrirlash bor');
        if (r.checks || r.del) throw new Error('o‘chirish/bulk elementlari: ' + J(r));
        return J(r.titles);
    });
    await b.step('usta: yuborilgan tashrifda Livewire orqali "confirm" amalini majburlab chaqirish — bajarilmaydi', async () => {
        const pid = sql(`select public_id from service_visits where workshop_id=1 and status='submitted' order by id desc limit 1`);
        if (!pid) throw new Error('submitted tashrif yo‘q');
        await b.goto(`${T}/visits/${pid}`); await sleep(900);
        const r = await wire(`async w=>{try{await w.mountAction('confirm');await new Promise(r=>setTimeout(r,800));try{await w.callMountedAction()}catch(e){};return 'chaqirildi'}catch(e){return 'xato: '+e.message}}`).catch((e) => 'istisno: ' + e.message.slice(0, 80));
        await sleep(1500);
        const st = visitRow(pid, 'status');
        if (st !== 'submitted') throw new Error('HOLAT O‘ZGARDI: ' + st);
        return r + ' · holat ' + st;
    });
    await b.step('usta: tasdiqlangan tashrifda "createCorrection" ni majburlab chaqirish — bajarilmaydi', async () => {
        const pid = sql(`select public_id from service_visits where workshop_id=1 and status='confirmed' and vehicle_id=1 order by id desc limit 1`);
        const before = sql(`select count(*) from service_visits`);
        await b.goto(`${T}/visits/${pid}`); await sleep(900);
        const have = await buttonsOnView();
        if (Object.values(have).some(Boolean)) throw new Error('tugmalar: ' + J(have));
        await wire(`async w=>{try{await w.mountAction('createCorrection');await new Promise(r=>setTimeout(r,800));try{await w.callMountedAction()}catch(e){}}catch(e){}}`).catch(() => {});
        await sleep(1500);
        if (sql(`select count(*) from service_visits`) !== before) throw new Error('tuzatish yaratildi!');
    });
    await b.step('usta: nizolar sahifasi ochiladi (faqat o‘qish), javob tugmasi yo‘q', async () => {
        const st = await b.goto(T + '/disputes'); await sleep(1200);
        const t = await mainText();
        if (st !== 200) throw new Error('HTTP ' + st);
        if (/Javob yozish|Javob berish/.test(t)) throw new Error('javob tugmasi bor');
        if (/68 400|Avto Usta Pro/.test(t)) throw new Error('boshqa ustaxona nizosi ko‘rinadi');
        return t.replace(/\s+/g, ' ').slice(0, 120);
    });
    await health('nizolar (usta)');
    await b.step('usta: egali mashinaga (vehC) tashrif ochib yuboradi (admin tasdig‘i uchun)', async () => {
        if (!S.visitC || visitRow(S.visitC, 'status') === '') { S.visitC = await quickVisit(S.vehC, 30000, 'Texnik ko‘rik o‘tkazildi'); save(); await submitCurrent(); }
        else await ensureSubmitted(S.visitC, 'turboMechanic');
        if (!['submitted', 'confirmed'].includes(visitRow(S.visitC, 'status'))) throw new Error('yuborilmadi: ' + visitRow(S.visitC, 'status'));
        return S.visitC + ' · ' + visitRow(S.visitC, 'status');
    });
    save();
}

// =====================================================================================
// 4. ADMIN: tasdiqlash, qaytarish, self_confirmed, anomaliya, tuzatish
// =====================================================================================
if (want('admin')) {
    console.log('\n=== 4. ADMIN: tashriflarni boshqarish ===');
    if (!S.visit1 || !S.visitC || visitRow(S.visitC, 'status') === '') { b.fail('4-bo‘lim to‘xtatildi: old shartlar yo‘q (visit1/visitC)'); await b.finish(); }
    await b.step('admin kiradi', async () => { const p = await loginAs('turboAdmin'); if (p !== T) throw new Error(p); });
    await health('dashboard (admin)');
    await shot('24-dashboard-admin');
    await b.step('admin navigatsiyasida "Xodimlar" bor', async () => {
        const nav = await b.eval(`document.querySelector('.fi-sidebar-nav').innerText.replace(/\\s+/g,' ')`);
        if (!/Xodimlar/.test(nav)) throw new Error(nav);
        return nav;
    });

    // --- qaytarish ---
    const alreadyRejected = !!S.visitReject && visitRow(S.visitReject, `status||coalesce(rejected_reason,'')`).startsWith('draftProbeg');
    if (alreadyRejected) b.ok('qaytarish oqimi oldingi ishga tushirishda bajarilgan (qayta yozuv yaratilmaydi)', S.visitReject);
    if (!alreadyRejected) {
    await b.step('qaytarish uchun yuborilgan tashrif tanlanadi', async () => {
        if (!S.visitReject || !['draft', 'submitted'].includes(visitRow(S.visitReject, 'status')) || visitRow(S.visitReject, `coalesce(rejected_reason,'')`) !== '') {
            await loginAs('turboMechanic');
            S.visitReject = await quickVisit(S.vehB, 6000, 'Qaytarish uchun sinov yozuvi'); save();
        }
        await ensureSubmitted(S.visitReject, 'turboMechanic');
        await ensureSubmitted(S.visit1, 'turboMechanic');
        if (currentUser !== 'turboAdmin') await loginAs('turboAdmin');
        await b.goto(`${T}/visits/${S.visitReject}`); await sleep(900);
        const have = await buttonsOnView();
        if (!have['Tasdiqlash'] || !have['Qaytarish'] || have['Tahrirlash'] || have["O‘chirish"]) throw new Error(J(have));
        return S.visitReject + ' ' + J(have);
    });
    await shot('25-admin-submitted-view');
    await health('yuborilgan tashrif (admin)');
    await b.step('qaytarish: bo‘sh sabab → xato', async () => {
        await click('Qaytarish', 'main button'); await waitModal(); await sleep(500);
        await noValidate(); await clickModal('Qaytarish'); await sleep(1800);
        const e = await fieldErrors();
        if (!(await modalOpen()) || !e) throw new Error('rad etilmadi');
        if (visitRow(S.visitReject, 'status') !== 'submitted') throw new Error('holat o‘zgardi');
        return e;
    });
    await b.step('qaytarish: juda qisqa sabab ("abc") → xato', async () => {
        await b.fill(id('mountedActionSchema0.reason'), 'abc'); await noValidate();
        await clickModal('Qaytarish'); await sleep(1800);
        const e = await fieldErrors();
        if (!(await modalOpen()) || !e) throw new Error('rad etilmadi');
        return e;
    });
    await shot('26-reject-modal-error');
    await b.step('qaytarish: sabab bilan → qoralamaga qaytadi, sabab saqlanadi va ko‘rinadi', async () => {
        await b.fill(id('mountedActionSchema0.reason'), 'Probeg noto‘g‘ri kiritilgan, chek surati yo‘q');
        await clickModal('Qaytarish'); await b.waitText('Tashrif qoralamaga qaytarildi'); await sleep(1200);
        const row = visitRow(S.visitReject, `status||'|'||coalesce(rejected_reason,'')||'|'||(submitted_at is null)`);
        if (!row.startsWith('draft|Probeg noto')) throw new Error('DB: ' + row);
        const t = await mainText();
        if (!t.includes('Qaytarilish sababi') || !t.includes('chek surati yo‘q')) throw new Error('sabab sahifada ko‘rinmaydi');
        return row;
    });
    await shot('27-rejected-view');
    await b.step('admin: ustaning qoralamasini tahrirlay oladi (ARCHITECTURE §8) — tahrir sahifasi ochiladi', async () => {
        const have = await buttonsOnView();
        if (!have['Tahrirlash']) throw new Error(J(have));
        const st = await b.goto(`${T}/visits/${S.visitReject}/edit`); await sleep(700);
        if (st !== 200 || !(await b.has('Qoralamani tahrirlash'))) throw new Error('HTTP ' + st);
    });

    }
    if (S.visitExtra && visitRow(S.visitExtra, 'status') === 'submitted') {
        await b.step('qaytarish (takror): keyingi ishga tushirishda yuborilgan tashrif sabab bilan qaytariladi', async () => {
            await b.goto(`${T}/visits/${S.visitExtra}`); await sleep(1000);
            await click('Qaytarish', 'main button'); await waitModal(); await sleep(500);
            await noValidate(); await clickModal('Qaytarish'); await sleep(1800);
            const e = await fieldErrors();
            if (!e || visitRow(S.visitExtra, 'status') !== 'submitted') throw new Error('bo‘sh sabab rad etilmadi');
            await b.fill(id('mountedActionSchema0.reason'), 'Takroriy yozuv: bu tashrif allaqachon kiritilgan');
            await clickModal('Qaytarish'); await b.waitText('Tashrif qoralamaga qaytarildi', 40000); await sleep(1000);
            const row = visitRow(S.visitExtra, `status||'|'||coalesce(rejected_reason,'')`);
            if (!row.startsWith('draft|Takroriy')) throw new Error(row);
            return e + ' → ' + row;
        });
    }
    // --- tasdiqlash (usta yaratgan, egali mashina) → egasiga bildirishnoma ---
    await b.step('tasdiqlash: usta yuborgan (egali mashina) → confirmed, egasiga bildirishnoma', async () => {
        if (visitRow(S.visitC, 'status') === 'confirmed') {
            const n = sql(`select count(*) from notifications where notifiable_id=${S.u1Id} and type like '%VisitConfirmed%'`);
            if (n === '0') throw new Error('tasdiqlangan, lekin bildirishnoma yo‘q');
            return 'allaqachon tasdiqlangan; bildirishnomalar: ' + n;
        }
        const before = Number(sql(`select count(*) from notifications where notifiable_id=${S.u1Id}`));
        await b.goto(`${T}/visits/${S.visitC}`); await sleep(900);
        await click('Tasdiqlash', 'main button'); await waitModal(); await sleep(500);
        const mt = await b.eval(`[...document.querySelectorAll('.fi-modal-window')].filter(e=>e.offsetParent!==null).map(e=>e.innerText).join(' ').replace(/\\s+/g,' ')`);
        if (!/Egasiga xabar boradi/.test(mt)) throw new Error('modal matni: ' + mt);
        await shot('28-confirm-modal');
        await clickModal('Tasdiqlash'); await b.waitText('Tashrif tasdiqlandi', 40000); await sleep(1500);
        const row = visitRow(S.visitC, `status||'|'||confirmed_by_user_id||'|'||self_confirmed||'|'||(confirmed_at is not null)`);
        if (row !== 'confirmed|3|false|true') throw new Error('DB: ' + row);
        await sleep(2500); // navbat (queue) ishlashi uchun
        const after = Number(sql(`select count(*) from notifications where notifiable_id=${S.u1Id}`));
        const n = sql(`select type||' :: '||left(data::text,300) from notifications where notifiable_id=${S.u1Id} order by created_at desc limit 1`);
        if (after !== before + 1) throw new Error(`bildirishnomalar: ${before} → ${after}`);
        S.ownerNotif = n; save();
        return n.slice(0, 260);
    });
    await b.step('tasdiqlangan: Tahrirlash YO‘Q, "Tuzatish kiritish" BOR, /edit → 403', async () => {
        await b.goto(`${T}/visits/${S.visitC}`); await sleep(900);
        const have = await buttonsOnView();
        if (have['Tahrirlash'] || have['Tasdiqlash'] || have['Qaytarish'] || have['Tasdiqqa yuborish'] || !have['Tuzatish kiritish']) throw new Error(J(have));
        const st = await b.goto(`${T}/visits/${S.visitC}/edit`);
        if (st !== 403) throw new Error('edit HTTP ' + st);
    });
    await b.step('tasdiqlash: usta yuborgan visit1 (egasiz mashina) → confirmed, self_confirmed=false', async () => {
        if (visitRow(S.visit1, 'status') === 'confirmed') return 'allaqachon';
        await b.goto(`${T}/visits`); await waitRows(); await sleep(700);
        // jadvaldagi ikonka-tugma orqali
        const ok = await b.eval(`(()=>{const r=[...document.querySelectorAll('main tbody tr')].find(r=>r.innerText.includes('12 500 km')&&r.innerText.includes('Yuborilgan'));if(!r)return 'qator yo‘q';const btn=[...r.querySelectorAll('button')].find(x=>/Tasdiqlash/.test((x.title||'')+(x.getAttribute('aria-label')||'')+(x.innerText||'')));if(!btn)return 'tugma yo‘q: '+[...r.querySelectorAll('button,a')].map(x=>x.title||x.getAttribute('aria-label')||x.innerText).join(',');btn.click();return true})()`);
        if (ok !== true) throw new Error(ok);
        await waitModal(); await sleep(400);
        await clickModal('Tasdiqlash'); await b.waitText('Tashrif tasdiqlandi', 40000); await sleep(1200);
        const row = visitRow(S.visit1, `status||'|'||confirmed_by_user_id||'|'||self_confirmed||'|'||odometer_anomaly`);
        if (row !== 'confirmed|3|false|false') throw new Error('DB: ' + row);
        return 'jadval ikonka-tugmasi orqali · ' + row;
    });

    // --- o‘zi yaratib o‘zi tasdiqlash + anomaliya ---
    const selfDone = !!S.visitSelf && visitRow(S.visitSelf, 'status') === 'confirmed';
    if (selfDone) b.ok('o‘zi tasdiqlash oqimi oldingi ishga tushirishda bajarilgan', visitRow(S.visitSelf, `status||'|self='||self_confirmed||'|anomaly='||odometer_anomaly`));
    if (!selfDone) {
    await b.step('admin o‘zi yaratadi (probeg 9 000 < 12 500) → yuborishda anomaliya ogohlantirishi', async () => {
        if (!S.visitSelf || visitRow(S.visitSelf, `status||created_by_user_id`) !== 'draft3') { S.visitSelf = await quickVisit(S.vehA, 9000, 'Admin o‘zi kiritgan: yurish qismi diagnostikasi'); save(); }
        else { await b.goto(`${T}/visits/${S.visitSelf}`); await sleep(1000); }
        const n = await submitCurrent();
        const row = visitRow(S.visitSelf, `status||'|'||odometer_anomaly`);
        if (row !== 'submitted|true') throw new Error('DB: ' + row);
        if (!/probeg oldingi tasdiqlangan yozuvdan kam/i.test(n)) throw new Error('ogohlantirish yo‘q: ' + n);
        return n.replace(/\n/g, ' ').slice(0, 160);
    });
    await shot('29-anomaly-submitted');
    await b.step('o‘zi tasdiqlash: modal "o‘zingiz yaratgansiz" deydi → self_confirmed=true', async () => {
        await b.goto(`${T}/visits/${S.visitSelf}`); await sleep(900);
        await click('Tasdiqlash', 'main button'); await waitModal(); await sleep(500);
        const mt = await b.eval(`[...document.querySelectorAll('.fi-modal-window')].filter(e=>e.offsetParent!==null).map(e=>e.innerText).join(' ').replace(/\\s+/g,' ')`);
        if (!/o‘zingiz yaratgansiz/.test(mt)) throw new Error('modal matni: ' + mt);
        await clickModal('Tasdiqlash'); await b.waitText('Tashrif tasdiqlandi', 40000); await sleep(1200);
        const row = visitRow(S.visitSelf, `status||'|'||self_confirmed||'|'||odometer_anomaly||'|'||confirmed_by_user_id`);
        if (row !== 'confirmed|true|true|3') throw new Error('DB: ' + row);
        return row;
    });
    }
    await b.step('ko‘rish sahifasi: anomaliya belgisi, "o‘zi tasdiqlagan" omili va ishonch bali', async () => {
        await b.goto(`${T}/visits/${S.visitSelf}`); await sleep(1000);
        const t = await mainText();
        for (const x of ['Probeg anomaliyasi', "Yaratuvchining o‘zi tasdiqlagan", 'Ishonch darajasi', '/ 100']) if (!t.includes(x)) throw new Error('yo‘q: ' + x);
        const score = Number((t.match(/(\d+) \/ 100/) || [])[1]);
        S.selfScore = score; save();
        if (!(score < 60)) throw new Error('ishonch bali past emas: ' + score);
        return 'ball ' + score + ' · ' + (t.match(/\d+ \/ 100[^\n]*/) || [''])[0];
    });
    await shot('30-anomaly-self-confirmed-view');
    await health('anomaliyali tashrif');
    await b.step('jadval: anomaliya filtri va ishonch belgisi', async () => {
        await b.goto(`${T}/visits?filters[odometer_anomaly][value]=1`); await waitRows(); await perPage(50); await sleep(900);
        const t = await mainText();
        if (!t.includes('9 000 km')) throw new Error('anomaliyali yozuv filtrda yo‘q');
        // Eskirgan kutilma tuzatildi: har ishga tushirishdagi yangi 12 500 km qoralama tuzatish (12 650) dan kam — u ham
        // anomaliya. Filtr natijasi DB bilan solishtiriladi va har qatorda anomaliya belgisi bo‘lishi tekshiriladi.
        const rows = await b.eval(`[...document.querySelectorAll('main tbody tr')].map(r=>!!r.querySelector('.fi-color-danger, [class*=danger]'))`);
        const db = Number(sql(`select count(*) from service_visits where workshop_id=1 and odometer_anomaly`));
        if (rows.length !== db) throw new Error(`filtr ishlamadi: jadval ${rows.length} != DB ${db}`);
        if (rows.some((x) => !x)) throw new Error('filtrda anomaliyasiz qator bor');
        return rows.length + ' qator · ' + t.replace(/\s+/g, ' ').match(/9 000 km.{0,80}/)[0];
    });
    await shot('31-table-anomaly-filter');
    await b.step('usta yaratgan-admin tasdiqlagan yozuv bali o‘zi tasdiqlagandan yuqori', async () => {
        await b.goto(`${T}/visits/${S.visit1}`); await sleep(900);
        const t = await mainText(); const score = Number((t.match(/(\d+) \/ 100/) || [])[1]);
        S.visit1Score = score; save();
        if (!(score > S.selfScore)) throw new Error(`visit1 ${score} <= self ${S.selfScore}`);
        return `visit1 ${score} > self ${S.selfScore}`;
    });

    // --- tuzatish ---
    const corrDone = !!S.visitCorr && visitRow(S.visitCorr, 'status') !== '';
    if (corrDone) b.ok('tuzatish yozuvi oldingi ishga tushirishda yaratilgan', S.visitCorr + ' · ' + visitRow(S.visitCorr, `status||'|'||odometer_km`));
    if (!corrDone) {
    await b.step('tuzatish: modal asl qiymatlar bilan to‘ldirilgan', async () => {
        await click('Tuzatish kiritish', 'main button'); await waitModal(); await sleep(1200);
        const km = await b.eval(`document.querySelector(${J(id('mountedActionSchema0.odometer_km'))}).value`);
        const n = (await itemKeys()).length;
        if (km !== '12500' || n !== 3) throw new Error(`km=${km} ishlar=${n}`);
        await shot('32-correction-modal');
        return `km=${km}, ishlar=${n}`;
    });
    await b.step('tuzatish: noto‘g‘ri probeg (-1) rad etiladi', async () => {
        await b.fill(id('mountedActionSchema0.odometer_km'), '-1'); await noValidate();
        await clickModal('Qoralama yaratish'); await sleep(1800);
        const e = await fieldErrors();
        if (!(await modalOpen()) || !e) throw new Error('rad etilmadi');
        return e;
    });
    await b.step('tuzatish: saqlash → yangi qoralama asl yozuvga bog‘langan', async () => {
        const before = sql(`select count(*) from service_visits`);
        await b.fill(id('mountedActionSchema0.odometer_km'), '12650');
        const keys = await itemKeys();
        await b.fill(id('mountedActionSchema0.items.' + keys[0] + '.description'), 'Motor moyi va filtri almashtirildi (tuzatildi: 5W-40)');
        await clickModal('Qoralama yaratish');
        await b.waitText('Tuzatish qoralamasi yaratildi'); await sleep(1500);
        S.visitCorr = (await b.path()).split('/').pop(); save();
        const row = visitRow(S.visitCorr, `status||'|'||odometer_km||'|'||(amends_visit_id=(select id from service_visits where public_id='${S.visit1}'))||'|'||created_by_user_id`);
        if (row !== 'draft|12650|true|3') throw new Error('DB: ' + row + ' (oldin ' + before + ')');
        const t = await mainText();
        if (!t.includes('Tuzatilgan asl yozuv') || !t.includes("Asl yozuvni ko‘rish")) throw new Error('asl yozuvga havola yo‘q');
        return S.visitCorr + ' · ' + row;
    });
    await shot('33-correction-draft-view');
    }
    await b.step('asl yozuv o‘zgarmagan (immutable) va "tuzatish kiritilgan" belgisi bor', async () => {
        await b.goto(`${T}/visits/${S.visitCorr}`); await sleep(1000);
        const row = visitRow(S.visit1, `status||'|'||odometer_km`);
        if (row !== 'confirmed|12500') throw new Error('asl yozuv o‘zgardi: ' + row);
        await click("Asl yozuvni ko‘rish", 'main a'); await sleep(1500);
        if (!(await b.path()).endsWith(S.visit1)) throw new Error('havola: ' + (await b.path()));
        const t = await mainText();
        if (!/Tuzatish kiritilgan|tuzatilgan/i.test(t)) throw new Error('asl yozuvda tuzatish belgisi yo‘q');
        return (t.match(/[^\n]*(Tuzatish kiritilgan|uzatilgan)[^\n]*/) || [''])[0];
    });
    await shot('34-original-with-correction');
    await b.step('asl yozuvdan tuzatish yozuviga havola bor (ikkalasi bog‘langan ko‘rinadi)', async () => {
        const href = await b.eval(`[...document.querySelectorAll('main a')].map(a=>a.getAttribute('href')||'').find(h=>h.endsWith(${J('/visits/' + S.visitCorr)}))||null`);
        if (!href) throw new Error('asl yozuv sahifasida tuzatish yozuviga havola yo‘q');
    });
    await b.step('bir yozuvga ikkinchi tuzatish yaratib bo‘lmaydi', async () => {
        const before = sql(`select count(*) from service_visits`);
        const has = await hasButton('Tuzatish kiritish', 'main');
        if (has) {
            await click('Tuzatish kiritish', 'main button'); await waitModal(); await sleep(900);
            await clickModal('Qoralama yaratish'); await sleep(2200);
        }
        const n = await notifText();
        if (sql(`select count(*) from service_visits`) !== before) throw new Error('ikkinchi tuzatish yaratildi');
        await closeNotifs();
        if (await modalOpen()) { await dismiss(); await sleep(500); }
        return has ? 'tugma ko‘rinadi, bosilganda: ' + n.replace(/\n/g, ' ').slice(0, 120) : 'tugma yashirilgan';
    });
    await b.step('tuzatishni yuborish va tasdiqlash → ikkalasi ham jadvalda', async () => {
        if (visitRow(S.visitCorr, 'status') === 'draft') { await b.goto(`${T}/visits/${S.visitCorr}`); await sleep(1000); await submitCurrent(); }
        if (visitRow(S.visitCorr, 'status') === 'submitted') {
            await b.goto(`${T}/visits/${S.visitCorr}`); await sleep(1000);
            await click('Tasdiqlash', 'main button'); await waitModal(); await sleep(400);
            await clickModal('Tasdiqlash'); await b.waitText('Tashrif tasdiqlandi', 40000); await sleep(1200);
        }
        const row = visitRow(S.visitCorr, `status||'|'||self_confirmed`) + ' / asl: ' + visitRow(S.visit1, `status||'|'||odometer_km`);
        if (row !== 'confirmed|true / asl: confirmed|12500') throw new Error(row);
        await b.goto(`${T}/visits?search=${S.vinA}`); await waitRows(); await sleep(1500);
        const t = await mainText();
        if (!t.includes('12 500 km') || !t.includes('12 650 km')) throw new Error('ikkalasi ko‘rinmaydi');
        if (t.includes('Chazor')) throw new Error('qidiruv filtrlamadi');
        return row;
    });
    await shot('35-table-original-and-correction');
    await b.step('FindVehicle tarixida asl + tuzatish yozuvi belgilari', async () => {
        const t = await findVehicle(S.vinA);
        if (!t.includes('Tuzatish')) throw new Error('"Tuzatish" belgisi yo‘q');
        if (!t.includes('Probeg anomaliyasi')) throw new Error('anomaliya belgisi yo‘q');
        return t.replace(/\s+/g, ' ').slice(t.indexOf('Xizmat tarixi'), t.indexOf('Xizmat tarixi') + 200);
    });
    await shot('36-find-history-admin');
    await b.step('tasdiqlangan yozuvni DB darajasida ham o‘zgartirib bo‘lmaydi (trigger)', async () => {
        if (visitRow(S.visit1, 'status') !== 'confirmed') throw new Error('old shart bajarilmadi: visit1 tasdiqlanmagan — sinov o‘tkazilmadi');
        let err = '';
        try { sql(`update service_visits set odometer_km=1 where public_id='${S.visit1}'`); } catch (e) { err = String(e.stderr || e.message); }
        if (visitRow(S.visit1, 'odometer_km') !== '12500') throw new Error('DB UPDATE o‘tdi!');
        return err.replace(/\s+/g, ' ').slice(0, 120);
    });
    save();
}

// =====================================================================================
// 5. ADMIN: xodimlar, ustaxona profili, nizolar
// =====================================================================================
const memberRow = (needle) => b.eval(`(()=>{const r=[...document.querySelectorAll('main tbody tr')].find(r=>r.innerText.includes(${J(needle)}));if(!r)return null;return {text:r.innerText.replace(/\\s+/g,' '),actions:[...r.querySelectorAll('button,a')].map(x=>(x.innerText||x.title||x.getAttribute('aria-label')||'').trim()).filter(Boolean)}})()`);
const clickRowAction = (needle, action) => b.eval(`(()=>{const r=[...document.querySelectorAll('main tbody tr')].find(r=>r.innerText.includes(${J(needle)}));if(!r)return 'qator yo‘q';const x=[...r.querySelectorAll('button,a')].find(x=>((x.innerText||'')+(x.title||'')+(x.getAttribute('aria-label')||'')).includes(${J(action)}));if(!x)return 'tugma yo‘q';x.scrollIntoView({block:'center'});x.click();return true})()`);
const fmtPhone = (p) => p; // jadvalda telefon qanday ko‘rsatilishidan qat'i nazar oxirgi 7 raqam bo‘yicha qidiramiz
async function invite(phone, roleLabel = null) {
    await b.goto(T + '/members'); await b.waitText('Xodim taklif qilish', 40000); await sleep(900);
    await click('Xodim taklif qilish', 'main button'); await waitModal(); await sleep(600);
    await b.fill(id('mountedActionSchema0.phone'), phone);
    if (roleLabel) await pickSelect('mountedActionSchema0.role', roleLabel);
    await noValidate();
    await clickModal('Taklif qilish'); await sleep(2500);
    const out = { n: (await notifText()).replace(/\n/g, ' '), e: await fieldErrors(), open: await modalOpen() };
    await closeNotifs();
    if (out.open) { await dismiss(); await sleep(600); }
    return out;
}
/** Xodimlar jadvalidagi qator amali + tasdiq modali orqali faollik holatini o‘zgartiradi. */
async function setActive(name, on) {
    await b.goto(T + '/members'); await b.waitText(name, 40000); await sleep(700);
    const c = await clickRowAction(name, on ? 'Faollashtirish' : 'Faolsizlantirish'); if (c !== true) throw new Error(c);
    await waitModal(); await sleep(500);
    const mt = await b.eval(`[...document.querySelectorAll('.fi-modal-window')].filter(e=>e.offsetParent!==null).map(e=>e.innerText).join(' ').replace(/\\s+/g,' ')`);
    await clickModal('Tasdiqlash');
    await b.waitText(on ? 'Xodim qayta faollashtirildi' : 'Xodim faolsizlantirildi', 40000); await sleep(900);
    await closeNotifs();
    return mt;
}
/** Xodimlar jadvalidagi "Rolni o‘zgartirish" amali orqali rolni o‘zgartiradi. Bildirishnoma matnini qaytaradi. */
async function changeRole(name, roleLabel) {
    await b.goto(T + '/members'); await b.waitText(name, 40000); await sleep(700);
    const c = await clickRowAction(name, "Rolni o‘zgartirish"); if (c !== true) throw new Error(c);
    await waitModal(); await sleep(600);
    if (!(await pickSelect('mountedActionSchema0.role', roleLabel))) throw new Error('rol varianti: ' + roleLabel);
    await clickModal('Saqlash'); await sleep(2200);
    const n = (await notifText()).replace(/\n/g, ' ');
    await closeNotifs();
    if (await modalOpen()) { await dismiss(); await sleep(500); }
    return n;
}
const member = (where) => sql(`select coalesce(user_id::text,'-')||'|'||coalesce(invited_phone,'-')||'|'||role||'|'||active from workshop_members where workshop_id=1 and ${where}`);

if (want('members')) {
    console.log('\n=== 5. ADMIN: xodimlar, profil, nizolar ===');
    await loginAs('turboAdmin');
    if (S.u1Id && member(`user_id=${S.u1Id}`).endsWith('|false')) await b.step('tayyorgarlik: oldingi ishga tushirishdan faolsiz qolgan sinov ustasi qayta faollashtiriladi', async () => { await setActive('E2E Ega Ustaxonachi', true); });
    // Idempotentlik: oldingi (uzilib qolgan) ishga tushirishdan sinov ustasi admin bo‘lib qolgan bo‘lsa — rol amali bilan
    // Usta'ga qaytariladi (Admin → Usta yo‘nalishi ham shu yerda sinaladi). Aks holda "2-usta" qadamlari admin sifatida o‘tadi.
    if (S.u1Id && /\|admin\|true$/.test(member(`user_id=${S.u1Id}`))) await b.step('tayyorgarlik: sinov ustasi Admin → Usta (rol amali)', async () => {
        const n = await changeRole('E2E Ega Ustaxonachi', 'Usta');
        if (!member(`user_id=${S.u1Id}`).endsWith('|mechanic|true')) throw new Error('DB: ' + member(`user_id=${S.u1Id}`) + ' · ' + n);
        return n;
    });
    await b.step('xodimlar ro‘yxati: faqat Turbo Servis xodimlari', async () => {
        await b.goto(T + '/members'); await b.waitText('Sardor Toshmatov', 40000); await sleep(600);
        const t = await mainText();
        if (!t.includes('Jasur Ergashev')) throw new Error('Jasur yo‘q');
        if (/Otabek Yusupov|Rustam Qodirov/.test(t)) throw new Error('boshqa ustaxona xodimi ko‘rinadi');
        const rows = await b.eval(`document.querySelectorAll('main tbody tr').length`);
        const db = sql(`select count(*) from workshop_members where workshop_id=1`);
        if (String(rows) !== db) throw new Error(`jadval ${rows} != DB ${db}`);
        return rows + ' ta';
    });
    await health('xodimlar');
    await shot('40-members');
    await b.step('taklif: noto‘g‘ri telefon ("12345") rad etiladi', async () => {
        const before = sql(`select count(*) from workshop_members`);
        const r = await invite('12345');
        if (sql(`select count(*) from workshop_members`) !== before) throw new Error('yozuv yaratildi');
        if (!r.n && !r.e) throw new Error('xabar yo‘q');
        return (r.n + ' ' + r.e).slice(0, 140);
    });
    await b.step('taklif: allaqachon a\'zo (+998900000011) rad etiladi', async () => {
        const r = await invite('+998900000011');
        if (!/allaqachon ustaxona a'zosi/.test(r.n)) throw new Error(J(r));
        return r.n.slice(0, 120);
    });
    await b.step('taklif: ro‘yxatdan o‘tmagan raqam → kutilayotgan taklif', async () => {
        S.invPhone = S.invPhone || '+99893' + String(Math.floor(1000000 + Math.random() * 8999999));
        if (member(`invited_phone='${S.invPhone}'`)) return 'mavjud';
        const r = await invite(S.invPhone);
        const row = member(`invited_phone='${S.invPhone}'`);
        save();
        if (row !== `-|${S.invPhone}|mechanic|true`) throw new Error('DB: ' + row + ' ' + J(r));
        if (!/Taklif yaratildi/.test(r.n)) throw new Error(J(r));
        return r.n.slice(0, 120);
    });
    await b.step('kutilayotgan taklif jadvalda "ro‘yxatdan o‘tmagan" deb ko‘rinadi', async () => {
        await b.goto(T + '/members'); await b.waitText('Sardor Toshmatov', 40000); await sleep(600);
        const r = await memberRow(S.invPhone.slice(-7)) || await memberRow("ro‘yxatdan o‘tmagan");
        if (!r || !/ro‘yxatdan o‘tmagan/.test(r.text) || !/Kutilmoqda/.test(r.text)) throw new Error(J(r));
        return r.text.slice(0, 140);
    });
    await b.step('taklif: shu raqamga qayta taklif rad etiladi', async () => {
        const r = await invite(S.invPhone);
        if (!/allaqachon yuborilgan/.test(r.n)) throw new Error(J(r));
        if (sql(`select count(*) from workshop_members where invited_phone='${S.invPhone}'`) !== '1') throw new Error('dublikat');
    });
    await b.step('taklif: mavjud foydalanuvchi (yangi akkaunt) → darhol usta sifatida qo‘shiladi', async () => {
        if (member(`user_id=${S.u1Id}`)) return 'mavjud: ' + member(`user_id=${S.u1Id}`);
        const r = await invite(S.u1Phone, 'Usta');
        const row = member(`user_id=${S.u1Id}`);
        if (row !== `${S.u1Id}|${S.u1Phone}|mechanic|true`) throw new Error('DB: ' + row + ' ' + J(r));
        if (!/Xodim qo‘shildi/.test(r.n)) throw new Error(J(r));
        return row;
    });
    await shot('41-members-after-invite');
    await b.step('rolni o‘zgartirish amali bor (TZ 2.3: "rolini o‘zgartiradi")', async () => {
        await b.goto(T + '/members'); await b.waitText('E2E Ega Ustaxonachi', 40000); await sleep(600);
        const r = await memberRow('E2E Ega Ustaxonachi');
        S.memberActions = r.actions; save();
        if (!r.actions.some((a) => /rol/i.test(a))) throw new Error('qator amallari: ' + J(r.actions) + ' — rolni o‘zgartirish tugmasi yo‘q');
        return J(r.actions);
    });
    await b.step('yangi usta (2-usta) kiradi: boshqa ustaning (Jasur) qoralamasini tahrirlay olmaydi', async () => {
        const jasurDraft = sql(`select public_id from service_visits where workshop_id=1 and status='draft' and created_by_user_id=4 order by id desc limit 1`);
        if (!jasurDraft) throw new Error('Jasurning qoralamasi yo‘q');
        const p = await loginAs(S.u1Phone);
        if (p !== T) throw new Error('panelga kirmadi: ' + p);
        await b.goto(`${T}/visits/${jasurDraft}`); await sleep(900);
        const have = await buttonsOnView();
        const st = await b.goto(`${T}/visits/${jasurDraft}/edit`);
        if (have['Tahrirlash'] || st !== 403) throw new Error(`Tahrirlash=${have['Tahrirlash']} edit HTTP ${st}`);
        await b.goto(T + '/visits'); await waitRows(); await sleep(600);
        const rowHasEdit = await b.eval(`[...document.querySelectorAll('main tbody tr')].some(r=>r.innerText.includes('Tahrirlash'))`);
        if (rowHasEdit) throw new Error('jadvalda boshqa ustaning qoralamasida Tahrirlash bor');
        return 'ko‘radi (o‘z ustaxonasi), tahrir 403';
    });
    await b.step('2-usta: /members → 403', async () => {
        const st = await b.goto(T + '/members'); if (st !== 403) throw new Error('HTTP ' + st);
    });

    await loginAs('turboAdmin');
    await b.step('faolsizlantirish: tasdiq modali → active=false', async () => {
        const mt = await setActive('E2E Ega Ustaxonachi', false);
        await shot('42-members-deactivated');
        S.deactivateModal = mt;
        if (member(`user_id=${S.u1Id}`).split('|')[3] !== 'false') throw new Error('DB: ' + member(`user_id=${S.u1Id}`));
        return mt.slice(0, 160);
    });
    await b.step('tasdiq modali tugmalari o‘zbekcha', async () => {
        if (/\b(Confirm|Cancel|Are you sure)\b/.test(S.deactivateModal)) throw new Error(S.deactivateModal);
        return S.deactivateModal.slice(-60);
    });
    await b.step('faolsizlangan usta panelga (Turbo Servis) kira olmaydi', async () => {
        const p = await loginAs(S.u1Phone).catch((e) => 'login xato: ' + e.message);
        const st = await b.goto(T); await sleep(600);
        const st2 = await b.goto(T + '/visits'); await sleep(400);
        const st3 = await b.goto(`${T}/visits/${S.visit1}`); await sleep(400);
        if ([st, st2, st3].some((x) => x === 200)) throw new Error(`faolsiz usta kirdi: ${st}/${st2}/${st3} (login → ${p})`);
        return `login → ${p}; panel HTTP ${st}/${st2}/${st3}`;
    });
    await shot('43-deactivated-member');
    await loginAs('turboAdmin');
    await b.step('rolni o‘zgartirish: Usta → Admin (jadval amali), audit yoziladi, yangi admin "Xodimlar"ni ko‘radi', async () => {
        // Oldingi qadamda faolsizlantirilgan — avval qayta faollashtiramiz.
        if (member(`user_id=${S.u1Id}`).endsWith('|false')) await setActive('E2E Ega Ustaxonachi', true);
        const mid = sql(`select id from workshop_members where workshop_id=1 and user_id=${S.u1Id}`);
        const audit0 = Number(sql(`select count(*) from audit_logs where action='workshop.member_role_changed' and entity_id=${mid}`));
        const n = await changeRole('E2E Ega Ustaxonachi', 'Admin');
        const row = member(`user_id=${S.u1Id}`);
        if (row !== `${S.u1Id}|${S.u1Phone}|admin|true`) throw new Error('DB: ' + row + ' · ' + n);
        if (!/Rol o‘zgartirildi/.test(n)) throw new Error('bildirishnoma: ' + n);
        const audit1 = Number(sql(`select count(*) from audit_logs where action='workshop.member_role_changed' and entity_id=${mid}`));
        if (audit1 !== audit0 + 1) throw new Error(`audit: ${audit0} → ${audit1}`);
        const p = await loginAs(S.u1Phone); if (p !== T) throw new Error('kira olmadi: ' + p);
        const nav = await b.eval(`document.querySelector('.fi-sidebar-nav').innerText.replace(/\\s+/g,' ')`);
        if (!/Xodimlar/.test(nav)) throw new Error('admin huquqi yo‘q: ' + nav);
        await loginAs('turboAdmin');
        return n + ' · ' + row;
    });
    await b.step('admin o‘z qatorida "Rolni o‘zgartirish" yo‘q (o‘z rolini o‘zgartira olmaydi)', async () => {
        await b.goto(T + '/members'); await b.waitText('Sardor Toshmatov', 40000); await sleep(600);
        const r = await memberRow('Sardor Toshmatov');
        if (r.actions.some((a) => /rol/i.test(a))) throw new Error(J(r.actions));
        return J(r.actions);
    });
    await b.step('ikkinchi adminni faolsizlantirish mumkin (oxirgi admin emas) → keyin Usta sifatida qayta taklif', async () => {
        await setActive('E2E Ega Ustaxonachi', false);
        if (!member(`user_id=${S.u1Id}`).endsWith('|admin|false')) throw new Error(member(`user_id=${S.u1Id}`));
        await invite(S.u1Phone, 'Usta');
        const row = member(`user_id=${S.u1Id}`);
        if (row !== `${S.u1Id}|${S.u1Phone}|mechanic|true`) throw new Error('DB: ' + row);
        return row;
    });
    await b.step('qayta faollashtirish tugmasi orqali: faolsizlantirish → "Faollashtirish" → usta yana kira oladi', async () => {
        await setActive('E2E Ega Ustaxonachi', false);
        await setActive('E2E Ega Ustaxonachi', true);
        if (member(`user_id=${S.u1Id}`).split('|')[3] !== 'true') throw new Error('DB: ' + member(`user_id=${S.u1Id}`));
        try {
            const p = await loginAs(S.u1Phone); if (p !== T) throw new Error('kira olmadi: ' + p);
            const st = await b.goto(T + '/members'); if (st !== 403) throw new Error('usta /members HTTP ' + st);
        } finally { await loginAs('turboAdmin'); }
    });
    await b.step('kutilayotgan taklif qatorida taklif qilingan telefon raqami ko‘rinadi', async () => {
        await b.goto(T + '/members'); await b.waitText('Sardor Toshmatov', 40000); await sleep(700);
        const r = await memberRow("ro‘yxatdan o‘tmagan");
        if (!r) throw new Error('qator yo‘q');
        if (!r.text.replace(/\s/g, '').includes(S.invPhone.slice(-7))) throw new Error('qatorda raqam yo‘q: "' + r.text + '" — admin kimni taklif qilganini ko‘ra olmaydi ("Taklif raqami" ustuni sukut bo‘yicha yashirin)');
    });
    await b.step('admin o‘zini faolsizlantira olmaydi', async () => {
        await b.goto(T + '/members'); await b.waitText('Sardor Toshmatov', 40000); await sleep(600);
        const c = await clickRowAction('Sardor Toshmatov', 'Faolsizlantirish');
        let msg = 'tugma yashirilgan';
        if (c === true) {
            await waitModal(); await sleep(500);
            await b.eval(`(()=>{const m=[...document.querySelectorAll('.fi-modal-window')].filter(e=>e.offsetParent!==null).pop();const x=[...m.querySelectorAll('.fi-modal-footer button')][0];x.click();return true})()`);
            await sleep(2500); msg = (await notifText()).replace(/\n/g, ' '); await closeNotifs();
            if (!/O‘zingizni faolsizlantira olmaysiz|oxirgi admin/.test(msg)) throw new Error('xabar: ' + msg);
        }
        if (member('user_id=3') !== '3|-|admin|true' && !member('user_id=3').endsWith('|admin|true')) throw new Error('DB: ' + member('user_id=3'));
        return msg;
    });
    await b.step('demo ustasi (Jasur) hanuz faol', async () => {
        if (!member('user_id=4').endsWith('|mechanic|true')) throw new Error(member('user_id=4'));
    });

    // --- ustaxona profili ---
    await b.step('ustaxona profili: admin uchun ochiladi, STIR o‘zgartirib bo‘lmaydi', async () => {
        const st = await b.goto(T + '/profile'); await sleep(1000);
        if (st !== 200) throw new Error('HTTP ' + st);
        const stir = await b.eval(`(()=>{const e=document.querySelector(${J(id('form.stir'))});return e?{v:e.value,dis:e.disabled||e.readOnly}:null})()`);
        if (!stir || stir.v !== '305123456' || !stir.dis) throw new Error(J(stir));
        S.profileOrig = await b.eval(`Object.fromEntries(['name','phone','city','address','lat','lng'].map(k=>[k,document.querySelector('[id="form.'+k+'"]').value]))`); save();
        return J(S.profileOrig);
    });
    await health('ustaxona profili');
    await shot('44-profile');
    await b.step('profil: bo‘sh nom / noto‘g‘ri kenglik (95) / noto‘g‘ri telefon rad etiladi', async () => {
        await b.fill(id('form.name'), ''); await b.fill(id('form.lat'), '95'); await b.fill(id('form.phone'), 'abc');
        await noValidate(); await click("O‘zgarishlarni saqlash", 'main button'); await sleep(2200);
        const e = await fieldErrors(); const n = (await notifText()).replace(/\n/g, ' ');
        const db = sql(`select name||'|'||phone||'|'||coalesce(lat::text,'') from workshops where id=1`);
        await closeNotifs();
        if (!db.startsWith('Turbo Servis|')) throw new Error('DB o‘zgardi: ' + db);
        if (db.includes('abc')) throw new Error('telefon "abc" saqlandi');
        const cnt = (e.match(/\|\|/g) || []).length + (e ? 1 : 0);
        if (cnt < 3) throw new Error(`3 ta maydon xatosi kutilgan, ${cnt} ta: "${e}" notif="${n}"`);
        return e.slice(0, 200);
    });
    await b.step('profil: manzilni o‘zgartirish saqlanadi (keyin asl holiga qaytariladi)', async () => {
        await b.goto(T + '/profile'); await sleep(1000);
        const orig = S.profileOrig.address;
        await b.fill(id('form.address'), orig + ' (E2E)');
        await click("O‘zgarishlarni saqlash", 'main button'); await b.waitText('Profil saqlandi', 40000); await sleep(800);
        if (sql(`select address from workshops where id=1`) !== orig + ' (E2E)') throw new Error('saqlanmadi');
        await b.goto(T + '/profile'); await sleep(1000);
        await b.fill(id('form.address'), orig);
        await click("O‘zgarishlarni saqlash", 'main button'); await b.waitText('Profil saqlandi', 40000); await sleep(800);
        if (sql(`select address from workshops where id=1`) !== orig) throw new Error('qaytarilmadi!');
    });
    await b.step('profil: STIR/slug/holatni Livewire orqali majburan o‘zgartirib bo‘lmaydi', async () => {
        await b.goto(T + '/profile'); await sleep(1000);
        await wire(`async w=>{try{await w.$set('data.stir','999999999')}catch(e){};try{await w.$set('data.status','blocked')}catch(e){};try{await w.$set('data.slug','hack')}catch(e){}}`).catch(() => {});
        await click("O‘zgarishlarni saqlash", 'main button'); await sleep(2500);
        const db = sql(`select stir||'|'||slug||'|'||status from workshops where id=1`);
        await closeNotifs();
        if (db !== '305123456|turbo-servis|verified') throw new Error('DB: ' + db);
        return db;
    });

    // --- nizolar ---
    await b.step('nizolar (Turbo): ochiq nizo yo‘q bo‘lsa — sinov egasi o‘z mashinasidagi tasdiqlangan yozuvga e\'tiroz bildiradi', async () => {
        // Har ishga tushirish o‘z mashinasida (vehC) yangi nizo ochadi — javob oqimi har safar sinaladi.
        const q = `select d.public_id||'|'||d.status from disputes d join service_visits v on v.id=d.service_visit_id where v.public_id='${S.visitC}' order by d.id desc limit 1`;
        if (!sql(q)) {
            if (!S.visitC || visitRow(S.visitC, 'status') !== 'confirmed') throw new Error('old shart yo‘q: visitC tasdiqlanmagan');
            await loginAs(S.u1Phone, 'garage');
            await b.goto('/garage/vehicles/' + S.vehC); await sleep(2000);
            await b.eval(`[...document.querySelectorAll('button')].find(e=>/30 000 km/.test(e.innerText)).click()`); await sleep(1200);
            await b.eval(`[...document.querySelectorAll('button')].find(e=>e.offsetParent&&/tiroz bildirish/.test(e.innerText)).click()`); await sleep(1200);
            const ok = await b.eval(`(()=>{const d=[...document.querySelectorAll('[role=dialog]')].pop();const t=d&&d.querySelector('textarea');if(!t)return false;t.setAttribute('data-reason','1');return true})()`);
            if (!ok) throw new Error('e\'tiroz dialogi topilmadi');
            await b.fill('[data-reason="1"]', 'E2E: bu ish bajarilmagan deb hisoblayman, probeg ham boshqacha edi.');
            await b.eval(`(()=>{const d=[...document.querySelectorAll('[role=dialog]')].pop();(d.querySelector('button[type=submit]')||[...d.querySelectorAll('button')].pop()).click()})()`);
            await sleep(2500);
            await loginAs('turboAdmin');
        }
        const row = sql(q); if (!row) throw new Error('nizo yaratilmadi');
        S.turboDispute = row.split('|')[0]; save();
        return row + ' · tashrif holati: ' + visitRow(S.visitC, 'status');
    });
    await b.step('nizolar ro‘yxati (admin): faqat Turbo nizosi, "Ochiq nizolar" hisoblagichi', async () => {
        if (currentUser !== 'turboAdmin') await loginAs('turboAdmin');
        const st = await b.goto(T + '/disputes'); await waitRows(); await perPage(50); await sleep(900);
        const t = await mainText();
        if (st !== 200) throw new Error('HTTP ' + st);
        if (/Avto Usta Pro|68 400/.test(t)) throw new Error('boshqa ustaxona nizosi ko‘rinadi');
        if (!t.includes('Chevrolet Onix')) throw new Error('nizo ro‘yxatda yo‘q');
        const rows = await b.eval(`document.querySelectorAll('main tbody tr').length`);
        const db = sql(`select count(*) from disputes d join service_visits v on v.id=d.service_visit_id where v.workshop_id=1`);
        if (String(rows) !== db) throw new Error(`jadval ${rows} != DB ${db}`);
        return rows + ' ta';
    });
    await shot('45-disputes-admin');
    if (S.turboDispute && sql(`select status from disputes where public_id='${S.turboDispute}'`) === 'open') {
        await b.step('usta nizoga javob yoza olmaydi (tugma yo‘q, majburlab chaqirish ham ishlamaydi)', async () => {
            await loginAs('turboMechanic');
            const st = await b.goto(`${T}/disputes/${S.turboDispute}`); await sleep(1000);
            if (st !== 200) throw new Error('HTTP ' + st);
            if (await hasButton('Javob yozish', 'main')) throw new Error('usta uchun "Javob yozish" tugmasi bor');
            await wire(`async w=>{try{await w.mountAction('respond');await new Promise(r=>setTimeout(r,800));await w.callMountedAction()}catch(e){}}`).catch(() => {});
            await sleep(1200);
            if (sql(`select status from disputes where public_id='${S.turboDispute}'`) !== 'open') throw new Error('holat o‘zgardi');
            await loginAs('turboAdmin');
        });
        await b.step('admin: nizo sahifasi — egasining e\'tirozi ko‘rinadi, shaxsiy telefon yo‘q', async () => {
            await b.goto(`${T}/disputes/${S.turboDispute}`); await sleep(1000);
            const t = await mainText();
            if (!t.includes('bu ish bajarilmagan')) throw new Error('e\'tiroz matni yo‘q');
            if (t.includes(S.u1Phone) || t.includes(S.u1Phone.slice(4))) throw new Error('egasining telefoni ko‘rinadi');
        });
        await health('nizo ko‘rish');
        await shot('46-dispute-view');
        await b.step('admin: javob — bo‘sh va juda qisqa matn rad etiladi', async () => {
            await click('Javob yozish', 'main button'); await waitModal(); await sleep(500);
            await noValidate(); await clickModal('Yuborish'); await sleep(1800);
            const e1 = await fieldErrors();
            await b.fill(id('mountedActionSchema0.response'), 'qisqa'); await noValidate();
            await clickModal('Yuborish'); await sleep(1800);
            const e2 = await fieldErrors();
            if (!e1 || !e2 || !(await modalOpen())) throw new Error(`"${e1}" / "${e2}"`);
            if (sql(`select status from disputes where public_id='${S.turboDispute}'`) !== 'open') throw new Error('holat o‘zgardi');
            return e1 + ' / ' + e2;
        });
        await b.step('admin: javob yuboriladi → holat "ustaxona javob berdi"', async () => {
            await b.fill(id('mountedActionSchema0.response'), 'Ish bajarilgan: ko‘rik dalolatnomasi va usta imzosi mavjud. Probeg spidometrdan yozib olingan.');
            await clickModal('Yuborish'); await b.waitText('Javob yuborildi', 40000); await sleep(1200);
            const row = sql(`select status||'|'||(workshop_response is not null) from disputes where public_id='${S.turboDispute}'`);
            if (row !== 'workshop_responded|true') throw new Error(row);
            const t = await mainText();
            if (!t.includes('ko‘rik dalolatnomasi')) throw new Error('javob sahifada ko‘rinmaydi');
            return row;
        });
        await shot('47-dispute-responded');
    } else {
        await b.step('nizoga javob oldingi ishga tushirishda yozilgan', async () => sql(`select status from disputes where public_id='${S.turboDispute}'`));
    }
    await b.step('javob berilgan nizoda "Javob yozish" tugmasi yashiriladi (qayta javob baribir rad etiladi)', async () => {
        await b.goto(`${T}/disputes/${S.turboDispute}`); await sleep(1000);
        if (sql(`select status from disputes where public_id='${S.turboDispute}'`) !== 'workshop_responded') return 'nizo holati boshqa — o‘tkazib yuborildi';
        if (!(await hasButton('Javob yozish', 'main'))) return 'tugma yashirilgan';
        const before = sql(`select workshop_response from disputes where public_id='${S.turboDispute}'`);
        await click('Javob yozish', 'main button'); await waitModal(); await sleep(500);
        await b.fill(id('mountedActionSchema0.response'), 'Ikkinchi javob: bu matn saqlanmasligi kerak.');
        await clickModal('Yuborish'); await sleep(2500);
        const n = (await notifText()).replace(/\n/g, ' '); await closeNotifs(); await dismiss();
        if (sql(`select workshop_response from disputes where public_id='${S.turboDispute}'`) !== before) throw new Error('javob USTIDAN YOZILDI');
        throw new Error('tugma hanuz ko‘rinadi; forma to‘ldirilgach xato chiqadi: "' + n + '"');
    });
    await b.step('nizoli tashrif: holati "disputed", tahrir yo‘q, tuzatish kiritish mumkin', async () => {
        await b.goto(`${T}/visits/${S.visitC}`); await sleep(1000);
        const have = await buttonsOnView(); const st = visitRow(S.visitC, 'status');
        if (st !== 'disputed' || have['Tahrirlash'] || have['Tasdiqlash'] || !have['Tuzatish kiritish']) throw new Error(st + ' ' + J(have));
        const t = await mainText();
        if (!t.includes('Nizolar') || !t.includes('bu ish bajarilmagan')) throw new Error('tashrif sahifasida nizo bo‘limi yo‘q');
        return st + ' · ' + ((t.match(/\d+ \/ 100[^\n]*/) || [''])[0]);
    });
    await health('nizolar (admin)');
    await shot('45-disputes-admin');
    save();
}

// =====================================================================================
// 6. TENANT IZOLYATSIYASI
// =====================================================================================
if (want('isolation')) {
    console.log('\n=== 6. Tenant izolyatsiyasi ===');
    await loginAs('turboMechanic');
    const proVisit = sql(`select public_id from service_visits where workshop_id=2 and status='confirmed' order by id limit 1`);
    const proVisitUnclaimed = sql(`select v.public_id from service_visits v where v.workshop_id=2 and v.vehicle_id=2 order by id limit 1`);
    const proDispute = sql(`select d.public_id from disputes d join service_visits v on v.id=d.service_visit_id where v.workshop_id=2 limit 1`);
    for (const sub of ['', '/visits', '/visits/create', '/vehicles', '/find-vehicle', '/disputes', '/members', '/redeem-grant', '/profile', `/visits/${proVisit}`, `/disputes/${proDispute}`]) {
        await b.step(`Turbo ustasi: ${P}${sub.replace(/[0-9A-Z]{26}/, '{id}')} → 403/404`, async () => {
            const st = await b.goto(P + sub); await sleep(300);
            const t = await b.text();
            if (![403, 404].includes(st)) throw new Error('HTTP ' + st);
            if (/Rustam Qodirov|Otabek Yusupov|68 400|49 800/.test(t)) throw new Error('ma\'lumot sizib chiqdi');
            return 'HTTP ' + st;
        });
    }
    for (const [label, pid] of [['egali mashina', proVisit], ['Gentra', proVisitUnclaimed]]) {
        await b.step(`Avto Usta Pro tashrifi (${label}) Turbo URL'ida → 404`, async () => {
            const st = await b.goto(`${T}/visits/${pid}`); const st2 = await b.goto(`${T}/visits/${pid}/edit`);
            if (st !== 404 || ![403, 404].includes(st2)) throw new Error(`view ${st}, edit ${st2}`);
            return `view ${st}, edit ${st2}`;
        });
    }
    await b.step('Avto Usta Pro nizosi Turbo URL\'ida → 404', async () => {
        const st = await b.goto(`${T}/disputes/${proDispute}`); if (st !== 404) throw new Error('HTTP ' + st);
    });
    await b.step('Turbo "Tashriflar" jadvali: faqat o‘z yozuvlari (DB bilan mos)', async () => {
        await b.goto(`${T}/visits`); await waitRows(); await perPage(50);
        const rows = await b.eval(`[...document.querySelectorAll('main tbody tr')].map(r=>r.innerText.replace(/\\s+/g,' '))`);
        const db = Number(sql(`select count(*) from service_visits where workshop_id=1`));
        if (rows.length !== db) throw new Error(`jadval ${rows.length} != DB ${db}`);
        if (rows.some((r) => /Rustam Qodirov|68 400|36 900|34 100|41 500|49 800/.test(r))) throw new Error('boshqa ustaxona yozuvi bor');
        return rows.length + ' ta';
    });
    await b.step('Turbo "Mashinalar" jadvali: faqat ruxsat etilgan mashinalar', async () => {
        await b.goto(`${T}/vehicles`); await waitRows(); await perPage(50);
        const vins = await b.eval(`[...document.querySelectorAll('main tbody tr')].map(r=>(r.innerText.match(/[A-HJ-NPR-Z0-9]{17}/)||[''])[0])`);
        const allowed = sql(`select string_agg(vin, ',') from vehicles v where created_by_workshop_id=1 or exists(select 1 from service_visits s where s.vehicle_id=v.id and s.workshop_id=1) or exists(select 1 from vehicle_access_grants g where g.vehicle_id=v.id and g.workshop_id=1 and g.redeemed_at is not null and g.revoked_at is null and g.expires_at>now()) or v.status='unclaimed'`).split(',');
        const extra = vins.filter((v) => !allowed.includes(v)); const missing = allowed.filter((v) => !vins.includes(v));
        if (extra.length) throw new Error('ortiqcha: ' + extra.join(','));
        if (missing.length) throw new Error('yetishmaydi: ' + missing.join(','));
        return vins.length + ' ta';
    });
    await b.step('global qidiruv: VIN bo‘yicha ishlaydi (o‘z mashinasi)', async () => {
        await b.goto(T); await sleep(900);
        await b.eval(`document.querySelector('.fi-global-search input').focus()`);
        await b.send('Input.insertText', { text: S.vinA }); await sleep(3000);
        const r = await b.eval(`(document.querySelector('.fi-global-search-results-ctn')||{innerText:''}).innerText.replace(/\\s+/g,' ')`);
        await shot('50-global-search');
        if (!r.includes(S.vinA)) throw new Error('natija yo‘q: ' + r.slice(0, 200));
        S.globalSearchResult = r;
        return r.slice(0, 160);
    });
    await health('global qidiruv');
    await b.step('global qidiruv natijasi mashina sahifasiga olib boradi', async () => {
        await b.eval(`document.querySelector('.fi-global-search-results-ctn a').click()`); await sleep(2500);
        const p = await b.path();
        if (!p.includes('/vehicles/' + S.vehA)) throw new Error('yo‘l: ' + p);
    });
    await b.step('global qidiruv: boshqa ustaxona ma\'lumoti chiqmaydi (usta ismi, Pro‘ga xos VIN)', async () => {
        const out = [];
        for (const q of ['Rustam', 'Avto Usta', 'Otabek', '+99890000002']) {
            await b.goto(T); await sleep(700);
            await b.eval(`document.querySelector('.fi-global-search input').focus()`);
            await b.send('Input.insertText', { text: q }); await sleep(2500);
            const r = await b.eval(`(document.querySelector('.fi-global-search-results-ctn')||{innerText:''}).innerText.replace(/\\s+/g,' ')`);
            out.push(q + ' → ' + (r || '(bo‘sh)').slice(0, 60));
            if (/Rustam Qodirov|Otabek Yusupov|Avto Usta Pro|68 400/.test(r)) throw new Error('sizib chiqdi: ' + r);
        }
        return out.join(' ; ');
    });
    await b.step('Turbo qoralamasining dalil fayli: mehmon (login qilmagan) ochа olmaydi', async () => {
        let ev = sql(`select e.public_id from service_evidence e join service_visits v on v.id=e.service_visit_id where v.workshop_id=1 and v.status='draft' order by e.id desc limit 1`);
        if (!ev) {
            // Oldingi qadamlar dalilli qoralamani yuborib/tasdiqlab yuborgan — himoyani aynan QORALAMA dalilida tekshirish uchun
            // Turbo qoralamasiga sinov dalili qo'shamiz (fayl shart emas: ruxsat fayldan oldin tekshiriladi).
            const draft = sql(`select id||'|'||created_by_user_id from service_visits where workshop_id=1 and status='draft' order by id desc limit 1`);
            if (!draft) throw new Error('Turbo qoralamasi yo‘q');
            const [vid, uid] = draft.split('|');
            ev = '01E2E' + Array.from({ length: 21 }, (_, i) => '0123456789ABCDEFGHJKMNPQRSTVWXYZ'[(Date.now() + i * 7) % 32]).join('');
            sql(`insert into service_evidence (public_id, service_visit_id, type, disk, path, original_name, mime, size, sha256, uploaded_by_user_id, created_at, updated_at) values ('${ev}', ${vid}, 'photo', 'local', 'evidence/e2e/${ev}.jpg', 'e2e.jpg', 'image/jpeg', 1, repeat('0', 64), ${uid}, now(), now())`);
        }
        S.draftEvidence = ev; save();
        await guestMode();
        const st = await b.goto('/evidence/' + ev); const p = await b.path();
        if (st === 200 && !p.includes('login')) throw new Error(`HTTP ${st} yo‘l ${p}`);
        return `HTTP ${st} → ${p}`;
    });

    // --- Avto Usta Pro tomonidan (faqat O‘QISH) ---
    await b.step('Pro ustasi kiradi (faqat o‘qish)', async () => { const p = await loginAs('proMechanic'); if (p !== P) throw new Error(p); });
    await b.step('Pro ustasi: Turbo paneli va Turbo tashrifi → 403/404', async () => {
        const a = await b.goto(T); const c = await b.goto(`${T}/visits/${S.visit1}`); const d = await b.goto(`${P}/visits/${S.visit1}`); const e = await b.goto(T + '/members');
        if (![403, 404].includes(a) || ![403, 404].includes(c) || d !== 404 || ![403, 404].includes(e)) throw new Error([a, c, d, e].join('/'));
        return [a, c, d, e].join('/');
    });
    await b.step('Pro ustasi: Turbo qoralamasining dalil fayli → 403', async () => {
        const st = await b.goto('/evidence/' + S.draftEvidence);
        if (st !== 403 && st !== 404) throw new Error('HTTP ' + st);
        return 'HTTP ' + st;
    });
    await b.step('Pro "Tashriflar" jadvalida Turbo yozuvlari yo‘q', async () => {
        await b.goto(`${P}/visits`); await waitRows(); await perPage(50);
        const rows = await b.eval(`[...document.querySelectorAll('main tbody tr')].map(r=>r.innerText.replace(/\\s+/g,' '))`);
        const db = Number(sql(`select count(*) from service_visits where workshop_id=2`));
        if (rows.length !== db) throw new Error(`jadval ${rows.length} != DB ${db}`);
        if (rows.some((r) => /Jasur Ergashev|Sardor Toshmatov|12 500|9 000 km/.test(r))) throw new Error('Turbo yozuvi bor');
        return rows.length + ' ta';
    });
    await b.step('FR-6.4: egasiz mashina (Turbo yaratgan vehA) tarixi tasdiqlangan boshqa ustaxonaga ochiq; Turbo QORALAMALARI ko‘rinmaydi', async () => {
        const t = await findVehicle(S.vinA, P);
        if (!t.includes('Xizmat tarixi') || !t.includes('Turbo Servis')) throw new Error('tarix yopiq');
        if (!t.includes('12 500 km')) throw new Error('tasdiqlangan yozuv yo‘q');
        if (t.includes('Qoralama') || t.includes('12 000 km')) throw new Error('Turbo qoralamasi boshqa ustaxonaga ko‘rindi');
        if (t.includes('Ochish')) throw new Error('boshqa ustaxona tashrifiga "Ochish" havolasi bor');
        if (/480 000|so‘m/.test(t)) throw new Error('narx ko‘rinadi');
        return t.replace(/\s+/g, ' ').slice(t.indexOf('Xizmat tarixi'), t.indexOf('Xizmat tarixi') + 160);
    });
    await shot('51-pro-sees-unclaimed-history');
    await b.step('Pro ustasi: egali + Turbo‘ga grant berilgan mashina (vehC) — tarix yopiq', async () => {
        const t = await findVehicle(S.vinC, P);
        if (!t.includes('Tarix yopiq') || t.includes('30 000 km')) throw new Error('tarix ko‘rindi');
    });
    save();
}

// =====================================================================================
// 7. Yangi foydalanuvchi ustaxona yaratadi (/workshop/new)
// =====================================================================================
async function registerUser(name) {
    await guestMode();
    const phone = '+99893' + String(Math.floor(1000000 + Math.random() * 8999999));
    await b.goto('/register');
    await b.waitFor(`!!document.querySelector('input[type=tel]')&&document.querySelectorAll('input[type=password]').length===2`, 25000, 'register formasi');
    await sleep(600);
    await b.eval(`document.querySelector('form input:not([type=tel]):not([type=password])').setAttribute('data-name','1');[...document.querySelectorAll('input[type=password]')].forEach((e,i)=>e.setAttribute('data-pw',i))`);
    await b.fill('[data-name="1"]', name);
    await b.type('input[type=tel]', phone.replace('+998', ''));
    await b.fill('[data-pw="0"]', 'password'); await b.fill('[data-pw="1"]', 'password');
    await b.eval(`document.querySelector('form button[type=submit]').click()`);
    await b.waitFor(`location.pathname.startsWith('/garage')`, 20000, 'ro‘yxatdan o‘tish');
    currentUser = phone;
    return phone;
}
const fval = (k) => b.eval(`(document.querySelector('[id="form.${k}"]')||document.querySelector('[id="data.${k}"]')||{}).value`);
const ffill = async (k, v) => { const sel = (await b.eval(`!!document.querySelector('[id="form.${k}"]')`)) ? id('form.' + k) : id('data.' + k); await b.fill(sel, v); };
const submitShop = () => click("Ustaxonani ro‘yxatdan o‘tkazish", 'button[type=submit]');
if (want('newshop')) {
    console.log('\n=== 7. Yangi ustaxona yaratish ===');
    await b.step('yangi foydalanuvchi (2-akkaunt) ro‘yxatdan o‘tadi', async () => {
        if (S.u2Phone && sql(`select count(*) from users where phone='${S.u2Phone}'`) === '1') return 'mavjud ' + S.u2Phone;
        S.u2Phone = await registerUser('E2E Yangi Ustaxona Egasi'); S.u2Id = sql(`select id from users where phone='${S.u2Phone}'`); save();
        return S.u2Phone;
    });
    await b.step('ustaxonasi yo‘q foydalanuvchi /workshop → /workshop/new ga yo‘naltiriladi', async () => {
        if (S.shopSlug) return 'ustaxona allaqachon yaratilgan';
        const p = await loginAs(S.u2Phone);
        if (p !== '/workshop/new') throw new Error('yo‘l: ' + p);
        const t = await b.text();
        if (!t.includes("Ustaxonani ro‘yxatdan o‘tkazish")) throw new Error('sarlavha yo‘q');
    });
    if (!S.shopSlug) {
        await health('/workshop/new');
        await shot('60-workshop-new');
        await b.step('ustaxonasi yo‘q foydalanuvchi Turbo paneliga kira olmaydi', async () => {
            const a = await b.goto(T); const c = await b.goto(T + '/visits'); const d = await b.goto(`${T}/visits/${S.visit1}`);
            if ([a, c, d].some((x) => ![403, 404].includes(x))) throw new Error([a, c, d].join('/'));
            return [a, c, d].join('/');
        });
        await b.step('/workshop/new: bo‘sh forma → majburiy maydon xatolari', async () => {
            await b.goto('/workshop/new'); await sleep(1000);
            await noValidate(); await submitShop(); await sleep(2200);
            const e = await fieldErrors();
            if ((e.match(/\|\|/g) || []).length < 4) throw new Error('5 ta xato kutilgan: ' + e);
            return e.slice(0, 200);
        });
        const base = { name: 'E2E Sinov Ustaxonasi ' + Math.floor(Math.random() * 900 + 100), phone: '+998711234567', city: 'Toshkent', address: 'Chilonzor 5-mavze, 12-uy' };
        await b.step('/workshop/new: STIR 5 raqam rad etiladi', async () => {
            await b.goto('/workshop/new'); await sleep(1000);
            for (const [k, v] of Object.entries(base)) await ffill(k, v);
            await ffill('stir', '12345');
            await noValidate(); await submitShop(); await sleep(2200);
            const e = await fieldErrors();
            if (sql(`select count(*) from workshops where name='${base.name}'`) !== '0') throw new Error('ustaxona yaratildi!');
            if (!/STIR|9 ta/i.test(e)) throw new Error('xato: ' + e);
            return e.slice(0, 160);
        });
        await shot('61-workshop-new-stir-error');
        await b.step('/workshop/new: STIR maskasi harflarni qabul qilmaydi', async () => {
            await ffill('stir', '');
            await b.eval(`(document.querySelector('[id="form.stir"]')||document.querySelector('[id="data.stir"]')).focus()`);
            await b.send('Input.insertText', { text: '12ab34' }); await sleep(400);
            const v = await fval('stir');
            if (/[a-z]/i.test(v)) throw new Error('qiymat: ' + v);
            return 'qiymat: ' + v;
        });
        await b.step('/workshop/new: band STIR (305123456) rad etiladi', async () => {
            await ffill('stir', '305123456');
            await noValidate(); await submitShop(); await sleep(2500);
            const e = await fieldErrors(); const n = (await notifText()).replace(/\n/g, ' ');
            if (sql(`select count(*) from workshops where stir='305123456'`) !== '1' || sql(`select count(*) from workshops where name='${base.name}'`) !== '0') throw new Error('dublikat yaratildi');
            if (!/band|mavjud|allaqachon|ro‘yxatdan o‘tgan/i.test(e + n)) throw new Error(`tushunarli xabar yo‘q: "${e}" "${n}"`);
            await closeNotifs();
            return (e + ' ' + n).slice(0, 160);
        });
        await b.step('/workshop/new: noto‘g‘ri telefon ("abc") rad etiladi', async () => {
            const stir = '4' + String(Math.floor(10000000 + Math.random() * 89999999));
            await ffill('stir', stir); await ffill('phone', 'abc');
            await noValidate(); await submitShop(); await sleep(2500);
            const e = await fieldErrors(); const n = (await notifText()).replace(/\n/g, ' ');
            const created = sql(`select count(*) from workshops where stir='${stir}'`);
            await closeNotifs();
            if (created !== '0') { S.shopSlug = sql(`select slug from workshops where stir='${stir}'`); S.shopBadPhone = true; save(); throw new Error('telefon "abc" bilan ustaxona yaratildi (slug ' + S.shopSlug + ')'); }
            if (!e && !n) throw new Error('xabar yo‘q');
            return (e + ' ' + n).slice(0, 160);
        });
        await b.step('/workshop/new: to‘g‘ri ma\'lumot → ustaxona "pending", foydalanuvchi admin', async () => {
            if (S.shopSlug) return 'oldingi qadamda yaratilib qoldi: ' + S.shopSlug;
            if (!(await b.path()).endsWith('/workshop/new')) { await b.goto('/workshop/new'); await sleep(1000); for (const [k, v] of Object.entries(base)) await ffill(k, v); }
            S.shopStir = '4' + String(Math.floor(10000000 + Math.random() * 89999999));
            await ffill('stir', S.shopStir); await ffill('phone', base.phone);
            await submitShop();
            await b.waitFor(`/^\\/workshop\\/[a-z0-9-]+$/.test(location.pathname)&&location.pathname!=='/workshop/new'`, 25000, 'ustaxona paneli');
            await sleep(1200);
            S.shopSlug = (await b.path()).split('/').pop(); save();
            const row = sql(`select w.status||'|'||w.stir||'|'||m.role||'|'||m.active||'|'||m.user_id from workshops w join workshop_members m on m.workshop_id=w.id where w.slug='${S.shopSlug}'`);
            if (row !== `pending|${S.shopStir}|admin|true|${S.u2Id}`) throw new Error('DB: ' + row);
            return S.shopSlug + ' · ' + row;
        });
    }
    if (S.shopSlug) {
        const N = '/workshop/' + S.shopSlug;
        if (currentUser !== S.u2Phone) await loginAs(S.u2Phone);
        await b.step('pending ustaxona: dashboard ishlaydi', async () => {
            const st = await b.goto(N); await sleep(1200);
            if (st !== 200) throw new Error('HTTP ' + st);
            const t = await mainText();
            if (!t.includes('Bugungi tashriflar')) throw new Error('widget yo‘q');
        });
        await health('pending ustaxona dashboard');
        await shot('62-pending-workshop-dashboard');
        await b.step('pending ustaxona: holati (kutilmoqda/tasdiqlanmagan) panelda ko‘rsatiladi', async () => {
            const t = await b.text();
            if (!/kutilmoqda|tasdiqlanmagan|tekshiruvda|moderator/i.test(t)) throw new Error('panelda ustaxona holati haqida hech qanday belgi yo‘q');
        });
        for (const sub of ['/find-vehicle', '/visits', '/vehicles', '/members', '/disputes', '/redeem-grant', '/profile', '/visits/create']) {
            await b.step(`pending ustaxona: ${sub} ochiladi`, async () => {
                const st = await b.goto(N + sub); await sleep(900);
                const p = await b.health(); if (st !== 200 || p.length) throw new Error('HTTP ' + st + ' ' + p.join('; '));
                const t = await mainText();
                if (/Turbo Servis|Jasur Ergashev|12 500 km/.test(t) && sub !== '/vehicles') throw new Error('boshqa ustaxona ma\'lumoti');
            });
        }
        await b.step('pending ustaxona: egasiz mashina tarixi YOPIQ (FR-6.4 faqat tasdiqlangan ustaxona uchun)', async () => {
            const t = await findVehicle(S.vinA, N);
            if (!t.includes('Chevrolet Tracker')) throw new Error('mashina topilmadi');
            if (!t.includes('Tarix yopiq') || t.includes('12 500 km')) throw new Error('pending ustaxona egasiz mashina tarixini ko‘rdi');
        });
        await shot('63-pending-workshop-find');
        await b.step('pending ustaxona "Mashinalar" ro‘yxatida boshqa ustaxona mashinalari yo‘q', async () => {
            await b.goto(N + '/vehicles'); await sleep(1500);
            const t = await mainText();
            if (/[A-HJ-NPR-Z0-9]{17}/.test(t)) throw new Error('mashina ko‘rinadi: ' + t.match(/[A-HJ-NPR-Z0-9]{17}/)[0]);
        });
        await b.step('yangi ustaxona admini Turbo paneliga kira olmaydi', async () => {
            const a = await b.goto(T); const c = await b.goto(T + '/members');
            if (![403, 404].includes(a) || ![403, 404].includes(c)) throw new Error(a + '/' + c);
        });
    }
    save();
}

// =====================================================================================
// 8. Dashboard widgetlari, bildirishnomalar, menyular
// =====================================================================================
if (want('dash')) {
    console.log('\n=== 8. Dashboard, qidiruv, bildirishnomalar ===');
    await loginAs('turboAdmin');
    await b.step('dashboard statistikasi DB bilan mos', async () => {
        await b.goto(T); await b.waitText('Bugungi tashriflar', 30000); await sleep(1500);
        const t = (await mainText()).replace(/\s+/g, ' ');
        const g = (re) => { const m = t.match(re); return m ? m[1].replace(/\s/g, '') : null; };
        const ui = { today: g(/Bugungi tashriflar ([\d ]+?) Shu oyda/), month: g(/Shu oyda: ([\d ]+?) Tasdiq/), pending: g(/Tasdiq kutayotganlar (\d+)/), drafts: g(/Qoralamalar: (\d+)/), disputes: g(/Ochiq nizolar (\d+)/) };
        const db = {
            today: sql(`select count(*) from service_visits where workshop_id=1 and visit_date=(now() at time zone 'Asia/Tashkent')::date`),
            month: sql(`select count(*) from service_visits where workshop_id=1 and visit_date between date_trunc('month',(now() at time zone 'Asia/Tashkent'))::date and (now() at time zone 'Asia/Tashkent')::date`),
            pending: sql(`select count(*) from service_visits where workshop_id=1 and status='submitted'`),
            drafts: sql(`select count(*) from service_visits where workshop_id=1 and status='draft'`),
            disputes: sql(`select count(*) from disputes d join service_visits v on v.id=d.service_visit_id where v.workshop_id=1 and d.status in ('open','workshop_responded')`),
        };
        if (J(ui) !== J(db)) throw new Error(`UI ${J(ui)} != DB ${J(db)}`);
        return J(ui);
    });
    await shot('70-dashboard-admin-full');
    await b.step('nav badge (Tashriflar) = tasdiq kutayotganlar soni', async () => {
        const badge = await b.eval(`(()=>{const a=[...document.querySelectorAll('.fi-sidebar-item')].find(e=>e.innerText.includes('Tashriflar'));return a?a.innerText.replace(/\\s+/g,' ').replace('Tashriflar','').trim():''})()`);
        const n = sql(`select count(*) from service_visits where workshop_id=1 and status='submitted'`);
        if ((badge || '0') !== n) throw new Error(`badge "${badge}" != ${n}`);
        return 'badge=' + (badge || '(yo‘q)');
    });
    await b.step('"So‘nggi 10 tashrif" widgeti: qatorlar soni va eng yangi yozuv', async () => {
        const rows = await b.eval(`[...document.querySelectorAll('main .fi-wi-table tbody tr, main .fi-wi tbody tr')].map(r=>r.innerText.replace(/\\s+/g,' '))`);
        const total = Number(sql(`select count(*) from service_visits where workshop_id=1`));
        if (rows.length !== Math.min(10, total)) throw new Error(`qatorlar ${rows.length}, kutilgan ${Math.min(10, total)}`);
        return rows.length + ' qator; 1-chi: ' + rows[0].slice(0, 80);
    });
    await b.step('oylik tashriflar grafigi chizilgan (canvas)', async () => {
        const c = await b.eval(`[...document.querySelectorAll('main canvas')].map(c=>c.width+'x'+c.height)`);
        if (!c.length || c.some((x) => x.startsWith('0x'))) throw new Error(J(c));
        return J(c);
    });
    await b.step('"Tasdiq kutayotganlar" kartasi bosilganda ro‘yxat "Yuborilgan" bo‘yicha filtrlanadi', async () => {
        const href = await b.eval(`(()=>{const a=[...document.querySelectorAll('main a')].find(a=>a.innerText.includes('Tasdiq kutayotganlar'));return a?a.getAttribute('href'):null})()`);
        if (!href) throw new Error('karta havola emas');
        await b.goto(href); await sleep(2500);
        const st = await b.eval(`[...document.querySelectorAll('main tbody tr')].map(r=>(r.innerText.match(/Qoralama|Yuborilgan|Tasdiqlangan|E'tirozli|Nizoli/)||['?'])[0])`);
        const other = st.filter((x) => x !== 'Yuborilgan');
        const ind = await b.eval(`(document.querySelector('.fi-ta-filter-indicators')||{innerText:''}).innerText.replace(/\\s+/g,' ')`);
        S.pendingCardHref = href; save();
        if (other.length) throw new Error(`filtr qo‘llanmadi: havola ${href.replace(BASE, '')} → jadvalda ${st.length} qator, shundan ${other.length} tasi "Yuborilgan" emas (${[...new Set(other)].join(', ')}); filtr belgisi: "${ind}"`);
        return href.replace(BASE, '') + ' → ' + st.length + ' qator';
    });
    await shot('71-pending-card-target');
    await b.step('jadval filtri (Holat = Yuborilgan) UI orqali ishlaydi', async () => {
        await b.goto(`${T}/visits?filters[status][value]=submitted`); await sleep(2500);
        const st = await b.eval(`[...document.querySelectorAll('main tbody tr')].map(r=>(r.innerText.match(/Qoralama|Yuborilgan|Tasdiqlangan/)||['?'])[0])`);
        const n = Number(sql(`select count(*) from service_visits where workshop_id=1 and status='submitted'`));
        if (st.some((x) => x !== 'Yuborilgan') || st.length !== n) throw new Error(J(st) + ' DB ' + n);
        return st.length + ' qator';
    });
    await b.step('jadval qidiruvi: davlat raqami bo‘yicha', async () => {
        await b.goto(`${T}/visits?search=${S.plateA}`); await sleep(2500);
        const rows = await b.eval(`[...document.querySelectorAll('main tbody tr')].map(r=>r.innerText.replace(/\\s+/g,' '))`);
        if (!rows.length || rows.some((r) => !r.includes(S.vinA))) throw new Error(J(rows.map((r) => r.slice(0, 60))));
        return rows.length + ' qator';
    });
    await b.step('"Faqat men kiritganlar" filtri', async () => {
        await b.goto(`${T}/visits?filters[mine][isActive]=1`); await sleep(2500); await perPage(50);
        const rows = await b.eval(`[...document.querySelectorAll('main tbody tr')].map(r=>r.innerText.replace(/\\s+/g,' '))`);
        const n = Number(sql(`select count(*) from service_visits where workshop_id=1 and created_by_user_id=3`));
        if (rows.length !== n || rows.some((r) => !r.includes('Sardor Toshmatov'))) throw new Error(`qatorlar ${rows.length}, DB ${n}`);
        return rows.length + ' qator';
    });
    await b.step('global qidiruv: davlat raqami bo‘yicha ham ishlaydi (ARCHITECTURE §14.3: "VIN/plate bo‘yicha")', async () => {
        await b.goto(T); await sleep(900);
        await b.eval(`document.querySelector('.fi-global-search input').focus()`);
        await b.send('Input.insertText', { text: S.plateA }); await sleep(3000);
        const r = await b.eval(`(document.querySelector('.fi-global-search-results-ctn')||{innerText:''}).innerText.replace(/\\s+/g,' ')`);
        if (!r.includes(S.vinA) && !r.includes('Tracker')) throw new Error(`"${S.plateA}" bo‘yicha natija: ${r.slice(0, 120) || '(bo‘sh)'}`);
        return r.slice(0, 120);
    });
    await b.step('bildirishnomalar qo‘ng‘irog‘i ochiladi', async () => {
        await b.goto(T); await sleep(1200);
        const ok = await b.eval(`(()=>{const x=document.querySelector('.fi-topbar-database-notifications-btn')||[...document.querySelectorAll('.fi-topbar button')].find(e=>/bildirishnoma|notification/i.test((e.getAttribute('aria-label')||'')+(e.title||'')));if(!x)return false;const q=x.getBoundingClientRect();return {x:q.x+q.width/2,y:q.y+q.height/2,label:x.getAttribute('aria-label')||x.title||''}})()`);
        if (!ok) throw new Error('qo‘ng‘iroq tugmasi topilmadi');
        for (const type of ['mousePressed', 'mouseReleased']) await b.send('Input.dispatchMouseEvent', { type, x: ok.x, y: ok.y, button: 'left', clickCount: 1 });
        await sleep(1800);
        const t = await b.eval(`[...document.querySelectorAll('.fi-modal-window')].filter(e=>e.offsetParent!==null).map(e=>e.innerText).join(' ').replace(/\\s+/g,' ')`);
        await shot('72-notifications-panel');
        S.bellText = t; save();
        if (!/Bildirishnoma/i.test(t)) throw new Error('panel: "' + t.slice(0, 120) + '" (tugma: ' + ok.label + ')');
        await dismiss(); await sleep(500);
        return t.slice(0, 140);
    });
    await b.step('bildirishnomalar paneli o‘zbekcha', async () => {
        if (/\b(Notifications|No notifications|Mark all as read|Clear)\b/.test(S.bellText || '')) throw new Error(S.bellText.slice(0, 160));
    });
    await b.step('foydalanuvchi menyusi: mavzu almashtirgich va "Chiqish"', async () => {
        const q = await b.eval(`(()=>{const x=document.querySelector('.fi-user-menu-trigger')||document.querySelector('.fi-user-menu button')||document.querySelector('.fi-topbar .fi-avatar');const r=x.getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2}})()`);
        for (const type of ['mousePressed', 'mouseReleased']) await b.send('Input.dispatchMouseEvent', { type, x: q.x, y: q.y, button: 'left', clickCount: 1 });
        await sleep(1500);
        const t = await b.eval(`[...document.querySelectorAll('.fi-dropdown-panel')].filter(e=>e.getClientRects().length>0&&e.innerText.trim()).map(e=>e.innerText+' '+[...e.querySelectorAll('button')].map(x=>x.getAttribute('aria-label')||'').join(' ')).join(' | ').replace(/\\s+/g,' ')`);
        await shot('73-user-menu');
        S.userMenu = t; save();
        if (!/Chiqish/.test(t)) throw new Error('menyu: ' + t);
        if (/\b(Sign out|Logout|Light|Dark|System|Enable)\b/.test(t)) throw new Error('inglizcha: ' + t);
        return t.slice(0, 160);
    });
    await b.step('"Chiqish" → login sahifasi; himoyalangan sahifa login\'ga yo‘naltiradi', async () => {
        await click('Chiqish', '.fi-dropdown-panel button, .fi-dropdown-panel a'); await sleep(2500);
        const p = await b.path();
        if (!p.includes('login')) throw new Error('yo‘l: ' + p);
        await b.goto(T + '/visits'); const p2 = await b.path();
        if (!p2.includes('login')) throw new Error('himoyalangan sahifa ochildi: ' + p2);
        currentUser = null;
    });
    await b.step('login: noto‘g‘ri parol → o‘zbekcha xato', async () => {
        await b.goto('/workshop/login'); await sleep(900);
        await b.fill('input[type=tel]', USERS.turboMechanic); await b.fill('input[type=password]', 'notogri-parol');
        await b.eval(`document.querySelector('form button[type=submit]').click()`); await sleep(2500);
        const e = await fieldErrors(); const t = await b.text();
        if (!(await b.path()).includes('login')) throw new Error('kirdi!');
        if (!e) throw new Error('xato ko‘rsatilmadi');
        if (/credentials|do not match|These/i.test(e)) throw new Error('inglizcha: ' + e);
        return e;
    });
    await shot('74-login-error');
    save();
}

// =====================================================================================
// 9. MOBIL (375×812) + yorug'/qorong‘i rejim
// =====================================================================================
if (want('mobile')) {
    console.log('\n=== 9. Mobil va mavzular ===');
    await b.setViewport(375, 812, true);
    const tapTargets = (scope = 'main') => b.eval(`[...document.querySelectorAll(${J(scope)}+' button, '+${J(scope)}+' a.fi-btn')].filter(e=>e.offsetParent!==null&&e.getBoundingClientRect().height>0&&(e.innerText||'').trim()).map(e=>({t:e.innerText.trim().slice(0,22),h:Math.round(e.getBoundingClientRect().height)})).filter(x=>x.h<40)`);
    const mcheck = async (name, file) => {
        await shot(file);
        const p = await b.health();
        const clip = await b.eval(`[...document.querySelectorAll('main .fi-btn, main h1, main .fi-header-heading')].filter(e=>e.offsetParent!==null).filter(e=>{const r=e.getBoundingClientRect();return r.right>window.innerWidth+2||r.left<-2}).map(e=>(e.innerText||'').trim().slice(0,24))`);
        if (clip.length) p.push('ekrandan chiqib ketgan: ' + clip.join(', '));
        b.check('mobil: ' + name, p.length === 0, p.join('; '));
    };
    await b.step('mobil: login sahifasi', async () => { await guestMode(); await b.goto('/workshop/login'); await sleep(900); });
    await mcheck('login sahifasi', 'm01-login');
    await b.step('mobil: usta kiradi', async () => { const p = await loginAs('turboMechanic'); if (p !== T) throw new Error(p); await sleep(800); });
    await mcheck('dashboard', 'm02-dashboard');
    await b.step('mobil: yon menyu (gamburger) ochiladi', async () => {
        const q = await b.eval(`(()=>{const x=document.querySelector('.fi-topbar-open-sidebar-btn')||[...document.querySelectorAll('.fi-topbar button')].find(e=>e.offsetParent!==null);if(!x)return null;const r=x.getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2}})()`);
        if (!q) throw new Error('gamburger yo‘q');
        await b.send('Input.dispatchMouseEvent', { type: 'mousePressed', x: q.x, y: q.y, button: 'left', clickCount: 1 }); await b.send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: q.x, y: q.y, button: 'left', clickCount: 1 });
        await sleep(900);
        const visible = await b.eval(`(()=>{const s=document.querySelector('.fi-sidebar');const r=s.getBoundingClientRect();return r.left>=0&&r.width>200&&s.innerText.includes('Mashinani topish')})()`);
        await shot('m03-sidebar');
        if (!visible) throw new Error('yon menyu ko‘rinmadi');
        await dismiss();
    });
    await b.step('mobil: FindVehicle — qidiruv va natija', async () => {
        const t = await findVehicle(S.vinA);
        if (!t.includes('Chevrolet Tracker')) throw new Error('topilmadi');
        const tt = await tapTargets();
        return 'kichik (<40px) tugmalar: ' + J(tt);
    });
    await mcheck('find-vehicle natija', 'm04-find-result');
    await b.step('mobil: FindVehicle tarix qismi', async () => { await b.eval(`window.scrollTo(0, document.body.scrollHeight)`); await sleep(500); });
    await mcheck('find-vehicle tarix', 'm05-find-history');
    if (!S.mobileDraft || visitRow(S.mobileDraft, 'status') !== 'draft') {
    await b.step('mobil: wizard 1-qadam', async () => {
        await b.goto(`${T}/visits/create?vehicle=${S.vehB}`); await b.waitText('Yangi tashrif'); await sleep(1000);
    });
    await mcheck('wizard 1-qadam', 'm06-wizard-1');
    await b.step('mobil: wizard 2-qadam (ish to‘ldirish)', async () => {
        await b.fill(id('form.odometer_km'), '5400'); await wizardNext();
        if ((await activeStep()) !== 'Ishlar') throw new Error(await fieldErrors());
        const [k] = await itemKeys();
        await fillItem(k, { category: 'Konditsioner', action: 'Tekshirildi', description: 'Mobil sinov: konditsioner tekshirildi' });
        await b.eval(`window.scrollTo(0,0)`); await sleep(300);
    });
    await mcheck('wizard 2-qadam', 'm07-wizard-2');
    await b.step('mobil: wizard 2-qadam pastki qismi', async () => { await b.eval(`window.scrollTo(0, document.body.scrollHeight)`); await sleep(400); });
    await mcheck('wizard 2-qadam (past)', 'm08-wizard-2b');
    await b.step('mobil: wizard 3-qadam + surat yuklash', async () => {
        await wizardNext();
        if ((await activeStep()) !== 'Dalillar') throw new Error(await fieldErrors());
        const r = await attachFile(0, 'mobil.jpg', 'jpg'); if (r !== true) throw new Error(r);
        await waitUploads(1);
    });
    await mcheck('wizard 3-qadam', 'm09-wizard-3');
    await b.step('mobil: qoralama saqlanadi → ko‘rish sahifasi', async () => {
        await click('Yaratish', 'main button');
        await b.waitFor(`/\\/visits\\/[0-9A-Z]{26}$/.test(location.pathname)`, 20000, 'saqlash'); await sleep(1500);
        S.mobileDraft = (await b.path()).split('/').pop(); save();
        await closeNotifs(); await b.eval(`window.scrollTo(0,0)`); await sleep(400);
    });
    } else { await b.step('mobil: mavjud qoralama ko‘rish sahifasi (wizard oldingi ishga tushirishda sinalgan)', async () => { await b.goto(`${T}/visits/${S.mobileDraft}`); await sleep(1200); }); }
    await mcheck('tashrif ko‘rish (yuqori)', 'm10-visit-view');
    await b.step('mobil: ko‘rish sahifasi pastki qismi', async () => { await b.eval(`window.scrollTo(0, document.body.scrollHeight)`); await sleep(500); });
    await mcheck('tashrif ko‘rish (past)', 'm11-visit-view-bottom');
    await b.step('mobil: "Tasdiqqa yuborish" modali ekranga sig‘adi', async () => {
        await b.eval(`window.scrollTo(0,0)`); await sleep(300);
        await click('Tasdiqqa yuborish', 'main button'); await waitModal(); await sleep(600);
        const r = await b.eval(`(()=>{const m=[...document.querySelectorAll('.fi-modal-window')].filter(e=>e.offsetParent!==null).pop().getBoundingClientRect();return {l:Math.round(m.left),r:Math.round(m.right),t:Math.round(m.top),b:Math.round(m.bottom),w:innerWidth,h:innerHeight}})()`);
        await shot('m12-submit-modal');
        if (r.l < 0 || r.r > r.w || r.b > r.h + 1) throw new Error(J(r));
        await click('Bekor qilish', '.fi-modal-window button'); await sleep(600);
        return J(r);
    });
    await b.step('mobil: tashriflar jadvali', async () => { await b.goto(T + '/visits'); await waitRows(); await sleep(900); });
    await mcheck('tashriflar jadvali', 'm13-visits-table');
    await b.step('mobil: jadvalda asosiy ustunlar va amallar yon aylantirishsiz ko‘rinadi', async () => {
        const r = await b.eval(`(()=>{const c=document.querySelector('main .fi-ta-content, main .fi-ta-content-ctn')||document.querySelector('main table').parentElement;const row=document.querySelector('main tbody tr');const a=[...row.querySelectorAll('a,button')].find(x=>(x.innerText||'').includes("Ko‘rish"));return {scrollW:c.scrollWidth,clientW:c.clientWidth,actionRight:a?Math.round(a.getBoundingClientRect().right):null,vw:innerWidth}})()`);
        if (r.scrollW > r.clientW + 8 || (r.actionRight && r.actionRight > r.vw)) throw new Error(`jadval gorizontal aylanadi (kontent ${r.scrollW}px, ko‘rinadigan ${r.clientW}px); "Ko‘rish" tugmasi x=${r.actionRight} (ekran ${r.vw}px)`);
        return J(r);
    });
    await b.step('mobil: mashinalar jadvali', async () => { await b.goto(T + '/vehicles'); await waitRows(); await sleep(900); });
    await mcheck('mashinalar jadvali', 'm14-vehicles-table');
    await b.step('mobil: ruxsat kodi sahifasi', async () => { await b.goto(T + '/redeem-grant?vin=' + COBALT); await sleep(1000); });
    await mcheck('ruxsat kodi', 'm15-redeem');
    await b.step('mobil: admin — xodimlar va tasdiqlangan tashrif', async () => { await loginAs('turboAdmin'); await b.goto(T + '/members'); await waitRows(); await sleep(800); });
    await mcheck('xodimlar', 'm16-members');
    await b.step('mobil: admin — tasdiqlangan tashrif', async () => { await b.goto(`${T}/visits/${S.visit1}`); await sleep(1200); });
    await mcheck('tasdiqlangan tashrif (admin)', 'm17-confirmed-view');

    /** Foydalanuvchi menyusidagi mavzu almashtirgich: 0 = yorug', 1 = qorong‘i, 2 = tizim. */
    const setTheme = async (idx) => {
        const q = await b.eval(`(()=>{const x=document.querySelector('.fi-user-menu-trigger')||document.querySelector('.fi-user-menu button')||document.querySelector('.fi-topbar .fi-avatar');const r=x.getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2}})()`);
        for (const type of ['mousePressed', 'mouseReleased']) await b.send('Input.dispatchMouseEvent', { type, x: q.x, y: q.y, button: 'left', clickCount: 1 });
        await sleep(1200);
        const r = await b.eval(`(()=>{const bs=[...document.querySelectorAll('.fi-theme-switcher button, .fi-theme-switcher-btn')];if(bs.length<3)return {n:bs.length};const labels=bs.map(x=>x.getAttribute('aria-label')||x.title||'');bs[${idx}].click();return {n:bs.length,labels}})()`);
        await sleep(900); await dismiss();
        return r;
    };
    // --- yorug' rejim ---
    await b.step('yorug\' rejim (mobil): dashboard', async () => {
        await b.goto(T); await sleep(1200);
        const r = await setTheme(0);
        S.themeLabels = r.labels; save();
        const dark = await b.eval(`document.documentElement.classList.contains('dark')`);
        if (dark) throw new Error('yorug\' rejimga o‘tmadi: ' + J(r));
        await b.goto(T); await sleep(1500);
        if (await b.eval(`document.documentElement.classList.contains('dark')`)) throw new Error('qayta yuklangach tanlov saqlanmadi');
        return J(r);
    });
    await mcheck('yorug\' dashboard', 'm18-light-dashboard');
    await b.step('yorug\' rejim (mobil): tashrif ko‘rish', async () => { await b.goto(`${T}/visits/${S.visitSelf || S.visit1}`); await sleep(1200); });
    await mcheck('yorug\' tashrif', 'm19-light-visit');
    await b.setViewport(1280, 900, false);
    await b.step('yorug\' rejim (desktop): dashboard, tashriflar, FindVehicle', async () => {
        await b.goto(T); await sleep(1500); await shot('d01-light-dashboard');
        await b.goto(T + '/visits'); await waitRows(); await sleep(800); await shot('d02-light-visits');
        await findVehicle(S.vinA); await shot('d03-light-find');
        await b.goto(`${T}/visits/${S.visitSelf || S.visit1}`); await sleep(1200); await shot('d04-light-visit-view');
    });
    await b.step('qorong‘i rejimga qaytish', async () => {
        await b.goto(T); await sleep(1200); await setTheme(1);
        if (!(await b.eval(`document.documentElement.classList.contains('dark')`))) throw new Error('qorong‘i emas');
        await shot('d05-dark-dashboard');
    });
    await b.step('desktop 1280px: tashriflar jadvalida amallar ustuni yon aylantirishsiz ko‘rinadi', async () => {
        await b.goto(T + '/visits'); await waitRows(); await sleep(900);
        const r = await b.eval(`(()=>{const row=document.querySelector('main tbody tr');const a=[...row.querySelectorAll('a,button')].find(x=>(x.innerText||'').includes("Ko‘rish"));const box=document.querySelector('main .fi-ta').getBoundingClientRect();return {actionRight:Math.round(a.getBoundingClientRect().right),tableRight:Math.round(box.right)}})()`);
        if (r.actionRight > r.tableRight + 2) throw new Error(`"Ko‘rish" tugmasi jadval chegarasidan tashqarida (x=${r.actionRight}, jadval o‘ng cheti ${r.tableRight}) — ko‘rish uchun yon aylantirish kerak`);
        return J(r);
    });
    save();
}

if (dialogs.length) console.log('\nJS DIALOGLAR (avtomatik qabul qilindi):\n  ' + [...new Set(dialogs)].join('\n  '));
if (covered.length) console.log('\nBOSHQA ELEMENT BILAN YOPILGAN TUGMALAR (el.click() bilan bosildi):\n  ' + [...new Set(covered)].join('\n  '));
save();
await b.finish();
