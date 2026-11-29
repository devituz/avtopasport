// AvtoPasport E2E — NOLDAN KELGAN YANGI ODAMLARNING TO'LIQ HAYOTIY SIKLI (haqiqiy brauzerda, haqiqiy foydalanuvchi kabi).
// Ishga tushirish:
//   APP_URL=http://localhost:8770 CDP_PORT=9350 node tests/e2e/lifecycle.mjs
// Har ishga tushirish YANGI telefon raqamlari, STIR va VIN'lar bilan ishlaydi (idempotent; holat fayli yo'q).
// Demo akkauntlardan faqat super admin (+998900000001) va moderator (+998900000002) ishlatiladi.
//
// Ro'yxatdan o'tish limiti (IP uchun 10/soat) bir ishga tushirishda ~7 ta akkaunt ochiladi — shuning uchun boshida
// (faqat lokal muhitda) shu limiter kaliti tozalanadi: bu "bir soat kutish" bilan teng, ilova kodiga ta'sir qilmaydi.
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { Browser, BASE, USERS, PASSWORD, sleep } from './lib.mjs';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const SHOTS = process.env.SHOTS_DIR
    || '/private/tmp/claude-501/-Users-shohbozbekturgunov--claude-desktop2-spares-spare-rQ8SIC/211b5256-104f-4c56-ab9d-13986bbbc468/scratchpad/lifecycle';
fs.mkdirSync(SHOTS, { recursive: true });
const ONLY = (process.env.ONLY || '').split(',').map((s) => s.trim()).filter(Boolean);
const J = JSON.stringify;

// ---------------------------------------------------------------------------------------------------------------
// Muhit yordamchilari
// ---------------------------------------------------------------------------------------------------------------
const dc = (args) => execFileSync('docker', ['compose', ...args], { cwd: ROOT, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
const sql = (q) => dc(['exec', '-T', 'postgres', 'psql', '-U', 'avtopasport', '-d', 'avtopasport', '-tAc', q]);
const tinker = (code) => { try { return dc(['exec', '-T', 'app', 'php', 'artisan', 'tinker', '--execute=' + code]); } catch (e) { return String(e.stdout || '') + String(e.stderr || ''); } };
const uid = (phone) => sql(`select id from users where phone='${phone}'`);
/** audit_logs dagi yozuvlar soni (action, ixtiyoriy entity). */
const audit = (action, entityType = null, entityId = null) => Number(sql(`select count(*) from audit_logs where action='${action}'${entityType ? ` and entity_type='${entityType}'` : ''}${entityId ? ` and entity_id=${entityId}` : ''}`));
/** Foydalanuvchining bildirishnomalari (turi bo'yicha). Navbat (queue) ishlashini kutadi. */
async function waitNotif(userId, typeLike, min = 1, timeout = 20000) {
    const end = Date.now() + timeout;
    let n = 0;
    while (Date.now() < end) {
        n = Number(sql(`select count(*) from notifications where notifiable_id=${userId} and notifiable_type='user' and type like '%${typeLike}%'`));
        if (n >= min) return n;
        await sleep(700);
    }
    throw new Error(`bildirishnoma (${typeLike}) kelmadi: ${n} < ${min}`);
}

// --- noyob test ma'lumotlari ---
const SEC = String(Math.floor(Date.now() / 1000) % 1e6).padStart(6, '0');
function freshPhone(d) {
    let p = '+99897' + d + SEC;
    while (uid(p)) p = '+99897' + d + String(Math.floor(Math.random() * 1e6)).padStart(6, '0');
    return p;
}
function freshStir(d) {
    let s = d + String(Math.floor(Date.now() / 1000) % 1e8).padStart(8, '0');
    while (sql(`select count(*) from workshops where stir='${s}'`) !== '0') s = d + String(Math.floor(Math.random() * 1e8)).padStart(8, '0');
    return s;
}
function makeVin(prefix = 'XWB') {
    const chars = 'ABCDEFGHJKLMNPRSTUVWXYZ0123456789';
    for (;;) {
        let v = prefix;
        while (v.length < 17) v += v.length >= 11 ? String(Math.floor(Math.random() * 10)) : chars[Math.floor(Math.random() * chars.length)];
        if (sql(`select count(*) from vehicles where vin='${v}'`) === '0') return v;
    }
}
function makePlate() {
    const L = 'ABCDEFGHJKLMNPRSTUVXYZ';
    for (;;) {
        const p = '01' + L[Math.floor(Math.random() * L.length)] + String(100 + Math.floor(Math.random() * 900)) + L[Math.floor(Math.random() * L.length)] + L[Math.floor(Math.random() * L.length)];
        if (sql(`select count(*) from vehicle_plates where plate='${p}'`) === '0') return p;
    }
}
const PW = 'Sinov-parol-2026';
const P = {
    rustam: { name: 'Rustam Hamidov', phone: freshPhone('1') },
    jasur: { name: 'Jasur Qosimov', phone: freshPhone('2') },
    dilshod: { name: 'Dilshod Ergashev', phone: freshPhone('3') },
    malika: { name: 'Malika Yo‘ldosheva', phone: freshPhone('4') },
    aziz: { name: 'Aziz Normatov', phone: freshPhone('5') },
    bobur: { name: 'Bobur Sobirov', phone: freshPhone('6') },
};
const W1 = { name: 'Rustam Avto ' + SEC, stir: freshStir('7'), city: 'Toshkent', address: 'Sergeli tumani, Yangi Sergeli 12', phone: '+998712345' + SEC.slice(-3) };
const W2 = { name: 'Bobur Motors ' + SEC, stir: freshStir('8'), city: 'Samarqand', address: 'Registon ko‘chasi 5', phone: '+998662345' + SEC.slice(-3) };
const S = {}; // ishga tushirish holati (faqat xotirada)
const TODAY = new Date(Date.now() + 5 * 3600000).toISOString().slice(0, 10); // Asia/Tashkent
const DAYS_AGO = (n) => new Date(Date.now() + 5 * 3600000 - n * 86400000).toISOString().slice(0, 10);

// Ro'yxatdan o'tish limitini tozalash (faqat lokal, sinov boshlanishidan oldin).
for (const ip of ['172.30.0.1', '127.0.0.1', '172.17.0.1', '172.18.0.1', '172.19.0.1', '172.20.0.1']) tinker(`\\Illuminate\\Support\\Facades\\RateLimiter::clear(md5("register"."register|${ip}"));`);

// ---------------------------------------------------------------------------------------------------------------
// Brauzer
// ---------------------------------------------------------------------------------------------------------------
const b = await new Browser({ port: Number(process.env.CDP_PORT || 9350) }).start();
// Headless tab fokusda emas — busiz motion exit animatsiyasi tugamaydi va Dialog DOM'da qoladi (roles-owner.mjs dagi kabi).
await b.send('Emulation.setFocusEmulationEnabled', { enabled: true });
{
    const send = b.send.bind(b);
    b.send = (method, params = {}) => Promise.race([send(method, params), new Promise((_, rej) => setTimeout(() => rej(new Error('CDP javob bermadi (60s): ' + method)), 60000))]);
}
const shot = (name) => b.screenshot(path.join(SHOTS, name + '.png'));
const net = [];
{
    const orig = b.ws.onmessage;
    b.ws.onmessage = (e) => {
        const m = JSON.parse(e.data);
        if (m.method === 'Network.responseReceived' && (m.params.type === 'Document' || /livewire\/update|\/garage|\/register|\/login/.test(m.params.response.url)) && m.params.type !== 'Image') { net.push(m.params.response.status + ' ' + m.params.response.url.replace(BASE, '').slice(0, 60)); if (net.length > 6) net.shift(); }
        if (m.method === 'Page.javascriptDialogOpening') b.send('Page.handleJavaScriptDialog', { accept: true }).catch(() => {});
        orig(e);
    };
    const step = b.step.bind(b); let failN = 0;
    b.step = async (name, fn) => {
        const before = b.results.length;
        await step(name, fn);
        const last = b.results[b.results.length - 1];
        if (b.results.length > before && !last.ok) {
            const f = 'fail-' + String(++failN).padStart(2, '0');
            try { await shot(f); console.log(`     ↳ ${f}.png · yo'l ${await b.path()} · tarmoq: ${net.join(' | ')}`); } catch {}
        }
    };
}
const mainText = () => b.eval(`(document.querySelector('main')||document.body).innerText`);
const html = () => b.eval('document.documentElement.outerHTML');
const id = (s) => `[id=${J(s)}]`;

// --- sessiyalar (cookie jar) ---
const jar = new Map();
let current = null;
async function park() { await b.send('Page.navigate', { url: 'about:blank' }); await sleep(350); }
async function saveJar() { if (current) jar.set(current, (await b.send('Network.getAllCookies')).cookies); }
/** Foydalanuvchi sifatida kirish (sessiya keshlanadi). Inertia /login orqali — bitta sessiya hamma panellar uchun. */
async function as(phone, password = PW) {
    if (current === phone) return;
    await park(); await saveJar();
    await b.send('Network.clearBrowserCookies');
    if (jar.has(phone)) {
        await b.send('Network.setCookies', { cookies: jar.get(phone).map(({ name, value, domain, path, secure, httpOnly, sameSite, expires }) => ({ name, value, domain, path, secure, httpOnly, ...(sameSite ? { sameSite } : {}), ...(expires > 0 ? { expires } : {}) })) });
        current = phone;
        await b.goto('/garage');
        if (!(await b.path()).startsWith('/login')) return;
        await b.send('Network.clearBrowserCookies');
    }
    current = null;
    await b.login('garage', phone, password);
    current = phone;
}
async function guest() { await park(); await saveJar(); current = null; await b.send('Network.clearBrowserCookies'); }

// --- Inertia (garaj) yordamchilari ---
async function idOf(label) {
    const r = await b.eval(`(()=>{const scope=[...document.querySelectorAll('[role=dialog]')].pop()||document;const l=[...scope.querySelectorAll('label')].find(l=>l.offsetParent!==null&&l.textContent.trim().startsWith(${J(label)}));return l?l.htmlFor:null})()`);
    if (!r) throw new Error('Label topilmadi: ' + label);
    return r;
}
async function fillL(label, value) { await b.fill(id(await idOf(label)), value); }
async function typePhone(label, phone) { await b.type(id(await idOf(label)), phone.replace('+998', '')); }
async function errL(label) { const i = await idOf(label); return b.eval(`(document.getElementById(${J(i + '-error')})?.textContent||'').trim()`); }
async function submit() {
    const ok = await b.eval(`(()=>{const scope=[...document.querySelectorAll('[role=dialog]')].pop()||document;const el=[...scope.querySelectorAll('form button[type=submit]')].find(e=>e.offsetParent!==null);if(!el||el.disabled)return el?'disabled':false;el.click();return true})()`);
    if (ok !== true) throw new Error('Submit tugmasi ' + (ok === 'disabled' ? 'o\'chirilgan' : 'topilmadi'));
    await sleep(400);
    await b.waitFor(`![...document.querySelectorAll('form button[type=submit]')].some(e=>e.offsetParent!==null&&/moqda…/.test(e.textContent))`, 20000, 'forma yuborilishi');
    await sleep(600);
}
const dialogOpen = () => b.eval(`!!document.querySelector('[role=dialog]')`);
const dialogText = () => b.eval(`([...document.querySelectorAll('[role=dialog]')].pop()?.innerText)||''`);
async function closeDialog() {
    if (await dialogOpen()) { await b.eval(`[...document.querySelectorAll('[role=dialog] button[aria-label="Yopish"]')].pop()?.click()`); await sleep(600); }
    if (await dialogOpen()) { await b.press('Escape'); await sleep(500); }
}
async function api(method, urlPath, body = {}) {
    return b.eval(`(async()=>{const x=decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/)||[])[1]||'');const r=await fetch(${J(urlPath)},{method:${J(method)},headers:{'Content-Type':'application/json','Accept':'application/json','X-Requested-With':'XMLHttpRequest','X-XSRF-TOKEN':x},body:${J(method)}==='GET'?undefined:JSON.stringify(${J(body)})});let t=await r.text();return {status:r.status,body:t.slice(0,600)}})()`);
}
async function openVehicle(pathname) {
    await b.goto(pathname);
    await b.waitText('Xizmat tarixi', 20000);
    await b.waitFor(`!document.querySelector('[aria-busy=true]')`, 15000, 'tarix yuklanishi');
    await sleep(600);
}
const gTenantVeh = (vin) => sql(`select public_id from vehicles where vin='${vin}'`);
async function register(person, { mobile = false } = {}) {
    await guest();
    if (mobile) await b.setViewport(375, 812, true);
    await b.goto('/register');
    await b.waitFor(`!!document.querySelector('input[type=tel]')`, 20000, 'register formasi');
    await fillL('Ism va familiya', person.name);
    await typePhone('Telefon raqami', person.phone);
    await fillL('Parol', PW);
    await fillL('Parolni takrorlang', PW);
    if (mobile) await shot('L1-mobile-register-filled');
    await submit();
    const lim = (await b.text()).match(/Juda ko'p urinish\.[^\n]*/);
    if (lim) throw new Error('ro\'yxatdan o\'tish limiti: ' + lim[0]);
    await b.waitFor(`location.pathname==='/garage'`, 20000, 'ro\'yxatdan o\'tgach /garage');
    current = person.phone;
    person.id = uid(person.phone);
    if (!person.id) throw new Error('DB da foydalanuvchi yo\'q');
    return person.id;
}
/** Garajda bildirishnoma qo'ng'irog'ini ochadi; panel matnini qaytaradi. */
async function openBell() {
    await b.eval(`document.querySelector('[data-testid=notification-bell]').click()`);
    await b.waitFor(`!!document.querySelector('[data-testid=notification-panel]')`, 8000, 'bildirishnoma paneli');
    await sleep(1500);
    return b.eval(`document.querySelector('[data-testid=notification-panel]').innerText`);
}
const bellLabel = () => b.eval(`document.querySelector('[data-testid=notification-bell]')?.getAttribute('aria-label')||''`);
async function addVehicleForm({ vin, brand, model, year, color, plate }) {
    await b.goto('/garage/vehicles/create');
    await b.waitText('Mashina qo‘shish');
    await fillL('VIN kodi', vin);
    await fillL('Marka', brand); await fillL('Model', model); await fillL('Ishlab chiqarilgan yil', String(year)); await fillL('Rang', color);
    if (plate) await fillL('Davlat raqami', plate);
}
const articleTexts = () => b.eval(`[...document.querySelectorAll('article')].map(a=>a.innerText.replace(/\\s+/g,' '))`);
/** Har tashrif kartasini ochadi (TrustBadge popover'larini emas). */
async function expandAll() {
    await b.eval(`document.querySelectorAll('article').forEach(a=>{const t=[...a.querySelectorAll('button[aria-expanded]')].find(x=>!/ball/.test(x.getAttribute('aria-label')||''));if(t&&t.getAttribute('aria-expanded')!=='true')t.click()})`);
    await sleep(900);
}

// --- Filament yordamchilari ---
async function click(text, selector = 'button, a, [role=button], [role=menuitem], label') {
    const r = await b.eval(`(()=>{const t=${J(text)};const els=[...document.querySelectorAll(${J(selector)})].filter(e=>e.offsetParent!==null&&(e.innerText||e.textContent||'').trim().includes(t));const el=els.sort((a,b)=>(a.innerText||'').length-(b.innerText||'').length)[0];if(!el)return null;el.scrollIntoView({block:'center'});const q=el.getBoundingClientRect();const x=q.x+q.width/2,y=q.y+q.height/2;const top=document.elementFromPoint(x,y);const hit=!!top&&(el===top||el.contains(top));if(!hit)el.click();return {x,y,hit}})()`);
    if (!r) throw new Error('Element topilmadi: "' + text + '"');
    if (r.hit) for (const type of ['mousePressed', 'mouseReleased']) await b.send('Input.dispatchMouseEvent', { type, x: r.x, y: r.y, button: 'left', clickCount: 1 });
    await sleep(500);
}
const MODAL = `[...document.querySelectorAll('.fi-modal-window')].filter(e=>e.offsetParent!==null).pop()`;
const waitModal = (text = '') => b.waitFor(`((${MODAL})?.innerText||'').includes(${J(text)})`, 30000, 'modal: ' + text);
const modalText = () => b.eval(`(${MODAL})?.innerText||''`);
const clickModal = (text) => click(text, '.fi-modal-window button');
const notifText = () => b.eval(`[...document.querySelectorAll('.fi-no-notification')].map(e=>e.innerText.trim()).join(' || ')`);
const closeNotifs = () => b.eval(`document.querySelectorAll('.fi-no-notification-close-btn').forEach(x=>x.click())`);
const fieldErrors = () => b.eval(`[...document.querySelectorAll('.fi-fo-field-wrp-error-message, [data-validation-error]')].filter(e=>e.offsetParent!==null).map(e=>e.innerText.trim()).join(' || ')`);
const waitNotification = (text) => b.waitFor(`[...document.querySelectorAll('.fi-no-notification')].some(n=>n.innerText.includes(${J(text)}))`, 30000, 'bildirishnoma: ' + text);
const hasButton = (text, scope = 'main') => b.eval(`[...document.querySelectorAll(${J(scope)}+' button,'+${J(scope)}+' a')].some(e=>e.offsetParent!==null&&(e.innerText||'').trim()===${J(text)})`);
const navItems = () => b.eval(`[...document.querySelectorAll('.fi-sidebar-nav a')].map(a=>a.innerText.replace(/\\s+/g,' ').trim()).filter(Boolean)`);
async function fillLabel(label, value) {
    const ok = await b.eval(`(()=>{const R=(${MODAL})||document;const lab=[...R.querySelectorAll('label')].filter(l=>l.offsetParent!==null&&l.innerText.trim().replace(/\\*$/,'').trim().startsWith(${J(label)}))[0];if(!lab)return false;let el=lab.htmlFor?document.getElementById(lab.htmlFor):null;if(!el)el=lab.parentElement.querySelector('input,textarea')||lab.closest('div').parentElement.querySelector('input,textarea');if(!el)return false;const proto=el.tagName==='TEXTAREA'?HTMLTextAreaElement.prototype:HTMLInputElement.prototype;el.focus();Object.getOwnPropertyDescriptor(proto,'value').set.call(el,${J(String(value))});el.dispatchEvent(new Event('input',{bubbles:true}));el.dispatchEvent(new Event('change',{bubbles:true}));el.dispatchEvent(new Event('blur',{bubbles:true}));return true})()`);
    if (!ok) throw new Error('maydon topilmadi: ' + label);
    await sleep(200);
}
const waitTable = () => b.waitFor(`document.querySelectorAll('table tbody tr').length>0 || !!document.querySelector('.fi-ta-empty-state')`, 30000, 'jadval');
async function tableSearch(q) {
    const ok = await b.eval(`(()=>{const i=document.querySelector('.fi-ta-search-field input, input[type=search]');if(!i)return false;const s=Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set;s.call(i,${J(q)});i.dispatchEvent(new Event('input',{bubbles:true}));return true})()`);
    if (!ok) throw new Error('qidiruv maydoni yo\'q');
    await sleep(2200);
}
async function rowClick(rowText, actionText) {
    const r = await b.eval(`(()=>{const r=[...document.querySelectorAll('table tbody tr')].filter(r=>r.innerText.includes(${J(rowText)}))[0];if(!r)return 'qator yo\\'q';const el=[...r.querySelectorAll('button,a')].filter(e=>((e.innerText||'')+(e.title||'')+(e.getAttribute('aria-label')||'')).trim().includes(${J(actionText)}))[0];if(!el)return 'amal yo\\'q: '+[...r.querySelectorAll('button,a')].map(e=>(e.innerText||e.title||'').trim()).filter(Boolean).join(',');el.scrollIntoView({block:'center'});el.click();return true})()`);
    if (r !== true) throw new Error(r);
    await sleep(700);
}
async function pickSelect(btnId, optionText) {
    await b.eval(`(()=>{const e=document.querySelector(${J(id(btnId))});e.scrollIntoView({block:'center'});e.click();return true})()`);
    await sleep(500);
    await b.waitFor(`(()=>{const w=document.querySelector(${J(id(btnId))}).closest('.fi-select-input');const o=[...w.querySelectorAll('[role=option]')].filter(e=>e.offsetParent!==null&&e.innerText.trim().includes(${J(optionText)}))[0];if(!o)return false;o.scrollIntoView({block:'center'});o.click();return true})()`, 8000, 'variant: ' + optionText);
    await sleep(600);
}
const wire = (expr) => b.eval(`(async()=>{const c=Livewire.all().find(c=>c.el.closest('main')&&c.snapshot.data.data!==undefined)||Livewire.all().find(c=>c.el.closest('main'));return await (${expr})(c.$wire)})()`);
const itemKeys = () => b.eval(`[...document.querySelectorAll('[id^="form.items."][id$=".description"],[id^="mountedActionSchema0.items."][id$=".description"]')].map(e=>e.id.split('.').slice(-2)[0])`);
const itemPrefix = () => b.eval(`document.querySelector('[id^="mountedActionSchema0.items."]')?'mountedActionSchema0.items.':'form.items.'`);
async function fillItem(key, f) {
    const pre = await itemPrefix();
    if (f.category) await pickSelect(pre + key + '.category', f.category);
    if (f.action) await pickSelect(pre + key + '.action', f.action);
    for (const k of ['description', 'part_name', 'part_number', 'quantity', 'price']) if (f[k] !== undefined) await b.fill(id(pre + key + '.' + k), f[k]);
}
const activeStep = () => b.eval(`(document.querySelector('.fi-sc-wizard-header-step.fi-active')||{innerText:''}).innerText.trim().split('\\n')[0]`);
const wizardNext = async () => { await click('Keyingi', 'main button'); await sleep(1800); };
async function attachPhoto(nth, name) {
    return b.eval(`(async()=>{const inputs=[...document.querySelectorAll('main input[type=file], .fi-modal-window input[type=file]')];const i=inputs[${nth}];if(!i)return 'input yo\\'q ('+inputs.length+')';const c=document.createElement('canvas');c.width=1000;c.height=700;const g=c.getContext('2d');g.fillStyle='#cfe8dc';g.fillRect(0,0,1000,700);g.fillStyle='#123';g.font='48px sans-serif';g.fillText(${J(name)},60,200);const bl=await new Promise(r=>c.toBlob(r,'image/jpeg',0.9));const f=new File([bl],${J(name)},{type:'image/jpeg'});const dt=new DataTransfer();dt.items.add(f);i.files=dt.files;i.dispatchEvent(new Event('change',{bubbles:true}));return true})()`);
}
const waitUploads = (n) => b.waitFor(`[...document.querySelectorAll('.filepond--item')].filter(e=>e.getAttribute('data-filepond-item-state')==='processing-complete').length>=${n}`, 30000, n + ' ta fayl yuklanishi');
async function findVehicle(slug, q) {
    await b.goto(`/workshop/${slug}/find-vehicle`);
    await b.waitFor(`!!document.querySelector('.ap-find-input input')`, 20000, 'qidiruv formasi');
    await b.fill('.ap-find-input input', q);
    await b.eval(`document.querySelector('form.ap-find-row button[type=submit]').click()`);
    await b.waitFor(`/Mashina topilmadi|Tashrif ochish|Tarix yopiq|Xizmat tarixi/.test(document.querySelector('main').innerText)`, 20000, 'qidiruv natijasi: ' + q);
    await sleep(500);
    return mainText();
}
async function typeCode(code) {
    await b.eval(`document.querySelector('.fi-one-time-code-input-digit').focus()`);
    for (const ch of code) { await b.send('Input.insertText', { text: ch }); await sleep(120); }
    await sleep(300);
}
async function submitCurrentVisit() {
    await click('Tasdiqqa yuborish', 'main button'); await waitModal(); await sleep(400);
    await clickModal('Yuborish'); await b.waitText('Tashrif tasdiqqa yuborildi', 40000); await sleep(900);
    const n = await notifText(); await closeNotifs(); return n;
}
async function confirmVisit(slug, pid) {
    await b.goto(`/workshop/${slug}/visits/${pid}`); await sleep(900);
    await click('Tasdiqlash', 'main button'); await waitModal(); await sleep(500);
    const mt = await modalText();
    await clickModal('Tasdiqlash'); await b.waitText('Tashrif tasdiqlandi', 40000); await sleep(1200);
    await closeNotifs();
    return mt.replace(/\s+/g, ' ');
}
const visit = (pid, cols) => sql(`select ${cols} from service_visits v where public_id='${pid}'`);
const lastVisitPid = (vin) => sql(`select public_id from service_visits where vehicle_id=(select id from vehicles where vin='${vin}') order by id desc limit 1`);
/** Filament panel qo'ng'irog'i: panel matni. */
async function filamentBell() {
    await b.eval(`document.querySelector('.fi-topbar-database-notifications-btn').click()`); await sleep(1800);
    const t = await b.eval(`[...document.querySelectorAll('.fi-modal-window')].filter(e=>e.offsetParent!==null).pop()?.innerText.replace(/\\s+/g,' ')||''`);
    await b.eval(`[...document.querySelectorAll('.fi-modal-close-btn')].filter(e=>e.offsetParent!==null).pop()?.click()`); await sleep(500);
    return t;
}
const want = (k) => ONLY.length === 0 || ONLY.includes(k);
const healthCheck = async (name, opts) => { const p = await b.health(opts); b.check('sog\'lomlik: ' + name, p.length === 0, p.join('; ')); };

console.log(`Ishga tushirish ${SEC}: ${Object.entries(P).map(([k, v]) => k + '=' + v.phone).join(' ')} · STIR ${W1.stir}/${W2.stir}`);

// =============================================================================================================
// A. USTAXONA EGASI "RUSTAM": ro'yxatdan o'tish → ustaxona yaratish → pending
// =============================================================================================================
console.log('\n=== A. Rustam: ro\'yxatdan o\'tish va ustaxona yaratish ===');
await b.step('A1 Rustam /register orqali ro\'yxatdan o\'tadi → /garage, xush kelibsiz', async () => {
    await register(P.rustam);
    const t = await b.text();
    await shot('A1-rustam-garage-empty');
    if (!t.includes('Xush kelibsiz')) throw new Error('xush kelibsiz xabari yo\'q');
    const p = await b.health(); if (p.length) throw new Error(p.join('; '));
    return 'id ' + P.rustam.id;
});
await b.step('A2 /workshop → ustaxona yaratish sahifasi (hali a\'zo emas)', async () => {
    await b.goto('/workshop'); await sleep(800);
    const p = await b.path();
    if (!/\/workshop\/new/.test(p)) throw new Error('yo\'l: ' + p);
    await b.waitText('STIR');
    const h = await b.health(); if (h.length) throw new Error(h.join('; '));
    return p;
});
await b.step('A3 forma: STIR 8 raqam → xato, ustaxona yaratilmaydi', async () => {
    await fillLabel('Nomi', W1.name); await fillLabel('STIR', W1.stir.slice(0, 8));
    await fillLabel('Telefon', W1.phone); await fillLabel('Shahar', W1.city); await fillLabel('Manzil', W1.address);
    await b.eval(`document.querySelectorAll('form').forEach(f=>f.noValidate=true)`);
    await click("Ustaxonani ro'yxatdan o'tkazish", 'button[type=submit]'); await sleep(2000);
    const e = await fieldErrors();
    if (sql(`select count(*) from workshops where name='${W1.name}'`) !== '0') throw new Error('yaratildi!');
    if (!e) throw new Error('xato ko\'rinmadi');
    return e.slice(0, 120);
});
await b.step('A4 to\'g\'ri forma → ustaxona "pending", Rustam admin, audit workshop.created', async () => {
    await fillLabel('STIR', W1.stir);
    await shot('A4-workshop-new-filled');
    await click("Ustaxonani ro'yxatdan o'tkazish", 'button[type=submit]');
    await b.waitFor(`!location.pathname.endsWith('/new')`, 25000, 'ustaxona yaratish');
    await sleep(1500);
    const row = sql(`select id||'|'||slug||'|'||status||'|'||phone||'|'||city from workshops where stir='${W1.stir}'`);
    if (!row) throw new Error('DB da yo\'q');
    const [wid, slug, status] = row.split('|');
    W1.id = wid; W1.slug = slug;
    if (status !== 'pending') throw new Error('holat: ' + status);
    const m = sql(`select role||'|'||active from workshop_members where workshop_id=${wid} and user_id=${P.rustam.id}`);
    if (m !== 'admin|true') throw new Error('a\'zolik: ' + m);
    if (audit('workshop.created', 'workshop', wid) !== 1) throw new Error('audit workshop.created yo\'q');
    if ((await b.path()) !== '/workshop/' + slug) throw new Error('yo\'l: ' + (await b.path()));
    return row;
});
await b.step('A5 panelda "tekshiruvda" banneri va muvaffaqiyat bildirishnomasi', async () => {
    const t = await b.text();
    await shot('A5-workshop-pending-dashboard');
    if (!t.includes('Ustaxona tekshiruvda')) throw new Error('banner yo\'q');
    return (t.match(/Ustaxona tekshiruvda[^\n]*/) || [''])[0];
});
await b.step('A6 dashboard bo\'sh holatlari: xato yo\'q, statistikalar 0, jadval bo\'sh holati', async () => {
    await b.setViewport(1280, 1600); await sleep(500);
    await shot('A6-dashboard-empty');
    await b.setViewport(1280, 900);
    const t = await mainText();
    const h = await b.health(); if (h.length) throw new Error(h.join('; '));
    if (/null|undefined|NaN/.test(t)) throw new Error('null/NaN matni: ' + t.match(/.{0,40}(null|undefined|NaN).{0,40}/)[0]);
    return t.replace(/\s+/g, ' ').slice(0, 260);
});

// =============================================================================================================
// B. SUPER ADMIN tasdiqlaydi
// =============================================================================================================
console.log('\n=== B. Super admin ustaxonani tasdiqlaydi ===');
await b.step('B1 super admin → /admin/workshops → Rustam ustaxonasini tasdiqlaydi', async () => {
    await as(USERS.superAdmin, PASSWORD);
    await b.goto('/admin/workshops'); await waitTable(); await tableSearch(W1.stir);
    const opened = await b.eval(`(()=>{const r=[...document.querySelectorAll('table tbody tr')].filter(r=>r.innerText.includes(${J(W1.name)}))[0];if(!r)return 'qator yo\\'q';const t=r.querySelector('.fi-dropdown-trigger');if(!t)return 'trigger yo\\'q';t.scrollIntoView({block:'center',inline:'center'});t.dispatchEvent(new MouseEvent('mousedown',{bubbles:true,button:0}));t.click();return true})()`);
    if (opened !== true) throw new Error(opened);
    await sleep(800);
    await click('Tasdiqlash', '.fi-dropdown-list-item');
    await waitModal('Ustaxonani tasdiqlash');
    await clickModal('Tasdiqlash');
    await waitNotification('Ustaxona tasdiqlandi');
    const st = sql(`select status||'|'||verified_by from workshops where id=${W1.id}`);
    if (st !== 'verified|' + uid(USERS.superAdmin)) throw new Error('DB: ' + st);
    if (Number(sql(`select count(*) from audit_logs where action='workshop.status_changed' and entity_type='workshop' and entity_id=${W1.id} and new_values->>'status'='verified'`)) !== 1) throw new Error('audit workshop.status_changed (→ verified) yo\'q');
    return st;
});
await b.step('B2 Rustam: WorkshopVerified bildirishnomasi (DB + panel qo\'ng\'irog\'i), banner yo\'q', async () => {
    await waitNotif(P.rustam.id, 'WorkshopVerified');
    await as(P.rustam.phone);
    await b.goto('/workshop/' + W1.slug); await sleep(1200);
    const badge = await b.eval(`document.querySelector('.fi-topbar-database-notifications-btn .fi-badge')?.innerText||''`);
    const t = await filamentBell();
    await shot('B2-rustam-bell');
    if (!/Ustaxona tasdiqlandi/.test(t)) throw new Error('panelda yo\'q: ' + t.slice(0, 120));
    if ((await b.text()).includes('Ustaxona tekshiruvda')) throw new Error('banner qoldi');
    return `badge "${badge}" · ${t.slice(0, 100)}`;
});

// =============================================================================================================
// C. Rustam xodim qo'shadi → Jasur ro'yxatdan o'tib avtomatik ulanadi
// =============================================================================================================
console.log('\n=== C. Xodim taklifi va Jasur (usta) ===');
async function invite(slug, phone, roleLabel = null) {
    await b.goto(`/workshop/${slug}/members`); await b.waitText('Xodim taklif qilish', 30000); await sleep(800);
    await click('Xodim taklif qilish', 'main button'); await waitModal(); await sleep(600);
    await b.fill(id('mountedActionSchema0.phone'), phone);
    if (roleLabel) await pickSelect('mountedActionSchema0.role', roleLabel);
    await clickModal('Taklif qilish'); await sleep(2500);
    const out = { n: (await notifText()).replace(/\n/g, ' '), e: await fieldErrors() };
    await closeNotifs();
    return out;
}
await b.step('C1 Rustam ro\'yxatdan o\'tmagan Jasur raqamini taklif qiladi → "kutilmoqda"', async () => {
    const r = await invite(W1.slug, P.jasur.phone);
    const row = sql(`select coalesce(user_id::text,'-')||'|'||role||'|'||active from workshop_members where workshop_id=${W1.id} and invited_phone='${P.jasur.phone}'`);
    if (row !== '-|mechanic|true') throw new Error('DB: ' + row + ' ' + J(r));
    if (audit('workshop.member_invited') < 1) throw new Error('audit yo\'q');
    await b.goto(`/workshop/${W1.slug}/members`); await sleep(1500);
    const t = await mainText();
    await shot('C1-members-pending');
    if (!/Kutilmoqda/.test(t)) throw new Error('"Kutilmoqda" yo\'q');
    return r.n.slice(0, 100);
});
await b.step('C2 Jasur ro\'yxatdan o\'tadi → taklif avtomatik ulanadi (FR-4.4), audit invite_accepted', async () => {
    await register(P.jasur);
    const row = sql(`select coalesce(user_id::text,'-')||'|'||role||'|'||active||'|'||(joined_at is not null) from workshop_members where workshop_id=${W1.id} and invited_phone='${P.jasur.phone}'`);
    if (row !== `${P.jasur.id}|mechanic|true|true`) throw new Error('DB: ' + row);
    if (audit('workshop.invite_accepted', 'workshop_member') < 1) throw new Error('audit yo\'q');
    return row;
});
await b.step('C3 Jasur: xush kelibsiz xabarida ustaxona nomi; Profil → Panellar havolasi; /workshop → Rustam ustaxonasi', async () => {
    const t = await b.text();
    await shot('C3-jasur-garage');
    if (!t.includes(`«${W1.name}» ustaxonasiga xodim sifatida qo‘shildingiz`)) throw new Error('xabarda ustaxona yo\'q: ' + (t.match(/Xush kelibsiz[^\n]*/) || [''])[0]);
    await b.eval(`[...document.querySelectorAll('button[aria-haspopup=dialog]')].find(e=>e.offsetParent!==null).click()`); await sleep(800);
    const h = await b.eval(`[...document.querySelectorAll('[role=dialog] a[href^="/workshop/"]')].map(a=>a.getAttribute('href')+' '+a.innerText.replace(/\\s+/g,' ').trim()).join(' | ')`);
    await shot('C3-jasur-profile-panels');
    await closeDialog();
    if (!h.includes('/workshop/' + W1.slug)) throw new Error('profil varag\'ida panel havolasi yo\'q: ' + h);
    await b.goto('/workshop'); await sleep(1200);
    const p = await b.path();
    if (p !== '/workshop/' + W1.slug) throw new Error('yo\'l: ' + p);
    return h;
});
await b.step('C4 usta cheklovlari: "Xodimlar" menyuda yo\'q, /members va /profile → 403', async () => {
    const nav = await navItems();
    if (nav.some((x) => x.startsWith('Xodimlar'))) throw new Error('menyuda Xodimlar: ' + nav.join(', '));
    const s1 = await b.goto(`/workshop/${W1.slug}/members`);
    const s2 = await b.goto(`/workshop/${W1.slug}/profile`);
    if (![403, 404].includes(s1) || ![403, 404].includes(s2)) throw new Error(`members ${s1}, profile ${s2}`);
    return `menyu: ${nav.join(', ')} · members ${s1}, profile ${s2}`;
});

// =============================================================================================================
// D. Mashina egasi "Dilshod": mashina → texpasport → moderator tasdiqlaydi
// =============================================================================================================
console.log('\n=== D. Dilshod: mashina qo\'shish va egalikni tasdiqlash ===');
S.vin = makeVin('XWB'); S.plate = makePlate();
await b.step('D1 Dilshod ro\'yxatdan o\'tadi', async () => { await register(P.dilshod); return P.dilshod.phone; });
await b.step('D2 mashina qo\'shadi (yangi VIN + davlat raqami) → "Tekshiruvda", audit vehicle.registered', async () => {
    await addVehicleForm({ vin: S.vin, brand: 'Chevrolet', model: 'Tracker', year: 2022, color: 'Oq', plate: S.plate });
    await submit();
    await b.waitFor(`/\\/garage\\/vehicles\\/[0-9A-Z]{26}$/.test(location.pathname)`, 20000, 'mashina sahifasi');
    await sleep(1000);
    S.vehPath = await b.path(); S.vehPid = S.vehPath.split('/').pop();
    const t = await mainText();
    await shot('D2-vehicle-created');
    const db = sql(`select v.status||'|'||o.status||'|'||o.user_id from vehicles v join ownerships o on o.vehicle_id=v.id and o.ended_at is null where v.vin='${S.vin}'`);
    if (db !== `claimed|pending_verification|${P.dilshod.id}`) throw new Error('DB: ' + db);
    if (!t.includes('Tekshiruvda')) throw new Error('"Tekshiruvda" yo\'q');
    if (audit('vehicle.registered', 'vehicle', sql(`select id from vehicles where vin='${S.vin}'`)) !== 1) throw new Error('audit yo\'q');
    return `${S.vin} ${S.plate}`;
});
await b.step('D3 texpasport surati yuklanadi → "moderator tekshirmoqda"', async () => {
    await b.clickText('Texpasportni yuklash', 'main button'); await sleep(800);
    if (!(await b.attachImage('[role=dialog] input[type=file]:not([capture])', 'texpasport.jpg', 'TEXPASPORT ' + S.vin))) throw new Error('input yo\'q');
    await sleep(700);
    await submit();
    await b.waitText('Moderator tekshirgach egalik tasdiqlanadi', 15000); await sleep(800);
    const m = await mainText();
    if (!m.includes('Hujjat yuborilgan, moderator tekshirmoqda')) throw new Error('banner o\'zgarmadi');
    const doc = sql(`select (verification_doc_path is not null) from ownerships where vehicle_id=(select id from vehicles where vin='${S.vin}') and ended_at is null`);
    if (doc !== 't') throw new Error('hujjat DB da yo\'q');
    await shot('D3-doc-uploaded');
});
await b.step('D4 moderator /admin/ownerships → tasdiqlaydi', async () => {
    await as(USERS.moderator, PASSWORD);
    await b.goto('/admin/ownerships'); await waitTable(); await tableSearch(S.vin);
    await rowClick(S.vin, 'Tasdiqlash');
    await waitModal('Egalikni tasdiqlash');
    await clickModal('Tasdiqlash');
    await waitNotification('Egalik tasdiqlandi');
    const db = sql(`select v.status||'|'||o.status from vehicles v join ownerships o on o.vehicle_id=v.id and o.ended_at is null where v.vin='${S.vin}'`);
    if (db !== 'verified|active') throw new Error('DB: ' + db);
    if (audit('ownership.verified') < 1) throw new Error('audit yo\'q');
    return db;
});
await b.step('D5 Dilshod: garaj qo\'ng\'irog\'ida "Egalik tasdiqlandi", mashina "Tasdiqlangan"', async () => {
    await waitNotif(P.dilshod.id, 'OwnershipVerified');
    await as(P.dilshod.phone);
    const label = await bellLabel();
    const t = await openBell();
    await shot('D5-dilshod-bell');
    if (!t.includes('Egalik tasdiqlandi')) throw new Error('panelda yo\'q: ' + t.slice(0, 120));
    await b.press('Escape');
    await b.goto(S.vehPath); await b.waitText('Xizmat tarixi'); await sleep(600);
    const m = await mainText();
    if (!m.includes('Tasdiqlangan')) throw new Error('"Tasdiqlangan" yo\'q');
    if (m.includes('Tekshiruvda')) throw new Error('"Tekshiruvda" qoldi');
    return label;
});

// =============================================================================================================
// K1–K2. "Aziz" Dilshod'ning VIN va raqamini egallamoqchi (+ L: mobil ro'yxatdan o'tish va mashina qo'shish)
// =============================================================================================================
console.log('\n=== K1–K2. Aziz: band VIN va band davlat raqami (mobil) ===');
await b.step('L1/K Aziz MOBIL (375×812) da ro\'yxatdan o\'tadi', async () => {
    await register(P.aziz, { mobile: true });
    await shot('L1-mobile-garage-after-register');
    const p = await b.health(); if (p.length) throw new Error(p.join('; '));
});
await b.step('K1 Aziz Dilshod\'ning VIN\'ini qo\'shmoqchi → "Bu VIN band", claim yo\'q, egasi oshkor emas', async () => {
    await addVehicleForm({ vin: S.vin, brand: 'Chevrolet', model: 'Tracker', year: 2022, color: 'Oq' });
    await submit();
    await b.waitText('Bu VIN band');
    await shot('K1-mobile-vin-taken');
    const t = await b.text(); const h = await html();
    if (t.includes('O‘zimga biriktirish')) throw new Error('claim tugmasi bor!');
    if (h.includes(P.dilshod.name) || h.includes(P.dilshod.phone.slice(4))) throw new Error('Dilshod ma\'lumoti oshkor');
    const owner = sql(`select user_id from ownerships where vehicle_id=(select id from vehicles where vin='${S.vin}') and ended_at is null`);
    if (owner !== P.dilshod.id) throw new Error('egalik o\'zgardi: ' + owner);
    return (t.match(/Bu VIN band[^\n]*/) || [''])[0];
});
await b.step('K2a Aziz o\'z mashinasini Dilshod\'ning davlat raqami bilan qo\'shmoqchi → rad (MOBIL)', async () => {
    S.azizVin = makeVin('XWB');
    await addVehicleForm({ vin: S.azizVin, brand: 'Kia', model: 'K5', year: 2021, color: 'Qora', plate: S.plate });
    await shot('L2-mobile-vehicle-form');
    await submit(); await sleep(800);
    const e = await errL('Davlat raqami').catch(() => '');
    const t = await b.text();
    const created = sql(`select count(*) from vehicles where vin='${S.azizVin}'`);
    if (created !== '0') throw new Error('band raqam bilan mashina yaratildi');
    if (!e && !/band|boshqa mashina/i.test(t)) throw new Error('xabar yo\'q');
    return e || 'toast';
});
await b.step('K2b Aziz raqamsiz qo\'shadi (MOBIL), keyin raqamni Dilshod\'nikiga o\'zgartirmoqchi → rad', async () => {
    await addVehicleForm({ vin: S.azizVin, brand: 'Kia', model: 'K5', year: 2021, color: 'Qora' });
    await submit();
    await b.waitFor(`/\\/garage\\/vehicles\\/[0-9A-Z]{26}$/.test(location.pathname)`, 20000, 'mashina sahifasi');
    S.azizVehPath = await b.path();
    await shot('L2-mobile-vehicle-created');
    const r = await api('POST', S.azizVehPath + '/plate', { plate: S.plate });
    const active = sql(`select string_agg(v.vin, ',') from vehicle_plates p join vehicles v on v.id=p.vehicle_id where p.plate='${S.plate}' and p.valid_to is null`);
    if (active !== S.vin) throw new Error('raqam egallandi: ' + active + ' · HTTP ' + r.status);
    if (![422, 302].includes(r.status)) throw new Error('HTTP ' + r.status + ' ' + r.body.slice(0, 120));
    return `HTTP ${r.status}: ${r.body.slice(0, 120)}`;
});
await b.setViewport(1280, 900, false);

// =============================================================================================================
// E. Ruxsat kodi → Jasur tarixni ochadi → tashrif → Rustam tasdiqlaydi → Dilshod'ga bildirishnoma
// =============================================================================================================
console.log('\n=== E. Grant → tashrif → tasdiq ===');
await b.step('E1 Jasur grant\'siz: raqam bo\'yicha topadi, "Tarix yopiq", egasi ko\'rinmaydi', async () => {
    await as(P.jasur.phone);
    const t = await findVehicle(W1.slug, S.plate.slice(0, 2) + ' ' + S.plate.slice(2).toLowerCase());
    if (!t.includes('Chevrolet Tracker')) throw new Error('topilmadi');
    if (!t.includes('Tarix yopiq')) throw new Error('tarix ochiq!');
    if (t.includes(P.dilshod.name) || t.includes(P.dilshod.phone.slice(4))) throw new Error('egasi oshkor');
    await shot('E1-find-closed');
});
await b.step('E2 Dilshod ruxsat kodini oladi (6 xona), audit grant.code_issued', async () => {
    await as(P.dilshod.phone);
    await openVehicle(S.vehPath);
    await b.clickText('Ustaga ruxsat', 'button'); await sleep(700);
    await b.clickText('Kod olish', '[role=dialog] button');
    await b.waitFor(`!!document.querySelector('[role=dialog] [aria-label^="Ruxsat kodi"]')`, 8000, 'kod');
    S.code = await b.eval(`(([...document.querySelectorAll('[role=dialog] [aria-label^="Ruxsat kodi"]')].pop()?.innerText)||'').replace(/\\s/g,'')`);
    await shot('E2-grant-code');
    await closeDialog();
    if (!/^\d{6}$/.test(S.code)) throw new Error('kod: ' + S.code);
    if (audit('grant.code_issued', 'vehicle_access_grant') < 1) throw new Error('audit yo\'q');
});
await b.step('E3 Jasur kodni DAVLAT RAQAMI orqali kiritadi → tarix ochiladi, grant 24 soat (Rustam ustaxonasi)', async () => {
    await as(P.jasur.phone);
    await findVehicle(W1.slug, S.plate);
    await click('Ruxsat kodini kiritish'); await b.waitText('6 xonali kod'); await sleep(700);
    const pre = await b.eval(`document.querySelector(${J(id('form.vehicle'))})?.value||''`);
    if (!pre) await b.fill(id('form.vehicle'), S.plate);
    await typeCode(S.code);
    await click('Ruxsat olish', 'main button');
    await b.waitText('Xizmat tarixi', 20000);
    const t = await mainText();
    if (t.includes('Tarix yopiq')) throw new Error('tarix yopiq qoldi');
    const g = sql(`select workshop_id||'|'||(expires_at between now()+interval '23 hours' and now()+interval '25 hours') from vehicle_access_grants where vehicle_id=(select id from vehicles where vin='${S.vin}') and redeemed_at is not null`);
    if (g !== `${W1.id}|true`) throw new Error('grant: ' + g);
    if (audit('grant.redeemed', 'vehicle_access_grant') < 1) throw new Error('audit yo\'q');
    await shot('E3-find-granted');
    return `forma oldindan: "${pre}" · grant ${g}`;
});
await b.step('E4 Jasur tashrif yaratadi: 2 ta ish, surat dalil (3 kun oldin, 45 200 km)', async () => {
    await findVehicle(W1.slug, S.vin);
    await click('Tashrif ochish'); await b.waitText('Yangi tashrif'); await sleep(1000);
    await wire(`w=>w.$set('data.visit_date', ${J(DAYS_AGO(3))})`); await sleep(500);
    await b.fill(id('form.odometer_km'), '45200');
    await b.fill(id('form.workshop_note'), 'Rejali texnik xizmat');
    await wizardNext();
    if ((await activeStep()) !== 'Ishlar') throw new Error('1-qadam: ' + (await fieldErrors()));
    let [k] = await itemKeys();
    await fillItem(k, { category: 'Motor moyi', action: 'Almashtirildi', description: 'Motor moyi va moy filtri almashtirildi', part_name: 'Shell Helix 5W-30', quantity: '4', price: '420000' });
    await click("Yana ish qo'shish"); await sleep(1200);
    k = (await itemKeys())[1];
    await fillItem(k, { category: 'Tormoz', action: 'Almashtirildi', description: 'Old tormoz kolodkalari almashtirildi', part_name: 'Brembo P10', quantity: '1', price: '350000' });
    await wizardNext();
    if ((await activeStep()) !== 'Dalillar') throw new Error('2-qadam: ' + (await fieldErrors()));
    const r = await attachPhoto(0, 'tormoz-kolodka.jpg'); if (r !== true) throw new Error(r);
    await waitUploads(1);
    await shot('E4-wizard-evidence');
    await click('Yaratish', 'main button');
    await b.waitFor(`/\\/visits\\/[0-9A-Z]{26}$/.test(location.pathname)`, 25000, 'qoralama sahifasi');
    await sleep(1000);
    S.v1 = (await b.path()).split('/').pop();
    const row = visit(S.v1, `status||'|'||odometer_km||'|'||visit_date||'|'||created_by_user_id||'|'||workshop_id||'|'||(select count(*) from service_items where service_visit_id=v.id)||'|'||(select count(*) from service_evidence where service_visit_id=v.id)`);
    if (row !== `draft|45200|${DAYS_AGO(3)}|${P.jasur.id}|${W1.id}|2|1`) throw new Error('DB: ' + row);
    return row;
});
await b.step('E5 Jasur yuboradi; o\'zi tasdiqlay olmaydi (tugma yo\'q)', async () => {
    await submitCurrentVisit();
    await b.goto(`/workshop/${W1.slug}/visits/${S.v1}`); await sleep(900);
    if (await hasButton('Tasdiqlash')) throw new Error('ustada Tasdiqlash tugmasi bor');
    if (visit(S.v1, 'status') !== 'submitted') throw new Error('DB: ' + visit(S.v1, 'status'));
    if (audit('visit.submitted', 'service_visit', visit(S.v1, 'id')) !== 1) throw new Error('audit yo\'q');
});
await b.step('E6 Rustam (admin) dashboard\'da tasdiq kutayotgan → tasdiqlaydi, self_confirmed=false', async () => {
    await as(P.rustam.phone);
    await b.goto('/workshop/' + W1.slug); await sleep(1500);
    await shot('E6-rustam-dashboard-pending');
    const mt = await confirmVisit(W1.slug, S.v1);
    const row = visit(S.v1, `status||'|'||confirmed_by_user_id||'|'||self_confirmed`);
    if (row !== `confirmed|${P.rustam.id}|false`) throw new Error('DB: ' + row);
    if (audit('visit.confirmed', 'service_visit', visit(S.v1, 'id')) !== 1) throw new Error('audit yo\'q');
    return mt.slice(0, 120);
});
await b.step('E7 Dilshod: garaj qo\'ng\'irog\'ida "Yangi xizmat yozuvi tasdiqlandi" → bosilsa mashina sahifasi', async () => {
    await waitNotif(P.dilshod.id, 'VisitConfirmed');
    await as(P.dilshod.phone);
    const label = await bellLabel();
    const t = await openBell();
    await shot('E7-dilshod-bell-visit');
    if (!t.includes('Yangi xizmat yozuvi tasdiqlandi')) throw new Error('panelda yo\'q: ' + t.slice(0, 160));
    await b.eval(`[...document.querySelectorAll('[data-testid=notification-item]')].find(x=>x.innerText.includes('Yangi xizmat yozuvi'))?.click()`);
    await b.waitFor(`location.pathname===${J(S.vehPath)}`, 15000, 'bildirishnoma havolasi');
    return label;
});
await b.step('E8 garaj: timeline (1 tashrif), probeg grafigi, ishonch bali; narx va surat egasiga ko\'rinadi', async () => {
    await openVehicle(S.vehPath);
    await expandAll();
    const arts = await articleTexts();
    const chart = await b.eval(`document.querySelector('[aria-label^="Probeg grafigi"]')?.getAttribute('aria-label')||''`);
    const trust = await b.eval(`document.querySelector('article button[aria-label*="ball"]')?.getAttribute('aria-label')||''`);
    await b.setViewport(1280, 2200); await sleep(400); await shot('E8-garage-vehicle-timeline'); await b.setViewport(1280, 900);
    if (arts.length !== 1) throw new Error('tashriflar: ' + arts.length);
    for (const k of ['Motor moyi va moy filtri almashtirildi', 'Old tormoz kolodkalari almashtirildi', W1.name, '45 200']) if (!arts[0].includes(k)) throw new Error('kartada yo\'q: ' + k);
    if (!chart) throw new Error('probeg grafigi yo\'q');
    if (!trust) throw new Error('ishonch bali yo\'q');
    const img = await b.eval(`document.querySelectorAll('article button[aria-label$="ni kattalashtirish"] img').length`);
    if (!img) throw new Error('surat dalil ko\'rinmadi');
    return `${chart} · ${trust}`;
});

// =============================================================================================================
// F. Ikkinchi tashrif: probeg KAMAYGAN → anomaliya hamma joyda (usta wizard'i MOBIL da)
// =============================================================================================================
console.log('\n=== F. Probeg anomaliyasi ===');
await b.step('F1 Jasur MOBIL da 2-tashrif (bugun, 41 000 km) yaratadi va yuboradi', async () => {
    await as(P.jasur.phone);
    await b.setViewport(375, 812, true);
    await b.goto(`/workshop/${W1.slug}/visits/create?vehicle=${S.vehPid}`); await b.waitText('Yangi tashrif'); await sleep(1200);
    await shot('L4-mobile-wizard-step1');
    await b.fill(id('form.odometer_km'), '41000');
    await wizardNext();
    if ((await activeStep()) !== 'Ishlar') throw new Error('1-qadam: ' + (await fieldErrors()));
    const [k] = await itemKeys();
    await fillItem(k, { category: 'Diagnostika', action: 'Tekshirildi', description: 'Kompyuter diagnostikasi' });
    await shot('L4-mobile-wizard-step2');
    await wizardNext();
    if ((await activeStep()) !== 'Dalillar') throw new Error('2-qadam: ' + (await fieldErrors()));
    await shot('L4-mobile-wizard-step3');
    const ov = await b.eval('document.documentElement.scrollWidth - window.innerWidth');
    await click('Yaratish', 'main button');
    await b.waitFor(`/\\/visits\\/[0-9A-Z]{26}$/.test(location.pathname)`, 25000, 'qoralama');
    await sleep(1000);
    S.v2 = (await b.path()).split('/').pop();
    const n = await submitCurrentVisit();
    await shot('L4-mobile-visit-submitted');
    await b.setViewport(1280, 900, false);
    if (ov > 4) throw new Error('mobil wizard gorizontal toshish: ' + ov + 'px');
    if (!/anomal/i.test(n)) return 'DIQQAT: yuborishda anomaliya ogohlantirishi chiqmadi: ' + n.slice(0, 100);
    return n.replace(/\s+/g, ' ').slice(0, 140);
});
await b.step('F2 Rustam tasdiqlaydi → odometer_anomaly=true; ustaxona ko\'rish sahifasida anomaliya belgisi', async () => {
    await as(P.rustam.phone);
    await confirmVisit(W1.slug, S.v2);
    const row = visit(S.v2, `status||'|'||odometer_anomaly`);
    if (row !== 'confirmed|true') throw new Error('DB: ' + row);
    await b.goto(`/workshop/${W1.slug}/visits/${S.v2}`); await sleep(900);
    const t = await mainText();
    await shot('F2-workshop-visit-anomaly');
    if (!/anomaliya/i.test(t)) throw new Error('ko\'rish sahifasida anomaliya yo\'q');
    await b.goto(`/workshop/${W1.slug}/visits`); await waitTable(); await sleep(800);
    const tooltip = await b.eval(`[...document.querySelectorAll('main [title*="nomal"], main [aria-label*="nomal"], main [data-tooltip*="nomal"]')].length`);
    return `jadval anomaliya belgilari: ${tooltip}`;
});
await b.step('F3 garaj: "Probeg anomaliyasi" belgisi, "Anomaliyalar" 1, past ishonch', async () => {
    await as(P.dilshod.phone);
    await openVehicle(S.vehPath);
    const t = await mainText(); const arts = await articleTexts();
    await shot('F3-garage-anomaly');
    if (!t.includes('Probeg anomaliyasi')) throw new Error('belgi yo\'q');
    const an = (t.match(/Anomaliyalar\s*(\d+)/) || [])[1];
    if (an !== '1') throw new Error('Anomaliyalar: ' + an);
    const a = arts.find((x) => x.includes('41 000'));
    if (!a || !/Past ishonch/.test(a)) throw new Error('past ishonch yo\'q: ' + (a || '').slice(0, 160));
    return an;
});

// =============================================================================================================
// G. Nizo: Dilshod e'tiroz → Rustam javob → moderator rad etadi → Dilshod'ga natija; yozuv o'chmaydi
// =============================================================================================================
console.log('\n=== G. Nizo ===');
await b.step('G1 Dilshod 1-tashrifga e\'tiroz bildiradi → "Ochiq nizo", audit dispute.opened', async () => {
    await openVehicle(S.vehPath);
    const idx = await b.eval(`[...document.querySelectorAll('article')].findIndex(a=>a.innerText.includes('45 200'))`);
    if (idx < 0) throw new Error('1-tashrif kartasi yo\'q');
    await b.eval(`(()=>{const a=document.querySelectorAll('article')[${idx}];const t=a.querySelector('button[aria-expanded]');if(t.getAttribute('aria-expanded')!=='true')t.click()})()`); await sleep(700);
    await b.eval(`[...document.querySelectorAll('article')[${idx}].querySelectorAll('button')].find(x=>x.innerText.includes('E‘tiroz bildirish')).click()`); await sleep(700);
    await b.fill('#dispute-reason', 'Tormoz kolodkalari almashtirilmagan, faqat tozalangan. Chek ham berilmagan.');
    await submit();
    await b.waitText('E\'tiroz qabul qilindi', 10000); await sleep(900);
    const d = sql(`select d.public_id||'|'||d.status||'|'||v.status from disputes d join service_visits v on v.id=d.service_visit_id where v.public_id='${S.v1}'`);
    const [pid, ds, vs] = d.split('|'); S.dispute = pid;
    if (ds !== 'open' || vs !== 'disputed') throw new Error('DB: ' + d);
    if (audit('dispute.opened', 'dispute', sql(`select id from disputes where public_id='${pid}'`)) !== 1) throw new Error('audit yo\'q');
    await shot('G1-dispute-opened');
    return d;
});
await b.step('G2 Rustam: "Yangi e‘tiroz" bildirishnomasi (DB + panel), javob yozadi', async () => {
    await waitNotif(P.rustam.id, 'DisputeOpened');
    await as(P.rustam.phone);
    await b.goto('/workshop/' + W1.slug); await sleep(1200);
    const bell = await filamentBell();
    if (!bell.includes('Yangi e‘tiroz')) throw new Error('panelda yo\'q: ' + bell.slice(0, 120));
    await b.goto(`/workshop/${W1.slug}/disputes/${S.dispute}`); await sleep(1200);
    const t = await mainText();
    if (!t.includes('Tormoz kolodkalari almashtirilmagan')) throw new Error('e\'tiroz matni yo\'q');
    if (t.includes(P.dilshod.phone.slice(4)) || t.includes(P.dilshod.name)) throw new Error('egasi shaxsi ko\'rinadi');
    await click('Javob yozish', 'main button'); await waitModal(); await sleep(500);
    await b.fill(id('mountedActionSchema0.response'), 'Kolodkalar almashtirilgan, eski kolodkalar mijozga qaytarilgan. Surat dalil ilova qilingan.');
    await clickModal('Yuborish'); await b.waitText('Javob yuborildi', 40000); await sleep(1000);
    const st = sql(`select status from disputes where public_id='${S.dispute}'`);
    if (st !== 'workshop_responded') throw new Error('DB: ' + st);
    await shot('G2-dispute-responded');
    return bell.slice(0, 80);
});
await b.step('G3 moderator /admin/disputes → "E‘tiroz rad etildi" → nizo rejected, tashrif confirmed', async () => {
    await as(USERS.moderator, PASSWORD);
    await b.goto('/admin/disputes'); await waitTable(); await tableSearch(S.vin);
    await rowClick(S.vin, 'Hal qilish');
    await waitModal('Nizoni hal qilish');
    await click('E‘tiroz rad etildi', '.fi-modal-window button, .fi-modal-window label');
    await fillLabel('Izoh', 'Ustaxona surat dalilini taqdim etdi, yozuv to‘g‘ri deb topildi.');
    await clickModal('Qarorni saqlash');
    await waitNotification('Nizo hal qilindi');
    const row = sql(`select d.status||'|'||v.status||'|'||(select count(*) from service_visits where public_id='${S.v1}') from disputes d join service_visits v on v.id=d.service_visit_id where d.public_id='${S.dispute}'`);
    if (row !== 'rejected|confirmed|1') throw new Error('DB: ' + row);
    if (audit('dispute.resolved', 'dispute', sql(`select id from disputes where public_id='${S.dispute}'`)) !== 1) throw new Error('audit yo\'q');
    return row;
});
await b.step('G4 Dilshod: "E‘tiroz ko‘rib chiqildi" bildirishnomasi; yozuv joyida, "Nizo rad etilgan"', async () => {
    await waitNotif(P.dilshod.id, 'DisputeResolved');
    await waitNotif(P.rustam.id, 'DisputeResolved');
    await as(P.dilshod.phone);
    const t = await openBell();
    if (!t.includes('E‘tiroz ko‘rib chiqildi')) throw new Error('panelda yo\'q: ' + t.slice(0, 160));
    await b.press('Escape');
    await openVehicle(S.vehPath); await expandAll();
    const arts = await articleTexts();
    await shot('G4-garage-after-dispute');
    const a = arts.find((x) => x.includes('45 200'));
    if (!a) throw new Error('yozuv yo\'qoldi!');
    if (/Ochiq nizo/.test(a)) throw new Error('hali "Ochiq nizo"');
    if (!a.includes('Tormoz kolodkalari almashtirilmagan')) throw new Error('egasi o\'z e\'tiroz matnini ko\'rmayapti');
    if (!a.includes('Moderator qarori')) throw new Error('moderator qarori ko\'rinmadi');
    return a.slice(0, 200);
});

// =============================================================================================================
// H. Tuzatish yozuvi
// =============================================================================================================
console.log('\n=== H. Tuzatish ===');
await b.step('H1 Rustam anomaliyali 2-tashrifga tuzatish yaratadi (46 100 km) → yuborib tasdiqlaydi (self_confirmed)', async () => {
    await as(P.rustam.phone);
    await b.goto(`/workshop/${W1.slug}/visits/${S.v2}`); await sleep(900);
    await click('Tuzatish kiritish', 'main button'); await waitModal(); await sleep(1200);
    await b.fill(id('mountedActionSchema0.odometer_km'), '46100');
    await clickModal('Qoralama yaratish');
    await b.waitText('Tuzatish qoralamasi yaratildi', 30000); await sleep(1500);
    S.v3 = (await b.path()).split('/').pop();
    const link = visit(S.v3, `(amends_visit_id=(select id from service_visits where public_id='${S.v2}'))||'|'||status`);
    if (link !== 'true|draft') throw new Error('DB: ' + link);
    await submitCurrentVisit();
    const mt = await confirmVisit(W1.slug, S.v3);
    const row = visit(S.v3, `status||'|'||self_confirmed||'|'||odometer_anomaly`);
    if (row !== 'confirmed|true|false') throw new Error('DB: ' + row);
    const orig = visit(S.v2, `status||'|'||odometer_km`);
    if (orig !== 'confirmed|41000') throw new Error('asl yozuv o\'zgardi: ' + orig);
    await shot('H1-correction-confirmed');
    if (!/o.zingiz yaratgansiz/i.test(mt)) return 'DIQQAT: o\'zi tasdiqlash modalida ogohlantirish yo\'q: ' + mt.slice(0, 100);
    return row;
});
await b.step('H2 garaj: tuzatish va asl yozuv ikkalasi ko\'rinadi ("Tuzatish yozuvi" / "Keyinroq tuzatilgan")', async () => {
    await waitNotif(P.dilshod.id, 'VisitConfirmed', 3);
    await as(P.dilshod.phone);
    await openVehicle(S.vehPath);
    const arts = await articleTexts();
    await b.setViewport(1280, 2400); await sleep(400); await shot('H2-garage-correction'); await b.setViewport(1280, 900);
    if (arts.length !== 3) throw new Error('tashriflar: ' + arts.length);
    const corr = arts.find((x) => x.includes('46 100')), orig = arts.find((x) => x.includes('41 000'));
    if (!corr || !corr.includes('Tuzatish yozuvi')) throw new Error('tuzatish belgisi yo\'q: ' + (corr || '').slice(0, 120));
    if (!orig || !orig.includes('Keyinroq tuzatilgan')) throw new Error('asl yozuvda "tuzatilgan" yo\'q: ' + (orig || '').slice(0, 120));
});

// =============================================================================================================
// I. Xaridor havolasi → mehmon
// =============================================================================================================
console.log('\n=== I. Xaridor havolasi ===');
await b.step('I1 Dilshod xaridor havolasini yaratadi (7 kun), audit share_link.created', async () => {
    await b.clickText('Xaridorga ulashish', 'button'); await sleep(700);
    await b.clickText('7 kun', '[role=dialog] label');
    await fillL('Yorliq', 'OLX xaridori Dilshod');
    await submit();
    await b.waitFor(`([...document.querySelectorAll('[role=dialog]')].pop()?.innerText||'').includes('Havola tayyor')`, 10000, 'Havola tayyor');
    S.share = await b.eval(`[...document.querySelectorAll('[role=dialog]')].pop().querySelector('.select-all').innerText.trim()`);
    await shot('I1-share-created');
    await closeDialog();
    if (!/\/s\/[A-Za-z0-9_-]{20,}$/.test(S.share)) throw new Error('URL: ' + S.share);
    if (audit('share_link.created', 'share_link') < 1) throw new Error('audit yo\'q');
});
await b.step('I2 MEHMON (cookiesiz): ochiladi, Dilshod ismi/telefoni YO\'Q (HTML + data-page), raqam maskalangan, narx yo\'q', async () => {
    await guest();
    const st = await b.goto(S.share);
    await b.waitText('Probeg dinamikasi', 20000); await sleep(1200);
    await expandAll();
    const h = await html(); const t = await b.text();
    const dp = await b.eval(`document.querySelector('[data-page]')?.dataset.page||''`);
    const raw = await b.eval(`fetch(location.pathname).then(r=>r.text())`);
    await b.setViewport(1280, 2400); await sleep(400); await shot('I2-guest-share'); await b.setViewport(1280, 900);
    if (st !== 200) throw new Error('HTTP ' + st);
    const all = h + dp + raw;
    const leaks = [P.dilshod.name, 'Dilshod', 'Ergashev', P.dilshod.phone, P.dilshod.phone.slice(4), S.plate, 'OLX xaridori Dilshod', '420000', '420 000', '350 000', 'Tormoz kolodkalari almashtirilmagan', P.jasur.name].filter((k) => all.includes(k));
    if (leaks.length) throw new Error('OSHKOR: ' + leaks.join(', '));
    const masked = `${S.plate.slice(0, 2)} ${S.plate[2]} *** ${S.plate.slice(-2)}`;
    if (!t.includes(masked)) throw new Error('maskalangan raqam yo\'q (' + masked + ')');
    if (!t.includes('Platformada qayd etilgan')) throw new Error('"Platformada qayd etilgan" ogohlantirishi yo\'q');
    if (!/anomaliya/i.test(t)) throw new Error('anomaliya ogohlantirishi yo\'q');
    if (!t.includes('Jasur Q.')) return 'DIQQAT: usta ismi "Jasur Q." ko\'rinmadi';
    return masked;
});

// =============================================================================================================
// K3–K6. Ikkinchi ustaxona egasi, begona panel, egasiz pasport (FR-6.4) va claim, takroriy telefon
// =============================================================================================================
console.log('\n=== K3–K6 ===');
await b.step('K6 bir xil telefon bilan ikkinchi marta ro\'yxatdan o\'tish → rad (o\'zbekcha)', async () => {
    await guest();
    await b.goto('/register'); await b.waitFor(`!!document.querySelector('input[type=tel]')`, 20000, 'register');
    await fillL('Ism va familiya', 'Soxta Dilshod'); await typePhone('Telefon raqami', P.dilshod.phone);
    await fillL('Parol', PW); await fillL('Parolni takrorlang', PW);
    await submit(); await sleep(500);
    const e = await errL('Telefon raqami');
    if ((await b.path()) !== '/register') throw new Error('ro\'yxatdan o\'tib ketdi!');
    if (sql(`select count(*) from users where phone='${P.dilshod.phone}'`) !== '1') throw new Error('dublikat user');
    if (!/allaqachon/.test(e)) throw new Error('xabar: ' + e);
    return e;
});
await b.step('K3a Bobur ro\'yxatdan o\'tib Rustam STIR\'i bilan ustaxona ochmoqchi → rad', async () => {
    await register(P.bobur);
    await b.goto('/workshop/new'); await b.waitText('STIR');
    await fillLabel('Nomi', W2.name); await fillLabel('STIR', W1.stir); await fillLabel('Telefon', W2.phone); await fillLabel('Shahar', W2.city); await fillLabel('Manzil', W2.address);
    await click("Ustaxonani ro'yxatdan o'tkazish", 'button[type=submit]'); await sleep(2500);
    const msg = (await fieldErrors()) + ' ' + (await notifText());
    await shot('K3-dup-stir');
    if (sql(`select count(*) from workshops where stir='${W1.stir}'`) !== '1') throw new Error('dublikat STIR');
    if (sql(`select count(*) from workshops where name='${W2.name}'`) !== '0') throw new Error('ustaxona yaratildi');
    if (!/STIR|allaqachon/.test(msg)) throw new Error('xabar yo\'q: ' + msg);
    return msg.trim().slice(0, 140);
});
await b.step('K3b Bobur o\'z STIR\'i bilan ochadi → pending; super admin tasdiqlaydi', async () => {
    await fillLabel('STIR', W2.stir); await sleep(300);
    await click("Ustaxonani ro'yxatdan o'tkazish", 'button[type=submit]');
    await b.waitFor(`!location.pathname.endsWith('/new')`, 25000, 'ustaxona yaratish');
    const row = sql(`select id||'|'||slug||'|'||status from workshops where stir='${W2.stir}'`);
    [W2.id, W2.slug] = row.split('|');
    if (!row.endsWith('|pending')) throw new Error('DB: ' + row);
    await as(USERS.superAdmin, PASSWORD);
    await b.goto('/admin/workshops'); await waitTable(); await tableSearch(W2.stir);
    await b.eval(`(()=>{const r=[...document.querySelectorAll('table tbody tr')].filter(r=>r.innerText.includes(${J(W2.name)}))[0];const t=r.querySelector('.fi-dropdown-trigger');t.scrollIntoView({block:'center'});t.dispatchEvent(new MouseEvent('mousedown',{bubbles:true,button:0}));t.click()})()`);
    await sleep(800);
    await click('Tasdiqlash', '.fi-dropdown-list-item'); await waitModal('Ustaxonani tasdiqlash'); await clickModal('Tasdiqlash');
    await waitNotification('Ustaxona tasdiqlandi');
    if (sql(`select status from workshops where id=${W2.id}`) !== 'verified') throw new Error('tasdiqlanmadi');
    return row;
});
await b.step('K4 Jasur Bobur ustaxonasi URL\'iga kira olmaydi (sahifa va Livewire)', async () => {
    await as(P.jasur.phone);
    const r = [];
    for (const p of ['', '/find-vehicle', '/visits', '/visits/create', '/members']) r.push(p + ':' + (await b.goto(`/workshop/${W2.slug}${p}`)));
    const t = await b.text();
    if (r.some((x) => /:200$/.test(x))) throw new Error('kirdi: ' + r.join(', '));
    if (t.includes(W2.name)) throw new Error('ustaxona nomi oshkor');
    return r.join(', ');
});
await b.step('K5a ustaxonasi yo\'q foydalanuvchi (Aziz) /workshop → faqat ustaxona yaratish, mashina qidira olmaydi', async () => {
    await as(P.aziz.phone);
    await b.goto('/workshop'); await sleep(800);
    const p = await b.path();
    const s = await b.goto(`/workshop/${W1.slug}/find-vehicle`);
    if (!/\/workshop\/new/.test(p)) throw new Error('yo\'l: ' + p);
    if (s === 200) throw new Error('begona panel ochildi');
    return `${p} · begona panel ${s}`;
});
S.uvin = makeVin('XWB');
await b.step('K5b Jasur egasiz yangi pasport yaratadi + tashrif → Rustam tasdiqlaydi', async () => {
    await as(P.jasur.phone);
    const t = await findVehicle(W1.slug, S.uvin);
    if (!t.includes('Mashina topilmadi')) throw new Error('topildi?');
    await click('Yangi pasport yaratish'); await waitModal(); await sleep(700);
    for (const [k, v] of Object.entries({ brand: 'Hyundai', model: 'Elantra', year: '2020', color: 'Kulrang' })) await b.fill(id('mountedActionSchema0.' + k), v);
    const vinVal = await b.eval(`document.querySelector(${J(id('mountedActionSchema0.vin'))})?.value||''`);
    if (vinVal !== S.uvin) await b.fill(id('mountedActionSchema0.vin'), S.uvin);
    await clickModal('Yaratish'); await sleep(2500);
    const v = sql(`select public_id||'|'||status from vehicles where vin='${S.uvin}'`);
    if (!v.endsWith('|unclaimed')) throw new Error('DB: ' + v);
    S.uPid = v.split('|')[0];
    await b.goto(`/workshop/${W1.slug}/visits/create?vehicle=${S.uPid}`); await b.waitText('Yangi tashrif'); await sleep(1000);
    await b.fill(id('form.odometer_km'), '88000'); await wizardNext();
    const [k] = await itemKeys();
    await fillItem(k, { category: 'Motor moyi', action: 'Almashtirildi', description: 'Egasiz mashina: moy almashtirildi' });
    await wizardNext(); await click('Yaratish', 'main button');
    await b.waitFor(`/\\/visits\\/[0-9A-Z]{26}$/.test(location.pathname)`, 25000, 'qoralama');
    await sleep(800);
    S.uv = (await b.path()).split('/').pop();
    await submitCurrentVisit();
    await as(P.rustam.phone);
    await confirmVisit(W1.slug, S.uv);
    if (visit(S.uv, 'status') !== 'confirmed') throw new Error('tasdiqlanmadi');
    return S.uvin;
});
await b.step('K5c boshqa verified ustaxona (Bobur, grant\'siz) egasiz mashina tarixini ko\'radi (FR-6.4)', async () => {
    await as(P.bobur.phone);
    const t = await findVehicle(W2.slug, S.uvin);
    await shot('K5-bobur-unclaimed-history');
    if (t.includes('Tarix yopiq')) throw new Error('tarix yopiq');
    if (!t.includes('Egasiz mashina: moy almashtirildi')) throw new Error('tarix ko\'rinmadi: ' + t.slice(-300));
});
await b.step('K5d haqiqiy egasi (Aziz) "claim" qiladi → tarixni ko\'radi; audit ownership.claimed', async () => {
    await as(P.aziz.phone);
    await addVehicleForm({ vin: S.uvin, brand: 'x', model: 'y', year: 2020, color: 'z' });
    await submit();
    await b.waitText('Bu mashinaning tarixi bor');
    await b.clickText('O‘zimga biriktirish');
    await b.waitFor(`/\\/garage\\/vehicles\\/[0-9A-Z]{26}$/.test(location.pathname)`, 20000, 'claim');
    await b.waitText('Xizmat tarixi'); await sleep(1500);
    const arts = await articleTexts();
    await shot('K5-aziz-claimed');
    const db = sql(`select v.status||'|'||o.status||'|'||o.user_id from vehicles v join ownerships o on o.vehicle_id=v.id and o.ended_at is null where v.vin='${S.uvin}'`);
    if (db !== `claimed|pending_verification|${P.aziz.id}`) throw new Error('DB: ' + db);
    if (arts.length !== 1) throw new Error('tarix: ' + arts.length);
    if (audit('ownership.claimed', 'ownership', sql(`select id from ownerships where vehicle_id=(select id from vehicles where vin='${S.uvin}') and ended_at is null`)) !== 1) throw new Error('audit yo\'q');
    return db;
});
await b.step('K5e claim\'dan keyin Bobur (grant\'siz) uchun tarix yopiladi; Jasur o\'z ustaxonasi yozuvini ko\'radi', async () => {
    await as(P.bobur.phone);
    const t = await findVehicle(W2.slug, S.uvin);
    if (!t.includes('Tarix yopiq')) throw new Error('Bobur hali tarixni ko\'ryapti');
    if (t.includes('Egasiz mashina: moy almashtirildi')) throw new Error('yozuv ko\'rinadi');
    await as(P.jasur.phone);
    const t2 = await findVehicle(W1.slug, S.uvin);
    if (!t2.includes('Egasiz mashina: moy almashtirildi')) throw new Error('o\'z ustaxonasi yozuvi ko\'rinmadi');
});
await b.step('K7 ro\'yxatdan o\'tish limiti (kuzatuv): xabar o\'zbekcha — server RetryAfter matni', async () => {
    // Ataylab urilmaydi: limit kalitida qolgan urinishlar soni va xabar shabloni tekshiriladi.
    const out = tinker(`echo \\App\\Support\\RetryAfter::message(1800);`);
    const left = tinker(`echo \\Illuminate\\Support\\Facades\\RateLimiter::remaining(md5("register"."register|172.30.0.1"), 10);`);
    if (!/Juda ko'p urinish/.test(out)) throw new Error('xabar: ' + out.slice(-200));
    return `xabar: "${out.split('\n').pop()}" · qolgan urinishlar (172.30.0.1): ${left.split('\n').pop()}`;
});

// =============================================================================================================
// J. Egalikni Malika'ga topshirish (Malika hali ro'yxatdan o'tmagan)
// =============================================================================================================
console.log('\n=== J. Egalikni topshirish ===');
const fmt = (p) => `+998 ${p.slice(4, 6)} ${p.slice(6, 9)} ${p.slice(9, 11)} ${p.slice(11)}`;
await b.step('J1 Dilshod Malika raqamiga topshiradi → "ro\'yxatdan o\'tmagan" izohi; audit transfer.initiated', async () => {
    await as(P.dilshod.phone);
    await openVehicle(S.vehPath);
    await b.clickText('Egalikni topshirish', 'button'); await sleep(700);
    await typePhone('Yangi egasining telefoni', P.malika.phone);
    await submit(); // tasdiq bosqichi
    await submit(); await sleep(900);
    const m = (await mainText()).replace(/\s+/g, ' ');
    await shot('J1-transfer-unregistered');
    if (!m.includes('Topshirish taklifi kutilmoqda') || !m.includes(fmt(P.malika.phone))) throw new Error('karta yo\'q');
    if (!m.includes('Bu raqam hali ro‘yxatdan o‘tmagan')) throw new Error('izoh yo\'q');
    const tr = sql(`select status||'|'||coalesce(to_user_id::text,'-') from ownership_transfers where vehicle_id=(select id from vehicles where vin='${S.vin}') order by id desc limit 1`);
    if (tr !== 'initiated|-') throw new Error('DB: ' + tr);
    if (audit('transfer.initiated', 'ownership_transfer') < 1) throw new Error('audit yo\'q');
});
await b.step('J2 Malika ro\'yxatdan o\'tadi → garajida taklif (to_user_id yo\'q, telefon tasdiqlanmagan) — kuzatuv', async () => {
    await register(P.malika);
    await sleep(500);
    const m = (await mainText()).replace(/\s+/g, ' ');
    await shot('J2-malika-garage-before-renew');
    const visible = m.includes(S.vin);
    return visible ? 'taklif darhol ko\'rinadi' : 'taklif hali ko\'rinmaydi (dizayn bo\'yicha: OTP yo\'q — Dilshod "Taklifni yangilash" qilishi kerak)';
});
await b.step('J3 Dilshod "Taklifni yangilash" → taklif Malika akkauntiga bog\'lanadi, Malika\'ga bildirishnoma', async () => {
    await as(P.dilshod.phone);
    await openVehicle(S.vehPath);
    await b.clickText('Taklifni yangilash', 'main button');
    await b.waitText('Taklif', 8000); await sleep(800);
    const tr = sql(`select status||'|'||coalesce(to_user_id::text,'-') from ownership_transfers where vehicle_id=(select id from vehicles where vin='${S.vin}') order by id desc limit 1`);
    if (tr !== `initiated|${P.malika.id}`) throw new Error('DB: ' + tr);
    await waitNotif(P.malika.id, 'TransferInitiated');
    return tr;
});
await b.step('J4 Malika garajida kiruvchi taklif + qo\'ng\'iroq → qabul qiladi', async () => {
    await as(P.malika.phone);
    const m = (await mainText()).replace(/\s+/g, ' ');
    const bt = await openBell(); await b.press('Escape'); await sleep(300);
    await shot('J4-malika-incoming');
    if (!m.includes('Sizga topshirilayotgan mashinalar') || !m.includes(S.vin)) throw new Error('kiruvchi taklif yo\'q');
    if (m.includes(P.dilshod.name) || m.includes(P.dilshod.phone.slice(4))) throw new Error('Dilshod shaxsi ko\'rinadi');
    if (!bt.includes('Egalikni qabul qilish taklifi')) throw new Error('qo\'ng\'iroqda yo\'q');
    await b.clickText('Qabul qilish', 'main button');
    await b.waitFor(`location.pathname.startsWith('/garage/vehicles/')`, 15000, 'mashina sahifasi');
    await b.waitText('Tabriklaymiz'); await sleep(1200);
});
await b.step('J5 Malika: butun tarix (3 yozuv), egalar soni 2, Dilshod shaxsi/izohi yo\'q; "Tasdiqlangan"', async () => {
    await openVehicle(S.vehPath);
    await expandAll();
    const m = await mainText(); const arts = await articleTexts(); const h = await html();
    await b.setViewport(1280, 2400); await sleep(400); await shot('J5-malika-vehicle'); await b.setViewport(1280, 900);
    if (arts.length !== 3) throw new Error('tarix: ' + arts.length);
    if (!/Egalar soni\s*2/.test(m)) throw new Error('egalar soni: ' + (m.match(/Egalar soni\s*\d+/) || [''])[0]);
    const leaks = [P.dilshod.name, P.dilshod.phone, P.dilshod.phone.slice(4), 'OLX xaridori Dilshod'].filter((k) => h.includes(k));
    if (leaks.length) throw new Error('oldingi egasi ma\'lumoti: ' + leaks.join(', '));
    const db = sql(`select v.status||'|'||o.status||'|'||o.user_id from vehicles v join ownerships o on o.vehicle_id=v.id and o.ended_at is null where v.vin='${S.vin}'`);
    if (db !== `verified|active|${P.malika.id}`) throw new Error('DB: ' + db);
    if (h.includes('Tormoz kolodkalari almashtirilmagan')) throw new Error('oldingi egasining nizo matni yangi egaga ko\'rinadi (FR-3.6)');
    if (!m.includes('E‘tirozni oldingi egasi bildirgan')) throw new Error('"oldingi egasi bildirgan" izohi yo\'q');
    if (!m.includes('Ustaxona javobi')) throw new Error('ustaxona javobi ko\'rinmadi');
    return `DB ${db}`;
});
await b.step('J6 Dilshod garajida mashina yo\'q, sahifa 403; havolasi mehmonga 410; audit ownership.ended/started', async () => {
    await as(P.dilshod.phone);
    if ((await b.text()).includes(S.vin)) throw new Error('Dilshod garajida qolgan');
    const st = await b.goto(S.vehPath);
    if (st !== 403) throw new Error('Dilshod uchun ' + st);
    await guest();
    const s2 = await b.goto(S.share);
    const t = await b.text();
    await shot('J6-share-410');
    if (s2 !== 410) throw new Error('havola ' + s2);
    if (!t.includes('Havola endi faol emas')) throw new Error('410 sahifa matni');
    if (audit('ownership.ended', 'ownership') < 1 || audit('ownership.started', 'ownership') < 1 || audit('transfer.accepted', 'ownership_transfer') < 1) throw new Error('audit yo\'q');
    const grant = sql(`select count(*) from vehicle_access_grants where vehicle_id=(select id from vehicles where vin='${S.vin}') and revoked_at is null`);
    if (grant !== '0') throw new Error('Dilshod grant\'i bekor bo\'lmadi: ' + grant);
});

// =============================================================================================================
// L. Mobil: garaj qo'ng'irog'i
// =============================================================================================================
console.log('\n=== L. Mobil ===');
await b.step('L3 mobil (375×812): Malika garaj qo\'ng\'irog\'i paneli ekranga sig\'adi', async () => {
    await as(P.malika.phone);
    await b.setViewport(375, 812, true);
    await b.goto('/garage'); await sleep(1500);
    await shot('L3-mobile-garage');
    await openBell();
    const r = await b.eval(`(()=>{const p=document.querySelector('[data-testid=notification-panel]').getBoundingClientRect();return {l:p.left,r:p.right,w:innerWidth}})()`);
    await shot('L3-mobile-bell');
    const ov = await b.eval('document.documentElement.scrollWidth - window.innerWidth');
    await b.press('Escape');
    await b.setViewport(1280, 900, false);
    if (r.l < 0 || r.r > r.w) throw new Error('panel ekrandan chiqdi: ' + J(r));
    if (ov > 4) throw new Error('gorizontal toshish ' + ov);
    return J(r);
});

// =============================================================================================================
// Yakuniy: audit zanjiri
// =============================================================================================================
await b.step('Z audit:verify → OK', async () => {
    let r;
    try { r = dc(['exec', '-T', 'app', 'php', 'artisan', 'audit:verify']); } catch (e) { r = String(e.stdout || '') + String(e.stderr || ''); }
    if (!/OK/.test(r)) throw new Error(r.slice(-200));
    return r.split('\n').pop();
});

console.log('\nTelefonlar: ' + Object.entries(P).map(([k, v]) => `${k} ${v.phone}`).join(', ') + ` · VIN ${S.vin} · egasiz VIN ${S.uvin}`);
await b.finish();
