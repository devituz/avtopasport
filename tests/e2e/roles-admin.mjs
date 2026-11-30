// MODERATOR va SUPER ADMIN rollari — admin panel (/admin) uchun to‘liq E2E sinov.
// Ishga tushirish:
//   APP_URL=http://localhost:8770 CDP_PORT=9343 node tests/e2e/roles-admin.mjs
//   ONLY=access,resources ...   — faqat tanlangan bosqichlar
// Sinov o‘z ma'lumotini yaratadi (telefonlar +99894000010X) va qayta ishga tushirishga chidamli (idempotent).
import { execSync } from 'node:child_process';
import { Browser, USERS, PASSWORD, BASE, sleep } from './lib.mjs';

const SHOTS = process.env.SHOT_DIR
    || '/private/tmp/claude-501/-Users-shohbozbekturgunov--claude-desktop2-spares-spare-rQ8SIC/211b5256-104f-4c56-ab9d-13986bbbc468/scratchpad/e2e-admin';
const ONLY = (process.env.ONLY || '').split(',').map((s) => s.trim()).filter(Boolean);
const on = (phase) => ONLY.length === 0 || ONLY.includes(phase);

// --- test ma'lumoti ---
const T = {
    ownerA: { name: 'Sinov Ega', phone: '+998940000101' },      // V1 (hujjat bilan → tasdiq), V4 (hujjatsiz)
    ownerB: { name: 'Sinov Davogar', phone: '+998940000102' },  // V2 (rad etiladi), keyin V3 ni claim qilib nizo ochadi
    usta: { name: 'Sinov Usta', phone: '+998940000103' },       // "Sinov Servis" admini (=usta), vaqtincha moderator
    V1: 'XWBTA69V5PA900011', V2: 'XWBTA69V7PA900012', V3: 'XWBTA69V9PA900013', V4: 'XWBTA69V0PA900014', V5: 'XWBTA69V0PA900015',
    workshop: { name: 'Sinov Servis', stir: '309900101', slug: null },
};

// --- yordamchilar ---
const sql = (q) => execSync(`docker compose exec -T postgres psql -U avtopasport -d avtopasport -tAc ${JSON.stringify(q)}`, { encoding: 'utf8' }).trim();
const artisan = (cmd) => { try { return execSync(`docker compose exec -T app php artisan ${cmd}`, { encoding: 'utf8' }).trim(); } catch (e) { return String(e.stdout || '') + String(e.stderr || ''); } };
const J = JSON.stringify;

const b = await new Browser({ port: Number(process.env.CDP_PORT || 9343) }).start();
const shot = (name) => b.screenshot(`${SHOTS}/${name}.png`);
// JS dialoglari (beforeunload / confirm) CDP'ni to‘xtatib qo‘ymasligi uchun avtomatik qabul qilinadi.
const dialogs = [];
{ const orig = b.ws.onmessage; b.ws.onmessage = (e) => { const m = JSON.parse(e.data); if (m.method === 'Page.javascriptDialogOpening') { dialogs.push(`${m.params.type}: ${m.params.message}`.slice(0, 160)); b.send('Page.handleJavaScriptDialog', { accept: true }).catch(() => {}); } orig(e); }; }

// Sessiyalarni foydalanuvchi bo‘yicha saqlaymiz — login rate limit'iga (5/daq) urilmaslik uchun.
const jar = new Map();
let current = null;
// Avval sahifani to‘xtatamiz: aks holda fon so‘rovlari (Livewire polling) javobi cookie'ni qayta o‘rnatib, sessiyalarni aralashtiradi.
async function park() { await b.send('Page.navigate', { url: 'about:blank' }); await sleep(400); }
async function saveJar() { if (current) jar.set(current, (await b.send('Network.getAllCookies')).cookies); }
async function as(phone) {
    if (current === phone) return;
    await park();
    await saveJar();
    await b.send('Network.clearBrowserCookies');
    if (jar.has(phone)) {
        await b.send('Network.setCookies', { cookies: jar.get(phone).map(({ name, value, domain, path, secure, httpOnly, sameSite, expires }) => ({ name, value, domain, path, secure, httpOnly, ...(sameSite ? { sameSite } : {}), ...(expires > 0 ? { expires } : {}) })) });
        current = phone;
        await b.goto('/garage');
        if (!(await b.path()).startsWith('/login')) return;
        await b.send('Network.clearBrowserCookies');
    }
    current = null;
    await b.login('garage', phone);
    current = phone;
}
async function guest() { await park(); await saveJar(); current = null; await b.send('Network.clearBrowserCookies'); }

/** Sahifa ichidagi fetch — status va content-type (joriy sessiya cookie'lari bilan). */
const fetchStatus = (url, opts = {}) => b.eval(`fetch(${J(url)}, Object.assign({credentials:'same-origin',redirect:'manual'}, ${J(opts)})).then(async r=>({status:r.status,type:r.headers.get('content-type')||'',redirected:r.type==='opaqueredirect'}))`);

/** Label matni bo‘yicha input/textarea'ni to‘ldiradi (React va Livewire uchun). */
async function fillLabel(label, value, root = 'document') {
    const ok = await b.eval(`(()=>{const R=${root};const lab=[...R.querySelectorAll('label')].filter(l=>l.offsetParent!==null&&l.innerText.trim().replace(/\\*$/,'').trim().startsWith(${J(label)}))[0];if(!lab)return false;let el=lab.htmlFor?document.getElementById(lab.htmlFor):null;if(!el)el=lab.parentElement.querySelector('input,textarea')||lab.closest('div').parentElement.querySelector('input,textarea');if(!el)return false;const proto=el.tagName==='TEXTAREA'?HTMLTextAreaElement.prototype:HTMLInputElement.prototype;el.focus();Object.getOwnPropertyDescriptor(proto,'value').set.call(el,${J(String(value))});el.dispatchEvent(new Event('input',{bubbles:true}));el.dispatchEvent(new Event('change',{bubbles:true}));el.dispatchEvent(new Event('blur',{bubbles:true}));return true})()`);
    if (!ok) throw new Error('Label topilmadi: ' + label);
    await sleep(150);
}
const MODAL = `[...document.querySelectorAll('.fi-modal-window')].filter(e=>e.offsetParent!==null).pop()`;
const modalText = () => b.eval(`(${MODAL})?.innerText||''`);
const waitModal = (text) => b.waitFor(`((${MODAL})?.innerText||'').includes(${J(text)})`, 12000, 'modal: ' + text);
const waitNoModal = () => b.waitFor(`!(${MODAL})`, 12000, 'modal yopilishi');
async function modalClick(text) {
    const ok = await b.eval(`(()=>{const m=${MODAL};if(!m)return false;const el=[...m.querySelectorAll('button,a,label')].filter(e=>e.offsetParent!==null&&e.innerText.trim()===${J(text)})[0]||[...m.querySelectorAll('button,a,label')].filter(e=>e.offsetParent!==null&&e.innerText.trim().includes(${J(text)}))[0];if(!el)return false;el.click();return true})()`);
    if (!ok) throw new Error('Modal tugmasi topilmadi: ' + text);
    await sleep(600);
}
const modalFill = (label, value) => fillLabel(label, value, `(${MODAL})`);
/** Sahifa sarlavhasidagi (header) amal tugmasi. */
async function headerClick(text) {
    const ok = await b.eval(`(()=>{const el=[...document.querySelectorAll('.fi-header button, .fi-header a:not(.fi-breadcrumbs-item-label)')].filter(e=>e.offsetParent!==null&&e.innerText.trim()===${J(text)})[0];if(!el)return false;el.click();return true})()`);
    if (!ok) throw new Error('Sarlavha tugmasi topilmadi: ' + text);
    await sleep(600);
}
const headerButtons = () => b.eval(`[...document.querySelectorAll('.fi-header button, .fi-header a:not(.fi-breadcrumbs-item-label)')].filter(e=>e.offsetParent!==null).map(e=>e.innerText.trim()).filter(Boolean)`);
/** Jadval: qatorlar matni. */
const rows = () => b.eval(`[...document.querySelectorAll('.fi-ta-table tbody tr, table tbody tr')].filter(r=>r.offsetParent!==null&&!r.querySelector('.fi-ta-empty-state')).map(r=>r.innerText.replace(/\\s+/g,' ').trim()).filter(Boolean)`);
const waitTable = () => b.waitFor(`document.querySelectorAll('.fi-ta-table tbody tr, table tbody tr').length>0 || !!document.querySelector('.fi-ta-empty-state')`, 20000, 'jadval');
/** Jadval qatoridagi amal tugmasi (qator matni bo‘yicha). */
async function rowClick(rowText, actionText) {
    const ok = await b.eval(`(()=>{const r=[...document.querySelectorAll('table tbody tr')].filter(r=>r.innerText.includes(${J(rowText)}))[0];if(!r)return 'norow';const el=[...r.querySelectorAll('button,a')].filter(e=>e.innerText.trim()===${J(actionText)})[0];if(!el)return 'noaction';el.scrollIntoView({block:'center'});el.click();return 'ok'})()`);
    if (ok !== 'ok') throw new Error(`Qator amali topilmadi (${ok}): "${rowText}" → "${actionText}"`);
    await sleep(700);
}
const rowActions = (rowText) => b.eval(`(()=>{const r=[...document.querySelectorAll('table tbody tr')].filter(r=>r.innerText.includes(${J(rowText)}))[0];if(!r)return null;return [...r.querySelectorAll('button,a')].map(e=>(e.innerText||e.getAttribute('aria-label')||e.title||'').trim()).filter(Boolean)})()`);
async function tableSearch(q) {
    await b.eval(`(()=>{const el=document.querySelector('.fi-ta-search-field input');el.focus();Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set.call(el,${J(q)});el.dispatchEvent(new Event('input',{bubbles:true}));return true})()`);
    await sleep(1800);
}
const notifications = () => b.eval(`[...document.querySelectorAll('.fi-no-notification')].map(n=>n.innerText.replace(/\\s+/g,' ').trim())`);
const waitNotification = (text) => b.waitFor(`[...document.querySelectorAll('.fi-no-notification')].some(n=>n.innerText.includes(${J(text)}))`, 12000, 'bildirishnoma: ' + text);
const navItems = () => b.eval(`[...document.querySelectorAll('.fi-sidebar-nav a')].map(a=>a.innerText.replace(/\\s+/g,' ').trim()).filter(Boolean)`);
/** Inglizcha qolgan standart Filament/Laravel matnlari. */
const ENGLISH = /\b(Search|Filters?|Reset|Apply|View|Edit|Delete|Create|New|Cancel|Close|Confirm|Submit|Save|Actions?|Showing|results|of|Per page|Previous|Next|Sign out|Log ?out|Dashboard|Notifications|No notifications|Mark all as read|Clear|Select an option|Loading|Sort by|Toggle columns|Columns|All|Yes|No|Are you sure|Open|Collapse|Expand|Light|Dark|System|Forbidden|Not Found|Page Not Found|Server Error|Unauthorized|Go back|records?)\b/g;
async function english() {
    const t = await b.text();
    return [...new Set((t.match(ENGLISH) || []))].filter((w) => !['of', 'No', 'All', 'New', 'View', 'Open'].includes(w) || new RegExp(`(^|\\n)\\s*${w}\\s*(\\n|$)`).test(t));
}
async function assertHealthy(label, opts) {
    const p = await b.health(opts);
    const en = await english();
    if (en.length) p.push('inglizcha matn: ' + en.join(', '));
    b.check(label, p.length === 0, p.join('; '));
}

// ============================================================ 1. KIRISH NAZORATI
if (on('access')) {
    await guest();
    await b.goto('/admin');
    b.check('mehmon /admin → login sahifasiga yo‘naltiriladi', (await b.path()).startsWith('/admin/login'), await b.path());
    await assertHealthy('admin login sahifasi sog‘lom va o‘zbekcha');
    await shot('01-admin-login');

    for (const [who, phone] of [['oddiy foydalanuvchi (Cobalt egasi)', USERS.owner], ['ustaxona admini (Turbo)', USERS.turboAdmin], ['usta (Turbo)', USERS.turboMechanic]]) {
        await as(phone);
        const st = await b.goto('/admin');
        b.check(`${who}: /admin → 403`, st === 403, `status ${st}, path ${await b.path()}`);
        if (who.startsWith('oddiy')) { await shot('02-admin-403-user'); await assertHealthy('403 sahifasi o‘zbekcha', { allowStatus: [403] }); }
        for (const p of ['/admin/users', '/admin/audit-logs', '/admin/ownerships', '/admin/service-visits', '/admin/workshops', '/admin/disputes', '/admin/vehicles']) {
            const s = await b.goto(p);
            if (s !== 403) b.fail(`${who}: ${p} → 403`, `status ${s}`);
        }
        b.ok(`${who}: barcha /admin/* resurslari 403`);
    }

    await as(USERS.moderator);
    let st = await b.goto('/admin');
    b.check('moderator /admin ga kiradi', st === 200 && (await b.path()) === '/admin', `status ${st}`);
    const modNav = await navItems();
    await shot('03-moderator-dashboard');
    await as(USERS.superAdmin);
    st = await b.goto('/admin');
    b.check('super admin /admin ga kiradi', st === 200, `status ${st}`);
    const supNav = await navItems();
    await shot('04-superadmin-dashboard');
    console.log('     moderator menyusi:', modNav.join(' | '));
    console.log('     super admin menyusi:', supNav.join(' | '));
    for (const item of ['Ustaxonalar', 'Egaliklar', 'Nizolar', 'Mashinalar', 'Xizmat tashriflari', 'Foydalanuvchilar', 'Audit jurnali']) {
        b.check(`menyu: "${item}" moderatorda bor`, modNav.some((n) => n.toLowerCase().startsWith(item.toLowerCase())));
        b.check(`menyu: "${item}" super adminda bor`, supNav.some((n) => n.toLowerCase().startsWith(item.toLowerCase())));
    }
}

// ============================================================ 2. RESURSLAR (ro‘yxat, qidiruv, filtr, saralash, ko‘rish)
const RESOURCES = [
    { key: 'users', title: 'Foydalanuvchilar', wait: 'Bekzod Karimov', search: '+998900000030', expect: 'Aziz Nematov', none: 'zzzyyqq', empty: 'Foydalanuvchilar yo‘q', cols: ['Ism', 'Telefon', 'Rol'], sort: 'Ism', filter: 'filters[platform_role][value]=moderator', filterExpect: 'Dilnoza Rahimova', filterReject: 'Aziz Nematov' },
    { key: 'workshops', title: 'Ustaxonalar', wait: 'Turbo Servis', search: '305123456', expect: 'Turbo Servis', none: 'zzzyyqq', empty: 'Ustaxonalar yo‘q', cols: ['Nomi', 'STIR', 'Holat'], sort: 'Nomi', filter: 'filters[status][value]=blocked', filterEmpty: true },
    { key: 'vehicles', title: 'Mashinalar', wait: 'XWBJA69V9KA123456', search: 'LGXCE4CB3R0123457', expect: 'BYD', none: 'zzzyyqq', empty: 'Mashinalar yo‘q', cols: ['VIN', 'Raqam', 'Holat', 'Egasi'], sort: 'Tashriflar', filter: 'filters[status][value]=verified', filterExpect: 'XWBJA69V9KA123456', filterReject: 'LGXCE4CB3R0123457' },
    { key: 'service-visits', title: 'Xizmat tashriflari', wait: 'XWBJA69V9KA123456', search: 'Avto Usta Pro', expect: 'Avto Usta Pro', none: 'zzzyyqq', empty: 'Tashriflar topilmadi', cols: ['Sana', 'Mashina', 'Ustaxona', 'Probeg', 'Holat', 'Ishonch'], sort: 'Probeg', filter: 'filters[odometer_anomaly][value]=1', filterExpect: 'XWBJA69V9KA123456' },
    { key: 'ownerships', title: 'Egaliklar', wait: 'Malika Saidova', search: 'Malika', expect: 'LGXCE4CB3R0123457', none: 'zzzyyqq', empty: 'Egalik da‘volari yo‘q', cols: ['Mashina', 'Da‘vogar', 'Holat', 'Hujjat'], sort: 'Boshlangan', filter: 'filters[status][value]=pending_verification', filterExpect: 'Malika Saidova', filterReject: 'Aziz Nematov' },
    { key: 'disputes', title: 'Nizolar', wait: 'Avto Usta Pro', search: 'XWBJA69V9KA123456', expect: 'Avto Usta Pro', none: 'zzzyyqq', empty: 'Nizolar yo‘q', cols: ['Mashina', 'Ustaxona', 'E‘tiroz', 'Holat'], sort: 'Ochilgan' },
    { key: 'audit-logs', title: 'Audit jurnali', wait: 'Tizim', search: 'workshop.status_changed', expect: 'workshop.status_changed', none: 'zzzyyqq', empty: 'Audit yozuvlari yo‘q', cols: ['Vaqt', 'Amal', 'Obyekt', 'Bajaruvchi'], sort: 'Vaqt', paginate: true },
];
if (on('resources')) {
    for (const [role, phone] of [['moderator', USERS.moderator], ['super admin', USERS.superAdmin]]) {
        await as(phone);
        for (const r of RESOURCES) {
            await b.step(`[${role}] ${r.title}: ro‘yxat`, async () => {
                const st = await b.goto(`/admin/${r.key}`);
                if (st !== 200) throw new Error('HTTP ' + st);
                await waitTable();
                await sleep(500);
                const text = await b.text();
                const missing = r.cols.filter((c) => !text.includes(c));
                if (missing.length) throw new Error('ustun yo‘q: ' + missing.join(', '));
                const p = await b.health(); const en = await english();
                if (en.length) p.push('inglizcha: ' + en.join(', '));
                if (p.length) throw new Error(p.join('; '));
                return `${(await rows()).length} qator`;
            });
            if (role === 'moderator') await shot(`10-list-${r.key}`);
            const acts = await b.eval(`[...document.querySelectorAll('table tbody tr')].flatMap(r=>[...r.querySelectorAll('button,a')].map(e=>e.innerText.trim())).filter(Boolean)`);
            const bad = [...new Set(acts)].filter((a) => /tahrir|o‘chirish|o‘chirish|edit|delete/i.test(a));
            b.check(`[${role}] ${r.title}: qatorlarda Tahrirlash/O‘chirish yo‘q`, bad.length === 0, bad.join(', '));
            const bulk = await b.eval(`!!document.querySelector('table .fi-ta-record-checkbox, table input[type=checkbox].fi-checkbox-input')`);
            b.check(`[${role}] ${r.title}: bulk tanlash (checkbox) yo‘q`, !bulk);
            const create = await headerButtons();
            b.check(`[${role}] ${r.title}: "Yaratish" tugmasi yo‘q`, create.length === 0, create.join(', '));

            if (role === 'moderator') {
                await b.step(`${r.title}: qidiruv "${r.search}"`, async () => {
                    await tableSearch(r.search);
                    await b.waitFor(`document.body.innerText.includes(${J(r.expect)})`, 8000, 'qidiruv natijasi');
                    const n = (await rows()).length;
                    const p = await b.health(); if (p.length) throw new Error(p.join('; '));
                    return `${n} qator`;
                });
                await b.step(`${r.title}: bo‘sh holat matni`, async () => {
                    await tableSearch(r.none);
                    await b.waitFor(`!!document.querySelector('.fi-ta-empty-state')`, 8000, 'bo‘sh holat');
                    const t = await b.eval(`document.querySelector('.fi-ta-empty-state').innerText`);
                    if (r.key === 'audit-logs') await shot('11-empty-audit');
                    if (!t.includes(r.empty)) throw new Error('kutilgan: ' + r.empty + ', keldi: ' + t.replace(/\s+/g, ' '));
                    return t.replace(/\s+/g, ' ').slice(0, 90);
                });
                await tableSearch('');
                if (r.filter) await b.step(`${r.title}: filtr (${r.filter})`, async () => {
                    await b.goto(`/admin/${r.key}?${r.filter}`);
                    await waitTable(); await sleep(600);
                    const t = await b.text();
                    if (r.filterEmpty) { if (!t.includes(r.empty)) throw new Error('bo‘sh holat kutilgan edi'); }
                    else {
                        if (!t.includes(r.filterExpect)) throw new Error('filtrda yo‘q: ' + r.filterExpect);
                        if (r.filterReject && (await rows()).some((x) => x.includes(r.filterReject))) throw new Error('filtrdan o‘tmasligi kerak edi: ' + r.filterReject);
                    }
                    const ind = await b.eval(`!!document.querySelector('.fi-ta-filter-indicators')`);
                    if (!ind) throw new Error('filtr indikatori ko‘rinmadi');
                    const p = await b.health(); const en = await english(); if (en.length) p.push('inglizcha: ' + en.join(', '));
                    if (p.length) throw new Error(p.join('; '));
                });
                await b.step(`${r.title}: saralash "${r.sort}"`, async () => {
                    await b.goto(`/admin/${r.key}`); await waitTable(); await sleep(400);
                    const before = (await rows()).join('|');
                    const click = `(()=>{const el=[...document.querySelectorAll('table thead th button, table thead th [role=button]')].filter(e=>e.innerText.trim()===${J(r.sort)})[0];if(!el)return false;el.click();return true})()`;
                    if (!(await b.eval(click))) throw new Error('saralash tugmasi yo‘q');
                    await sleep(1500);
                    const a1 = (await rows()).join('|');
                    await b.eval(click); await sleep(1500);
                    const a2 = (await rows()).join('|');
                    const p = await b.health(); if (p.length) throw new Error(p.join('; '));
                    if ((await rows()).length > 1 && a1 === a2 && a1 === before) {
                        // Seed yozuvlari bir xil soniyada yaratilgan bo'lsa (audit), saralash ko'rinadigan tartibni o'zgartirmaydi.
                        const sortCol = await b.eval(`(()=>{const i=[...document.querySelectorAll('table thead th')].findIndex(t=>t.innerText.trim()===${J(r.sort)});return [...document.querySelectorAll('table tbody tr')].map(r=>(r.querySelectorAll('td')[i]?.innerText||'').trim())})()`);
                        if (new Set(sortCol).size <= 1) return 'barcha qatorlarda "' + r.sort + '" bir xil — farq ko‘rinmaydi';
                        throw new Error('tartib o‘zgarmadi');
                    }
                });
                if (r.paginate) await b.step(`${r.title}: sahifalash`, async () => {
                    await b.goto(`/admin/${r.key}`); await waitTable(); await sleep(400);
                    const first = (await rows())[0];
                    const pg = await b.eval(`document.querySelector('.fi-pagination')?.innerText.replace(/\\s+/g,' ')||''`);
                    if (!pg) throw new Error('sahifalash ko‘rinmadi');
                    const ok = await b.eval(`(()=>{const el=document.querySelector('.fi-pagination [rel=next], .fi-pagination button[aria-label*="eyingi"], .fi-pagination-next-btn, .fi-pagination li:last-child button');if(!el)return false;el.click();return true})()`);
                    if (!ok) throw new Error('"Keyingi" tugmasi topilmadi: ' + pg);
                    await sleep(1500);
                    const second = (await rows())[0];
                    if (first === second) throw new Error('2-sahifa ochilmadi');
                    const en = await english(); if (en.length) throw new Error('inglizcha: ' + en.join(', '));
                    return pg.slice(0, 80);
                });
            }
            await b.step(`[${role}] ${r.title}: ko‘rish sahifasi`, async () => {
                await b.goto(`/admin/${r.key}`); await waitTable(); await sleep(400);
                const href = await b.eval(`(()=>{const a=[...document.querySelectorAll('table tbody tr a')].filter(a=>/\\/admin\\/${r.key}\\/[^/?]+$/.test(a.pathname))[0];return a?a.pathname:null})()`);
                if (!href) throw new Error('ko‘rish havolasi yo‘q');
                const st = await b.goto(href);
                if (st !== 200) throw new Error(`HTTP ${st} ${href}`);
                await sleep(600);
                const p = await b.health(); const en = await english(); if (en.length) p.push('inglizcha: ' + en.join(', '));
                const hb = await headerButtons();
                const bad2 = hb.filter((a) => /tahrir|o‘chirish|o‘chirish|edit|delete/i.test(a));
                if (bad2.length) p.push('taqiqlangan tugma: ' + bad2.join(', '));
                if (role === 'moderator') await shot(`12-view-${r.key}`);
                if (p.length) throw new Error(p.join('; '));
                return href + (hb.length ? ' [' + hb.join(', ') + ']' : '');
            });
        }
    }
}

// ============================================================ TEST MA'LUMOTI (idempotent)
const one = (q) => sql(q).split('\n')[0] || '';
const TRANS = { A: 1, B: 2, C: 3, D: 4, E: 5, F: 6, G: 7, H: 8, J: 1, K: 2, L: 3, M: 4, N: 5, P: 7, R: 9, S: 2, T: 3, U: 4, V: 5, W: 6, X: 7, Y: 8, Z: 9 };
const WEIGHTS = [8, 7, 6, 5, 4, 3, 2, 10, 0, 9, 8, 7, 6, 5, 4, 3, 2];
const vinFix = (vin) => { const sum = [...vin].reduce((a, c, i) => a + (/\d/.test(c) ? +c : TRANS[c]) * WEIGHTS[i], 0) % 11; return vin.slice(0, 8) + (sum === 10 ? 'X' : String(sum)) + vin.slice(9); };
for (const k of ['V1', 'V2', 'V3', 'V4', 'V5']) T[k] = vinFix(T[k]);
const uid = (phone) => one(`select id from users where phone='${phone}'`);
const veh = (vin) => { const r = one(`select id||'|'||public_id||'|'||status from vehicles where vin='${vin}'`); if (!r) return null; const [id, pid, status] = r.split('|'); return { id, pid, status }; };
const own = (vin, phone) => { const r = one(`select o.id||'|'||o.status||'|'||coalesce(o.verification_doc_path,'')||'|'||(o.ended_at is not null) from ownerships o join vehicles v on v.id=o.vehicle_id join users u on u.id=o.user_id where v.vin='${vin}' and u.phone='${phone}' order by o.id desc limit 1`); if (!r) return null; const [id, status, doc, ended] = r.split('|'); return { id, status, doc, ended: ended === 'true' || ended === 't' }; };
const wsRow = () => { const r = one(`select id||'|'||public_id||'|'||slug||'|'||status from workshops where stir='${T.workshop.stir}'`); if (!r) return null; const [id, pid, slug, status] = r.split('|'); return { id, pid, slug, status }; };
const MOD_ID = uid(USERS.moderator), SUP_ID = uid(USERS.superAdmin);
const auditCount = (action, entityType, entityId) => Number(one(`select count(*) from audit_logs where action='${action}' and entity_type='${entityType}' and entity_id=${entityId}`));

async function register(u) {
    if (uid(u.phone)) return 'mavjud';
    await guest();
    await b.goto('/register');
    await fillLabel('Ism va familiya', u.name);
    await b.type('input[type=tel]', u.phone.replace('+998', ''));
    await fillLabel('Parol', PASSWORD);
    await fillLabel('Parolni takrorlang', PASSWORD);
    await b.eval(`document.querySelector('form button[type=submit]').click()`);
    await b.waitFor(`location.pathname.startsWith('/garage')`, 20000, 'ro‘yxatdan o‘tish: ' + u.phone);
    await sleep(800);
    current = u.phone;
    if (!uid(u.phone)) throw new Error('foydalanuvchi DB da yo‘q');
    return 'yaratildi';
}
async function addVehicle(u, vin, brand, model, year, color) {
    if (veh(vin)) return 'mavjud';
    await as(u.phone);
    await b.goto('/garage/vehicles/create');
    await fillLabel('VIN kodi', vin);
    await fillLabel('Marka', brand); await fillLabel('Model', model);
    await fillLabel('Ishlab chiqarilgan yil', year); await fillLabel('Rang', color);
    await b.eval(`document.querySelector('form button[type=submit]').click()`);
    await b.waitFor(`/^\\/garage\\/vehicles\\/[0-9A-Z]{26}$/.test(location.pathname)`, 20000, 'mashina sahifasi');
    await sleep(800);
    return 'yaratildi ' + (await b.path());
}
/** Filament: maydon label'i bo‘yicha maxsus select'dan variant tanlaydi. */
async function pickSelect(label, option, root = 'document') {
    const opened = await b.eval(`(()=>{const R=${root};const f=[...R.querySelectorAll('.fi-fo-field')].filter(f=>f.offsetParent!==null&&(f.querySelector('.fi-fo-field-label')?.innerText||'').trim().startsWith(${J(label)})&&f.querySelector('.fi-select-input-btn'))[0];if(!f)return false;f.querySelector('.fi-select-input-btn').click();return true})()`);
    if (!opened) throw new Error('Select topilmadi: ' + label);
    await b.waitFor(`[...document.querySelectorAll('[role=option]')].some(o=>o.offsetParent!==null)`, 8000, 'select variantlari: ' + label);
    const opts = await b.eval(`[...document.querySelectorAll('[role=option]')].filter(o=>o.offsetParent!==null).map(o=>o.innerText.trim())`);
    const ok = await b.eval(`(()=>{const o=[...document.querySelectorAll('[role=option]')].filter(o=>o.offsetParent!==null&&o.innerText.trim()===${J(option)})[0];if(!o)return false;o.click();return true})()`);
    if (!ok) throw new Error(`Variant "${option}" yo‘q: [${opts.join(', ')}]`);
    await sleep(700);
    return opts;
}
/** Sahifaning asosiy Livewire komponentida usulni to‘g‘ridan-to‘g‘ri chaqiradi (UI'ni chetlab o‘tish urinishlari uchun). */
const wireCall = (method, ...args) => b.eval(`(async()=>{const c=window.Livewire.all().find(c=>/pages\\./.test(c.name));if(!c)return 'nocomponent';const T=new Promise(r=>setTimeout(()=>r('timeout'),6000));const run=(async()=>{try{await c.$wire.call(${J(method)}, ...${J(args)});return 'called; mounted='+JSON.stringify((c.$wire.mountedActions||[]).map(a=>a.name))}catch(e){return 'error:'+String(e&&e.message||e).slice(0,160)}})();return Promise.race([run,T])})()`);
/** $wire.set (+ ixtiyoriy call) — vaqt cheklovi bilan. */
const wireSet = (path, value) => b.eval(`(async()=>{const c=window.Livewire.all().find(c=>/pages\\./.test(c.name));if(!c)return 'nocomponent';const T=new Promise(r=>setTimeout(()=>r('timeout'),5000));const run=(async()=>{try{await c.$wire.set(${J(path)}, ${J(value)});return 'set'}catch(e){return 'error'}})();return Promise.race([run,T])})()`);

const NEEDS_DATA = ['setup', 'ownership', 'workshop', 'dispute', 'users', 'audit', 'immutable'].some(on);
if (NEEDS_DATA) {
    for (const u of [T.ownerA, T.ownerB, T.usta]) await b.step(`setup: ro‘yxatdan o‘tish ${u.phone}`, () => register(u));
    await b.step('setup: V1 (ega A, hujjat bilan)', () => addVehicle(T.ownerA, T.V1, 'Kia', 'K5', 2023, 'Oq'));
    await b.step('setup: V4 (ega A, hujjatsiz)', () => addVehicle(T.ownerA, T.V4, 'Kia', 'Sonet', 2024, 'Kulrang'));
    await b.step('setup: V2 (da‘vogar B)', () => addVehicle(T.ownerB, T.V2, 'Hyundai', 'Elantra', 2022, 'Qora'));
    await b.step('setup: V1 ga texpasport yuklash', async () => {
        const o = own(T.V1, T.ownerA.phone);
        if (o.doc || o.status !== 'pending_verification') return 'mavjud';
        await as(T.ownerA.phone);
        await b.goto('/garage/vehicles/' + veh(T.V1).pid);
        await b.waitText('Texpasportni yuklash');
        await shot('20-garage-pending-banner');
        await b.clickText('Texpasportni yuklash', 'button');
        await sleep(600);
        if (!(await b.attachImage('input[type=file]:not([capture])', 'texpasport.jpg', 'TEXPASPORT ' + T.V1))) throw new Error('fayl inputi yo‘q');
        await sleep(800);
        await b.clickText('Moderatorga yuborish', 'button');
        await b.waitFor(`document.body.innerText.includes('Hujjat yuborilgan')||document.body.innerText.includes('tekshirmoqda')`, 15000, 'hujjat yuborildi');
        await shot('21-garage-doc-sent');
        if (!own(T.V1, T.ownerA.phone).doc) throw new Error('verification_doc_path bo‘sh');
    });
    await b.step('setup: ustaxona "Sinov Servis" (/workshop/new)', async () => {
        if (wsRow()) return 'mavjud';
        await as(T.usta.phone);
        await b.goto('/workshop/new');
        await b.waitText('STIR');
        const p = await b.health(); if (p.length) throw new Error(p.join('; '));
        await fillLabel('Nomi', T.workshop.name); await fillLabel('STIR', T.workshop.stir);
        await fillLabel('Telefon', '+998711234567'); await fillLabel('Shahar', 'Toshkent'); await fillLabel('Manzil', 'Sergeli tumani, Sinov ko‘chasi 1');
        await shot('22-workshop-new');
        await b.clickText("Ustaxonani ro‘yxatdan o‘tkazish", 'button[type=submit]');
        await b.waitFor(`!location.pathname.endsWith('/new')`, 20000, 'ustaxona yaratish');
        await sleep(1200);
        const w = wsRow(); if (!w) throw new Error('ustaxona DB da yo‘q');
        if (w.status !== 'pending') throw new Error('holat pending emas: ' + w.status);
        return w.slug;
    });
}

// ============================================================ 3. EGALIK
if (on('ownership')) {
    const o1 = own(T.V1, T.ownerA.phone), o2 = own(T.V2, T.ownerB.phone), o4 = own(T.V4, T.ownerA.phone);
    const docUrl = `/admin-files/ownership/${o1.id}`;

    await as(T.ownerB.phone);
    let f = await fetchStatus(docUrl);
    b.check('oddiy foydalanuvchi texpasport URL → 403', f.status === 403, J(f));
    await as(T.ownerA.phone);
    f = await fetchStatus(docUrl);
    b.check('hujjat egasining o‘zi ham /admin-files → 403 (faqat moderator)', f.status === 403, J(f));
    await as(USERS.turboAdmin);
    f = await fetchStatus(docUrl);
    b.check('ustaxona admini texpasport URL → 403', f.status === 403, J(f));
    await guest(); await b.goto('/login');
    f = await fetchStatus(docUrl);
    b.check('mehmon texpasport URL → login (redirect)', f.redirected || f.status === 302 || f.status === 401, J(f));

    await as(USERS.moderator);
    f = await fetchStatus(docUrl);
    b.check('moderator texpasport URL → 200 rasm', f.status === 200 && f.type.startsWith('image/'), J(f));
    f = await fetchStatus(`/admin-files/ownership/${o4.id}`);
    b.check('hujjati yo‘q egalik URL → 404', f.status === 404, J(f));
    f = await fetchStatus('/admin-files/ownership/99999999');
    b.check('mavjud bo‘lmagan egalik URL → 404', f.status === 404, J(f));

    await b.goto('/admin/ownerships'); await waitTable();
    await tableSearch(T.V1);
    await b.step('Egaliklar: V1 qatorida Hujjat / Tasdiqlash / Rad etish', async () => {
        const a = await rowActions(T.V1);
        if (o1.status === 'pending_verification') { for (const x of ['Hujjat', 'Tasdiqlash', 'Rad etish']) if (!a.includes(x)) throw new Error(`"${x}" yo‘q: ${a.join(', ')}`); }
        const href = await b.eval(`[...document.querySelectorAll('table tbody tr a')].filter(a=>a.innerText.trim()==='Hujjat')[0]?.getAttribute('href')`);
        if (!href || !href.endsWith(docUrl)) throw new Error('hujjat havolasi: ' + href);
        return a.join(', ');
    });
    await shot('30-ownerships-v1-row');

    if (o1.status === 'pending_verification') {
        await b.step('Egalik: hujjat bilan tasdiqlash (V1)', async () => {
            await rowClick(T.V1, 'Tasdiqlash');
            await waitModal('Egalikni tasdiqlash');
            const mt = await modalText();
            if (!mt.includes('Texpasportdagi VIN')) throw new Error('modal matni: ' + mt);
            await shot('31-approve-modal');
            await modalClick('Tasdiqlash');
            await waitNotification('Egalik tasdiqlandi');
            const o = own(T.V1, T.ownerA.phone), v = veh(T.V1);
            if (o.status !== 'active') throw new Error('ownership: ' + o.status);
            if (v.status !== 'verified') throw new Error('vehicle: ' + v.status);
            const by = one(`select verified_by from ownerships where id=${o.id}`);
            if (by !== MOD_ID) throw new Error('verified_by=' + by);
        });
        await sleep(800);
        await b.step('Egalik: tasdiqdan keyin amallar yo‘qoladi', async () => {
            const a = await rowActions(T.V1);
            if (a.includes('Tasdiqlash') || a.includes('Rad etish')) throw new Error(a.join(', '));
            const t = (await rows()).join(' ');
            if (!t.includes('Faol') || !t.includes('Dilnoza Rahimova')) throw new Error('holat/ko‘rib chiqqan ko‘rinmadi: ' + t);
            return a.join(', ');
        });
        await b.step('Egalik: qayta tasdiqlash/rad etish to‘g‘ridan-to‘g‘ri (Livewire) → ta’sir yo‘q', async () => {
            const before = auditCount('ownership.verified', 'ownership', o1.id);
            const r = await wireCall('mountAction', 'approve', {}, { table: true, recordKey: String(o1.id) });
            await sleep(600);
            const r2 = await wireCall('mountAction', 'reject', {}, { table: true, recordKey: String(o1.id) });
            await sleep(600);
            if (own(T.V1, T.ownerA.phone).status !== 'active') throw new Error('holat o‘zgardi!');
            if (auditCount('ownership.verified', 'ownership', o1.id) !== before) throw new Error('audit ko‘paydi');
            return r + ' / ' + r2;
        });
        await b.step('Egasi: V1 "Tasdiqlangan" ko‘rinadi', async () => {
            await as(T.ownerA.phone);
            await b.goto('/garage/vehicles/' + veh(T.V1).pid);
            await b.waitText('Tasdiqlangan');
            if (await b.has('Texpasportni yuklash')) throw new Error('banner hali ko‘rinmoqda');
            await shot('32-owner-verified');
        });
    }

    if (o4.status === 'pending_verification') {
        await as(USERS.moderator);
        await b.step('Egalik: hujjatsiz tasdiqlash ogohlantirishi (V4, ko‘rish sahifasidan)', async () => {
            await b.goto('/admin/ownerships/' + o4.id);
            await b.waitText('Egalik da‘vosi');
            if (!(await b.has('Yuklanmagan'))) throw new Error('"Yuklanmagan" ko‘rinmadi');
            const hb = await headerButtons();
            if (hb.includes('Hujjat')) throw new Error('hujjat yo‘q bo‘lsa ham "Hujjat" tugmasi bor');
            await headerClick('Tasdiqlash');
            await waitModal('Hujjatsiz tasdiqlaysizmi?');
            const mt = await modalText();
            if (!mt.includes('texpasport suratini yuklamagan') || !mt.includes('Hujjatsiz tasdiqlash')) throw new Error(mt);
            await shot('33-approve-nodoc-modal');
            await modalClick('Bekor qilish');
            await waitNoModal();
            if (own(T.V4, T.ownerA.phone).status !== 'pending_verification') throw new Error('bekor qilishda holat o‘zgardi');
            await headerClick('Tasdiqlash');
            await waitModal('Hujjatsiz tasdiqlaysizmi?');
            await modalClick('Hujjatsiz tasdiqlash');
            await waitNotification('Egalik tasdiqlandi');
            if (own(T.V4, T.ownerA.phone).status !== 'active') throw new Error('holat active emas');
            const a = one(`select new_values->>'has_document' from audit_logs where action='ownership.verified' and entity_id=${o4.id} order by id desc limit 1`);
            if (a !== 'false') throw new Error('auditda has_document=' + a);
            await sleep(500);
            const hb2 = await headerButtons();
            if (hb2.includes('Tasdiqlash') || hb2.includes('Rad etish')) throw new Error('tugmalar qoldi: ' + hb2.join(', '));
            await shot('34-ownership-view-approved');
        });
    }

    if (o2.status === 'pending_verification') {
        await as(USERS.moderator);
        await b.goto('/admin/ownerships'); await waitTable(); await tableSearch(T.V2);
        await b.step('Egalik: rad etish — bo‘sh sabab xato beradi', async () => {
            await rowClick(T.V2, 'Rad etish');
            await waitModal('Egalik da‘vosini rad etish');
            await modalClick('Rad etish');
            await sleep(1200);
            const mt = await modalText();
            await shot('35-reject-empty');
            if (own(T.V2, T.ownerB.phone).status !== 'pending_verification') throw new Error('bo‘sh sabab bilan rad etildi!');
            // Brauzerning o‘z "required" tekshiruvi yuborishni to‘xtatadi (xabar DOM'da emas, native tooltip).
            const v = await b.eval(`(()=>{const t=(${MODAL}).querySelector('textarea');return {required:t.required,missing:t.validity.valueMissing,msg:t.validationMessage}})()`);
            if (!(await modalText()).includes('Egalik da‘vosini rad etish')) throw new Error('modal yopilib qoldi');
            if (!v.required || !v.missing) throw new Error('required ishlamadi: ' + J(v));
            return 'native required: ' + v.msg;
        });
        await b.step('Egalik: rad etish — juda qisqa sabab (3 belgi) xato beradi', async () => {
            await modalFill('Sabab', 'abc');
            await modalClick('Rad etish'); await sleep(1200);
            const mt = await modalText();
            if (own(T.V2, T.ownerB.phone).status !== 'pending_verification') throw new Error('qisqa sabab bilan rad etildi!');
            if (!/kamida|5/.test(mt)) throw new Error('min xabari yo‘q: ' + mt.replace(/\s+/g, ' '));
            return mt.replace(/\s+/g, ' ').slice(-120);
        });
        await b.step('Egalik: sabab bilan rad etish (V2)', async () => {
            await modalFill('Sabab', 'Texpasport taqdim etilmadi, VIN mos emas (sinov).');
            await modalClick('Rad etish');
            await waitNotification('Da‘vo rad etildi');
            const o = own(T.V2, T.ownerB.phone), v = veh(T.V2);
            if (o.status !== 'rejected' || !o.ended) throw new Error(J(o));
            if (v.status !== 'unclaimed') throw new Error('vehicle: ' + v.status);
            const reason = one(`select rejection_reason from ownerships where id=${o.id}`);
            if (!reason.includes('VIN mos emas')) throw new Error('sabab saqlanmadi');
        });
    }
    await b.step('Rad etilgan da‘vogar mashinaga kira olmaydi', async () => {
        await as(T.ownerB.phone);
        const st = await b.goto('/garage/vehicles/' + veh(T.V2).pid);
        const t = await b.text();
        await shot('36-rejected-claimant-vehicle');
        if (st !== 403) throw new Error(`status ${st}; matn: ${t.replace(/\s+/g, ' ').slice(0, 160)}`);
        await b.goto('/garage');
        // VIN faqat "Rad etilgan da'volar" kartasida bo‘lishi mumkin — mashinalar ro‘yxatida emas.
        const outside = await b.eval(`(()=>{const c=document.body.cloneNode(true);c.querySelector('#rejected-claims')?.remove();return c.innerText})()`);
        if (outside.includes(T.V2)) throw new Error('garajda (mashinalar ro‘yxatida) hali ko‘rinmoqda');
        return 'HTTP 403, garaj ro‘yxatida yo‘q';
    });
    await b.step('Rad etilgan da‘vogar rad sababini ko‘radi (modalda: "Foydalanuvchiga ko‘rsatiladi")', async () => {
        await as(T.ownerB.phone);
        await b.goto('/garage');
        const t = await b.text();
        await shot('37-rejected-claimant-garage');
        if (!/VIN mos emas|rad etil/i.test(t)) throw new Error('garajda rad etish/sabab haqida hech narsa yo‘q');
        const card = await b.eval(`document.querySelector('#rejected-claims')?.innerText||''`);
        for (const x of ['Rad etilgan da‘volar', T.V2, 'VIN mos emas', 'Qayta urinish']) if (!card.includes(x)) throw new Error('"Rad etilgan da‘volar" kartasida yo‘q: ' + x);
        const n = Number(one(`select count(*) from notifications where notifiable_id=${uid(T.ownerB.phone)} and data::text ilike '%ownership_rejected%' and data::text ilike '%VIN mos emas%' and data::text ilike '%"format":"filament"%'`));
        // Rad etish shu ishga tushirishda bo‘lgan bo‘lsa (idempotent: oldingi ishga tushirishlarda bo‘lishi mumkin).
        if (o2?.status === 'pending_verification' && !n) throw new Error('OwnershipRejected bildirishnomasi (sabab bilan) yo‘q');
        return 'karta' + (n ? ' + bildirishnoma' : ' (bildirishnoma: rad etish oldingi ishga tushirishda)');
    });
    // --- ikkinchi marta: V5 ni ko‘rish sahifasidan rad etish (rad sababi da'vogarga yetib borishini qayta tekshirish)
    await b.step('setup: V5 (da‘vogar B, ikkinchi rad etish uchun)', () => addVehicle(T.ownerB, T.V5, 'Hyundai', 'Tucson', 2021, 'Oq'));
    const o5 = own(T.V5, T.ownerB.phone);
    if (o5 && o5.status === 'pending_verification') {
        await as(USERS.superAdmin);
        await b.step('Egalik: super admin ko‘rish sahifasidan rad etadi (V5)', async () => {
            await b.goto('/admin/ownerships/' + o5.id); await b.waitText('Egalik da‘vosi');
            await headerClick('Rad etish'); await waitModal('Egalik da‘vosini rad etish');
            await modalFill('Sabab', 'Ikkinchi sinov: hujjat taqdim etilmadi.');
            await modalClick('Rad etish'); await waitNotification('Da‘vo rad etildi');
            await sleep(600);
            const t = await b.text();
            await shot('38-ownership-view-rejected');
            if (own(T.V5, T.ownerB.phone).status !== 'rejected') throw new Error('DB holati');
            for (const x of ['Rad etilgan', 'Ikkinchi sinov', 'Bekzod Karimov']) if (!t.includes(x)) throw new Error('ko‘rish sahifasida yo‘q: ' + x);
            const hb = await headerButtons(); if (hb.length) throw new Error('tugmalar qoldi: ' + hb.join(', '));
        });
    }
    await b.step('Rad etilgan da‘vogar (2-holat, V5): sabab hech qayerda ko‘rinmaydi — bildirishnoma ham yo‘q', async () => {
        await as(T.ownerB.phone);
        const st = await b.goto('/garage/vehicles/' + veh(T.V5).pid);
        const t1 = await b.text();
        await b.goto('/garage'); const t2 = await b.text();
        const n = one(`select count(*) from notifications where notifiable_id=${uid(T.ownerB.phone)} and (data::text ilike '%rad etil%' and data::text ilike '%egalik%')`);
        if (!/Ikkinchi sinov/.test(t1 + t2) && n === '0') throw new Error(`mashina sahifasi HTTP ${st} ("${t1.replace(/\s+/g, ' ').slice(0, 40)}"), garajda ham yo‘q, notifications=0`);
    });
    await b.step('Egaliklar: haqiqiy filtr oynasi (Holat = Rad etilgan) va ustunlarni yashirish menyusi', async () => {
        await as(USERS.moderator);
        await b.goto('/admin/ownerships'); await waitTable(); await sleep(500);
        const trig = await b.eval(`(()=>{const t=document.querySelector('.fi-ta-filters-dropdown .fi-dropdown-trigger')||[...document.querySelectorAll('.fi-ta-header-toolbar .fi-dropdown-trigger, .fi-ta-header .fi-dropdown-trigger')][0];if(!t)return false;t.dispatchEvent(new MouseEvent('mousedown',{bubbles:true,button:0}));return true})()`);
        if (!trig) throw new Error('filtr tugmasi topilmadi');
        await sleep(1200);
        const panel = `[...document.querySelectorAll('.fi-dropdown-panel')].filter(e=>e.offsetParent!==null)[0]`;
        const pt = await b.eval(`(${panel})?.innerText.replace(/\\s+/g,' ')||''`);
        await shot('39-ownerships-filter-panel');
        for (const x of ['Holat', 'Texpasport hujjati']) if (!pt.includes(x)) throw new Error('filtr panelida yo‘q: ' + x + ' — ' + pt.slice(0, 200));
        const en = pt.match(ENGLISH); if (en) throw new Error('inglizcha: ' + en.join(', ') + ' — ' + pt.slice(0, 200));
        const set = await b.eval(`(()=>{const sel=[...(${panel}).querySelectorAll('select')][0];if(!sel)return false;sel.value='rejected';sel.dispatchEvent(new Event('change',{bubbles:true}));sel.dispatchEvent(new Event('input',{bubbles:true}));return true})()`);
        if (!set) throw new Error('filtr select topilmadi');
        await sleep(500);
        await b.clickText("Filtrlarni qo‘llash", '.fi-dropdown-panel button');
        await sleep(2200);
        const r = await rows();
        if (!r.length || !r.every((x) => x.includes('Rad etilgan'))) throw new Error('filtr natijasi: ' + r.map((x) => x.slice(0, 60)).join(' || '));
        return `${r.length} qator; panel: ${pt.slice(0, 120)}`;
    });
    await b.step('Moderator dalil faylini ocha oladi (admin tashrif sahifasidagi havola)', async () => {
        const ev = one(`select e.public_id||'|'||sv.public_id from service_evidence e join service_visits sv on sv.id=e.service_visit_id where sv.status='confirmed' order by e.id limit 1`);
        if (!ev) return 'tasdiqlangan tashrifda dalil yo‘q';
        const [epid, vpid] = ev.split('|');
        await as(USERS.moderator);
        await b.goto('/admin/service-visits/' + vpid); await b.waitText('Dalillar');
        const href = await b.eval(`[...document.querySelectorAll('a')].map(a=>a.getAttribute('href')||'').filter(h=>h.includes('/evidence/'))[0]||''`);
        if (!href.includes(epid)) throw new Error('dalil havolasi yo‘q: ' + href);
        const f = await b.eval(`fetch(${J('/evidence/' + epid)},{credentials:'same-origin'}).then(r=>({status:r.status,type:r.headers.get('content-type')||''}))`);
        if (f.status !== 200) throw new Error(J(f));
        await as(T.ownerB.phone);
        const g = await b.eval(`fetch(${J('/evidence/' + epid)},{credentials:'same-origin'}).then(r=>({status:r.status}))`);
        if (g.status !== 403) throw new Error('begona foydalanuvchi dalilni ochdi: ' + g.status);
        return J(f);
    });
    await b.step('Egaliklar: demo BYD da‘vosi joyida (tegilmagan)', async () => {
        const s = one(`select o.status from ownerships o join vehicles v on v.id=o.vehicle_id where v.vin='LGXCE4CB3R0123457' and o.ended_at is null`);
        if (s !== 'pending_verification') throw new Error('BYD holati: ' + s);
    });
}

// ============================================================ 4. USTAXONA HOLATI + 5. NIZO
const uxNotes = [];
function ux(name, cond, detail = '') { if (cond) console.log(`OK   [UX] ${name}`); else { uxNotes.push(`${name} — ${detail}`); console.log(`UX   ${name} — ${detail}`); } }
const visibleButtons = (scope = 'main') => b.eval(`[...document.querySelectorAll(${J(scope + ' button, ' + scope + ' a')})].filter(e=>e.offsetParent!==null).map(e=>e.innerText.trim()).filter(Boolean)`);
/** Modal ochilgan bo‘lsa — asosiy (submit) tugmasini bosadi. */
async function confirmModal() {
    try { await b.waitFor(`!!(${MODAL})`, 3000, 'modal'); } catch { return false; }
    await sleep(300);
    await b.eval(`(()=>{const m=${MODAL};const el=m.querySelector('.fi-modal-footer button[type=submit]')||m.querySelector('.fi-modal-footer button');el.click();return true})()`);
    await sleep(900);
    return true;
}
const wsStatus = () => wsRow()?.status;
const disputesOf = (vin) => sql(`select d.id||'|'||d.public_id||'|'||d.status||'|'||sv.id||'|'||sv.public_id||'|'||sv.status from disputes d join service_visits sv on sv.id=d.service_visit_id join vehicles v on v.id=sv.vehicle_id where v.vin='${vin}' order by d.id`).split('\n').filter(Boolean).map((r) => { const [id, pid, status, visitId, visitPid, visitStatus] = r.split('|'); return { id, pid, status, visitId, visitPid, visitStatus }; });
const visitsOf = (vin) => sql(`select sv.id||'|'||sv.public_id||'|'||sv.status||'|'||sv.odometer_km from service_visits sv join vehicles v on v.id=sv.vehicle_id where v.vin='${vin}' order by sv.id`).split('\n').filter(Boolean).map((r) => { const [id, pid, status, km] = r.split('|'); return { id, pid, status, km }; });

/** Super admin: ustaxona ko‘rish sahifasidan holatni o‘zgartiradi. */
async function setWorkshopStatus(label, expected) {
    const w = wsRow();
    await as(USERS.superAdmin);
    await b.goto('/admin/workshops/' + w.pid);
    await b.waitText('Statistika');
    await headerClick('Holatni o‘zgartirish');
    await waitModal('Ustaxona holatini o‘zgartirish');
    const opts = await pickSelect('Yangi holat', label, `(${MODAL})`);
    await modalClick('Saqlash');
    await waitNotification('Holat yangilandi');
    await sleep(600);
    if (wsStatus() !== expected) throw new Error(`DB holati ${wsStatus()}, kutilgan ${expected}`);
    return 'variantlar: ' + opts.join(', ');
}

if (on('workshop') || on('dispute')) {
    const w0 = wsRow();
    // --- moderator ustaxona holatini o‘zgartira olmaydi
    await as(USERS.moderator);
    await b.goto('/admin/workshops'); await waitTable(); await tableSearch(T.workshop.stir);
    await b.step('Moderator: ustaxona qatorida Tasdiqlash / Holatni o‘zgartirish yo‘q', async () => {
        const a = await rowActions(T.workshop.name);
        if (!a) throw new Error('qator topilmadi');
        if (a.some((x) => /Tasdiqlash|Holatni/.test(x))) throw new Error(a.join(', '));
        const btnCount = await b.eval(`[...document.querySelectorAll('table tbody tr')].filter(r=>r.innerText.includes(${J(T.workshop.name)}))[0].querySelectorAll('td:last-child button').length`);
        if (btnCount > 0) throw new Error('amal tugmalari soni: ' + btnCount);
        return a.join(', ');
    });
    await shot('41-moderator-workshops');
    await b.step('Moderator: to‘g‘ridan-to‘g‘ri (Livewire) verify/setStatus → ta’sir yo‘q', async () => {
        const st = wsStatus();
        const r1 = await wireCall('mountAction', 'verify', {}, { table: true, recordKey: String(w0.id) });
        await wireCall('callMountedAction');
        const r2 = await wireCall('mountAction', 'setStatus', {}, { table: true, recordKey: String(w0.id) });
        await wireSet('mountedActions.0.data.status', 'blocked');
        await wireCall('callMountedAction');
        await sleep(500);
        if (wsStatus() !== st) throw new Error(`holat o‘zgardi: ${st} → ${wsStatus()}`);
        await b.goto('/admin/workshops/' + w0.pid); await b.waitText('Statistika');
        const hb = await headerButtons();
        if (hb.length) throw new Error('ko‘rish sahifasida tugmalar: ' + hb.join(', '));
        const r3 = await wireCall('mountAction', 'setStatus');
        await wireCall('callMountedAction');
        if (wsStatus() !== st) throw new Error('holat o‘zgardi (view)');
        return [r1, r2, r3].join(' | ');
    });

    // --- super admin tasdiqlaydi
    if (wsStatus() === 'pending') {
        await as(USERS.superAdmin);
        await b.step('Super admin: menyuda "Ustaxonalar" yonida kutayotganlar badge’i', async () => {
            await b.goto('/admin');
            const n = (await navItems()).find((x) => x.startsWith('Ustaxonalar'));
            const pending = one(`select count(*) from workshops where status='pending'`);
            if (!n.includes(pending)) throw new Error(`menyu "${n}", DB ${pending}`);
            return n;
        });
        await b.step('Super admin: pending ustaxonani tasdiqlash (jadvaldan)', async () => {
            await b.goto('/admin/workshops'); await waitTable(); await tableSearch(T.workshop.stir);
            await sleep(500);
            if (!(await rows()).join(' ').includes('Tasdiq kutilmoqda')) throw new Error('holat badge yo‘q');
            // ActionGroup (uch nuqta) ni ochamiz
            const opened = await b.eval(`(()=>{const r=[...document.querySelectorAll('table tbody tr')].filter(r=>r.innerText.includes(${J(T.workshop.name)}))[0];const t=r.querySelector('.fi-dropdown-trigger');if(!t)return false;t.scrollIntoView({block:'center',inline:'center'});t.dispatchEvent(new MouseEvent('mousedown',{bubbles:true,button:0}));return true})()`);
            if (!opened) throw new Error('amallar guruhi tugmasi topilmadi');
            await sleep(700);
            await shot('42-workshop-row-actions');
            const items = await b.eval(`[...document.querySelectorAll('.fi-dropdown-panel')].filter(e=>e.offsetParent!==null).map(e=>e.innerText.replace(/\\s+/g,' ').trim())`);
            await b.clickText('Tasdiqlash', '.fi-dropdown-list-item');
            await waitModal('Ustaxonani tasdiqlash');
            await shot('43-workshop-verify-modal');
            await modalClick('Tasdiqlash');
            await waitNotification('Ustaxona tasdiqlandi');
            await sleep(500);
            if (wsStatus() !== 'verified') throw new Error('DB: ' + wsStatus());
            const by = one(`select verified_by||'|'||(verified_at is not null) from workshops where id=${w0.id}`);
            if (!by.startsWith(SUP_ID + '|')) throw new Error('verified_by: ' + by);
            return 'menyu: ' + items.join(' / ');
        });
        await b.step('Ustaxona admini "tasdiqlandi" bildirishnomasini oladi (FR-11)', async () => {
            const n = one(`select count(*) from notifications where notifiable_id=${uid(T.usta.phone)} and type like '%WorkshopVerified%'`);
            if (n === '0') throw new Error('notifications jadvalida yo‘q');
            await as(T.usta.phone);
            await b.goto('/workshop/' + w0.slug); await sleep(1500);
            const badge = await b.eval(`document.querySelector('.fi-topbar-database-notifications-btn .fi-badge, .fi-topbar .fi-badge')?.innerText||''`);
            await b.eval(`(document.querySelector('.fi-topbar-database-notifications-btn')||[...document.querySelectorAll('.fi-topbar button')].filter(b=>/ildirishnoma/i.test(b.getAttribute('aria-label')||b.title||''))[0])?.click()`);
            await sleep(1500);
            await shot('44-usta-notification');
            const t = await b.text();
            if (!/tasdiqlandi/i.test(t)) throw new Error('bildirishnoma panelida ko‘rinmadi');
            await b.eval(`[...document.querySelectorAll('.fi-modal-close-btn')].filter(e=>e.offsetParent!==null).pop()?.click()`); await sleep(500);
            return `DB ${n} ta, badge "${badge}"`;
        });
    }
}

// --- nizo uchun ma'lumot: egasiz mashina, 2 ta tasdiqlangan tashrif, claim, 2 ta e'tiroz, bitta javob
if (on('dispute')) {
    const w = wsRow();
    async function createVisit(km, desc) {
        await b.goto(`/workshop/${w.slug}/visits/create?vehicle=${veh(T.V3).pid}`);
        await b.waitText('Probeg');
        await fillLabel('Probeg', km);
        await sleep(300);
        let bt = await visibleButtons('main');
        const next = bt.find((x) => /^(Keyingi|Next|Oldinga|Davom)/i.test(x));
        if (!next) throw new Error('"Keyingi" tugmasi yo‘q: ' + bt.join(', '));
        await b.clickText(next, 'main button'); await sleep(1500);
        await pickSelect('Kategoriya', 'Motor moyi');
        await pickSelect('Harakat', 'Almashtirildi');
        await fillLabel('Tavsif', desc);
        await sleep(300);
        await b.clickText(next, 'main button'); await sleep(1500);
        bt = await visibleButtons('main');
        const submit = bt.find((x) => /^(Yaratish|Saqlash|Create)/i.test(x));
        if (!submit) throw new Error('yakuniy tugma yo‘q: ' + bt.join(', '));
        await b.clickText(submit, 'main button');
        await b.waitFor(`/\\/visits\\/[0-9A-Z]{26}$/.test(location.pathname)`, 20000, 'tashrif ko‘rish sahifasi');
        await sleep(1000);
        await headerClick('Tasdiqqa yuborish'); await confirmModal();
        await b.waitFor(`[...document.querySelectorAll('.fi-header button')].some(e=>e.innerText.trim()==='Tasdiqlash')`, 12000, '"Tasdiqlash" tugmasi');
        await headerClick('Tasdiqlash'); await confirmModal();
        await waitNotification('Tashrif tasdiqlandi');
        await sleep(600);
    }
    await b.step('nizo-setup: usta egasiz pasport (V3) yaratadi', async () => {
        if (veh(T.V3)) return 'mavjud';
        await as(T.usta.phone);
        await b.goto(`/workshop/${w.slug}/find-vehicle?q=${T.V3}`);
        await b.waitText('Mashina topilmadi');
        await b.clickText('Yangi pasport yaratish', 'button');
        await waitModal('Yangi avtomobil pasporti');
        await modalFill('Marka', 'Chevrolet'); await modalFill('Model', 'Tracker'); await modalFill('Yil', '2023'); await modalFill('Rang', 'Ko‘k');
        await modalClick('Yaratish');
        await waitNotification('Pasport yaratildi');
        const v = veh(T.V3);
        if (!v || v.status !== 'unclaimed') throw new Error(J(v));
    });
    await b.step('nizo-setup: 2 ta tashrif yaratish → yuborish → tasdiqlash (admin = usta)', async () => {
        const have = visitsOf(T.V3).length;
        if (have >= 2) return 'mavjud';
        await as(T.usta.phone);
        if (have < 1) await createVisit(41000, 'Motor moyi va filtri almashtirildi (sinov 1)');
        await shot('45-workshop-visit-confirmed');
        await createVisit(42500, 'Motor moyi almashtirildi (sinov 2)');
        const vs = visitsOf(T.V3);
        if (vs.length !== 2 || vs.some((x) => x.status !== 'confirmed')) throw new Error(J(vs));
        const self = one(`select bool_and(self_confirmed) from service_visits where id in (${vs.map((x) => x.id).join(',')})`);
        if (self !== 't' && self !== 'true') throw new Error('self_confirmed=' + self);
        return 'self_confirmed=true';
    });
    await b.step('nizo-setup: B foydalanuvchi V3 ni claim qiladi', async () => {
        if (own(T.V3, T.ownerB.phone)) return 'mavjud';
        await as(T.ownerB.phone);
        await b.goto('/garage/vehicles/create');
        await fillLabel('VIN kodi', T.V3); await fillLabel('Marka', 'Chevrolet'); await fillLabel('Model', 'Tracker'); await fillLabel('Ishlab chiqarilgan yil', 2023); await fillLabel('Rang', 'Ko‘k');
        await b.clickText('Garajga qo‘shish', 'button');
        await b.waitText('Bu mashinaning tarixi bor');
        await b.clickText('O‘zimga biriktirish', 'button');
        await b.waitFor(`/^\\/garage\\/vehicles\\/[0-9A-Z]{26}$/.test(location.pathname)`, 20000, 'mashina sahifasi');
        if (own(T.V3, T.ownerB.phone)?.status !== 'pending_verification') throw new Error('egalik yaratilmadi');
    });
    await b.step('nizo-setup: ega ikkala tashrifga e’tiroz bildiradi', async () => {
        if (disputesOf(T.V3).length >= 2) return 'mavjud';
        await as(T.ownerB.phone);
        for (let i = disputesOf(T.V3).length; i < 2; i++) {
            await b.goto('/garage/vehicles/' + veh(T.V3).pid);
            await b.waitText('Motor moyi');
            await sleep(1500);
            const find = `[...document.querySelectorAll('button')].filter(e=>e.offsetParent!==null&&/tiroz bildirish/.test(e.innerText))`;
            if (!(await b.eval(`${find}.length`))) { await b.eval(`[...document.querySelectorAll('main [aria-expanded="false"]')].forEach(e=>e.click())`); await sleep(1200); }
            if (!(await b.eval(`${find}.length`))) throw new Error('"E‘tiroz bildirish" tugmasi yo‘q');
            await b.eval(`${find}[0].click()`); await sleep(800);
            await b.fill('#dispute-reason', `Bu sanada mashina ustaxonada bo‘lmagan (sinov e’tirozi ${i + 1}).`);
            if (i === 0) await shot('46-garage-dispute-sheet');
            await b.clickText('tirozni yuborish', 'button');
            await b.waitFor(`!document.querySelector('#dispute-reason')||document.querySelector('#dispute-reason').offsetParent===null`, 12000, 'e’tiroz yuborildi');
            await sleep(800);
        }
        const d = disputesOf(T.V3);
        if (d.length !== 2 || d.some((x) => x.visitStatus !== 'disputed' && x.status === 'open')) throw new Error(J(d));
    });
    await b.step('nizo-setup: ustaxona birinchi nizoga javob yozadi', async () => {
        const d = disputesOf(T.V3);
        if (d[0].status !== 'open') return 'mavjud: ' + d[0].status;
        await as(T.usta.phone);
        await b.goto(`/workshop/${w.slug}/disputes/${d[0].pid}`);
        await b.waitText('Javob yozish');
        await headerClick('Javob yozish');
        await b.waitFor(`!!(${MODAL})`, 8000, 'javob modali');
        await modalFill('Javob', 'Mashina shu kuni ustaxonada bo‘lgan, buyurtma varaqasi mavjud (sinov).');
        await b.eval(`(${MODAL}).querySelector('.fi-modal-footer button[type=submit]').click()`);
        await waitNotification('Javob yuborildi');
        if (disputesOf(T.V3)[0].status !== 'workshop_responded') throw new Error(disputesOf(T.V3)[0].status);
    });

    // --- moderator hal qiladi
    await as(USERS.moderator);
    await b.step('Nizolar: ro‘yxatda ikkala nizo va holatlari', async () => {
        await b.goto('/admin/disputes'); await waitTable(); await tableSearch(T.V3); await sleep(500);
        const r = await rows();
        if (r.length !== 2) throw new Error('qatorlar: ' + r.length);
        await shot('50-disputes-list');
        return r.map((x) => x.slice(0, 110)).join(' || ');
    });
    await b.step('Demo nizo: ko‘rish sahifasi va "Hal qilish" modali (yuborilmaydi)', async () => {
        const demo = one(`select d.public_id from disputes d join service_visits sv on sv.id=d.service_visit_id join vehicles v on v.id=sv.vehicle_id where v.vin='XWBJA69V9KA123456' and d.status in ('open','workshop_responded') limit 1`);
        if (!demo) return 'demo nizo allaqachon hal qilingan (boshqa sinov)';
        await b.goto('/admin/disputes/' + demo); await b.waitText('Tomonlar fikri');
        const p = await b.health(); const en = await english(); if (en.length) p.push('inglizcha: ' + en.join(', '));
        await headerClick('Hal qilish'); await waitModal('Nizoni hal qilish');
        const mt = await modalText();
        for (const x of ['E‘tiroz asosli', 'E‘tiroz rad etildi', 'Izoh (asoslash)', 'Qarorni saqlash', 'Bekor qilish']) if (!mt.includes(x)) p.push('modalda yo‘q: ' + x);
        await shot('51-demo-dispute-resolve-modal');
        await modalClick('Bekor qilish'); await waitNoModal();
        const st = one(`select status from disputes where public_id='${demo}'`);
        if (!['open', 'workshop_responded'].includes(st)) p.push('demo nizo holati o‘zgardi: ' + st);
        if (p.length) throw new Error(p.join('; '));
    });

    const before = visitsOf(T.V3).length;
    let d = disputesOf(T.V3);
    if (['open', 'workshop_responded'].includes(d[0].status)) {
        await b.goto('/admin/disputes'); await waitTable(); await tableSearch(T.V3); await sleep(500);
        await b.step('Nizo: qarorsiz / izohsiz yuborib bo‘lmaydi', async () => {
            await rowClick('Ustaxona javob berdi', 'Hal qilish');
            await waitModal('Nizoni hal qilish');
            await modalClick('Qarorni saqlash'); await sleep(1200);
            if (disputesOf(T.V3)[0].status !== 'workshop_responded') throw new Error('qarorsiz saqlandi!');
            await modalClick('E‘tiroz rad etildi');
            await modalFill('Izoh', 'abc');
            await modalClick('Qarorni saqlash'); await sleep(1200);
            const mt = await modalText();
            await shot('52-resolve-validation');
            if (disputesOf(T.V3)[0].status !== 'workshop_responded') throw new Error('3 belgili izoh bilan saqlandi!');
            if (!/kamida/.test(mt)) throw new Error('min xabari yo‘q: ' + mt.replace(/\s+/g, ' ').slice(-200));
            return mt.replace(/\s+/g, ' ').slice(-150);
        });
        await b.step('Nizo 1: "E‘tiroz rad etildi" (jadvaldan)', async () => {
            await modalFill('Izoh', 'Ustaxona buyurtma varaqasini taqdim etdi, yozuv to‘g‘ri (sinov).');
            await modalClick('Qarorni saqlash');
            await waitNotification('Nizo hal qilindi');
            const x = disputesOf(T.V3)[0];
            if (x.status !== 'rejected') throw new Error('nizo: ' + x.status);
            if (x.visitStatus !== 'confirmed') throw new Error('tashrif: ' + x.visitStatus);
            const by = one(`select resolved_by_user_id from disputes where id=${x.id}`);
            if (by !== MOD_ID) throw new Error('resolved_by=' + by);
        });
    }
    d = disputesOf(T.V3);
    if (d[1].status === 'open') {
        await b.step('Nizo 2: "E‘tiroz asosli" (ko‘rish sahifasidan, ustaxona javobisiz)', async () => {
            await b.goto('/admin/disputes/' + d[1].pid); await b.waitText('Tomonlar fikri');
            if (!(await b.has('Ustaxona hali javob bermagan'))) throw new Error('javobsiz holat matni yo‘q');
            await headerClick('Hal qilish'); await waitModal('Nizoni hal qilish');
            await modalClick('E‘tiroz asosli');
            await modalFill('Izoh', 'Ustaxona javob bermadi, e’tiroz asosli deb topildi (sinov).');
            await modalClick('Qarorni saqlash');
            await waitNotification('Nizo hal qilindi');
            const x = disputesOf(T.V3)[1];
            if (x.status !== 'upheld') throw new Error('nizo: ' + x.status);
            if (x.visitStatus !== 'confirmed') throw new Error('tashrif: ' + x.visitStatus);
            await sleep(600);
            const hb = await headerButtons();
            if (hb.includes('Hal qilish')) throw new Error('"Hal qilish" qoldi');
            await shot('53-dispute-upheld-view');
        });
    }
    d = disputesOf(T.V3);
    await b.step('Nizo: yozuv O‘CHMAYDI, holati "tasdiqlangan"ga qaytadi', async () => {
        const vs = visitsOf(T.V3);
        if (vs.length !== before || vs.length !== 2) throw new Error('tashriflar soni: ' + vs.length);
        if (vs.some((x) => x.status !== 'confirmed')) throw new Error(J(vs));
        if (one(`select count(*) from disputes where id in (${d.map((x) => x.id).join(',')})`) !== '2') throw new Error('nizo yozuvi yo‘qoldi');
    });
    await b.step('Nizo: hal qilingandan keyin qayta hal qilish (Livewire) → ta’sir yo‘q', async () => {
        await b.goto('/admin/disputes/' + d[0].pid); await b.waitText('Tomonlar fikri');
        const n = auditCount('dispute.resolved', 'dispute', d[0].id);
        const r = await wireCall('mountAction', 'resolve');
        await wireCall('callMountedAction');
        if (auditCount('dispute.resolved', 'dispute', d[0].id) !== n || disputesOf(T.V3)[0].status !== 'rejected') throw new Error('qayta hal qilindi!');
        return r;
    });
    for (const [i, flag, level] of [[0, 'Nizo rad etilgan', null], [1, 'Nizo qanoatlantirilgan', null]]) {
        await b.step(`Tashrif ${i + 1} (admin ko‘rish): belgi "${flag}"`, async () => {
            await b.goto('/admin/service-visits/' + d[i].visitPid); await b.waitText('Ishonch');
            const t = await b.text();
            await shot(`54-visit-after-dispute-${i + 1}`);
            if (!t.includes('Tasdiqlangan')) throw new Error('holat "Tasdiqlangan" emas');
            if (!t.includes(flag)) throw new Error('belgi yo‘q; omillar: ' + (t.match(/Omillar[\s\S]{0,200}/) || [''])[0].replace(/\s+/g, ' '));
            const hb = await headerButtons(); if (hb.length) throw new Error('tugmalar: ' + hb.join(', '));
        });
    }
    await b.step('Nizo hal qilindi: ega va ustaxona adminiga bildirishnoma (FR-11)', async () => {
        const a = one(`select count(*) from notifications where notifiable_id=${uid(T.ownerB.phone)} and type like '%DisputeResolved%'`);
        const u = one(`select count(*) from notifications where notifiable_id=${uid(T.usta.phone)} and type like '%DisputeResolved%'`);
        if (a !== '2' || u !== '2') throw new Error(`ega ${a}, ustaxona ${u} (kutilgan 2/2)`);
    });
    await b.step('Ega kabineti: ikkala yozuv ko‘rinadi, nizo natijasi belgisi bilan', async () => {
        await as(T.ownerB.phone);
        await b.goto('/garage/vehicles/' + veh(T.V3).pid); await b.waitText('Motor moyi'); await sleep(1200);
        const t = await b.text();
        await shot('55-owner-after-dispute');
        if (!t.includes('41') || !t.includes('42')) throw new Error('tashriflar ko‘rinmadi');
        return (t.match(/(nizo|e.tiroz)[^\n]{0,60}/gi) || []).slice(0, 4).join(' | ');
    });
}

if (on('workshop')) {
    const w = wsRow();
    const NEWVIN = vinFix('XWBTA69V0PA900099');
    let passportNote = '';
    async function ustaCan(shotName = null, tryCreate = false) {
        await as(T.usta.phone);
        const st = await b.goto(`/workshop/${w.slug}/visits/create`);
        const createStatus = st;
        await b.goto(`/workshop/${w.slug}/find-vehicle?q=${NEWVIN}`); await b.waitText('Mashina topilmadi'); await sleep(800);
        const passportBtnDisabled = await b.eval(`[...document.querySelectorAll('main button')].filter(e=>e.innerText.includes('Yangi pasport yaratish')).map(e=>e.disabled)[0]`);
        const canNewPassport = passportBtnDisabled === false;
        if (shotName) await shot(shotName);
        let passportCreated = null;
        if (canNewPassport && tryCreate) {
            await b.clickText('Yangi pasport yaratish', 'button');
            let opened = true;
            try { await waitModal('Yangi avtomobil pasporti'); } catch { opened = false; }
            if (opened) {
                await modalFill('Marka', 'Chevrolet'); await modalFill('Model', 'Onix'); await modalFill('Yil', '2024'); await modalFill('Rang', 'Oq');
                await modalClick('Yaratish'); await sleep(2500);
                await shot(shotName + '-after-submit');
                passportNote = (await notifications()).join(' | ');
            } else passportNote = 'modal ochilmadi';
            passportCreated = !!veh(NEWVIN);
        }
        await b.goto(`/workshop/${w.slug}/visits`); await sleep(1800);
        const hb = await headerButtons();
        const t = await b.text();
        return { createStatus, canNewPassport, passportBtnDisabled, passportCreated, passportNote, listButtons: hb.filter((x) => /Yangi|Yaratish|tashrif/i.test(x)), warn: /to‘xtatilgan|to‘xtatilgan|bloklangan/i.test(t), text: t };
    }
    if (wsStatus() === 'verified') {
        await b.step('verified: ustaxona tashrif yarata oladi (nazorat)', async () => {
            const r = await ustaCan();
            if (r.createStatus !== 200 || !r.canNewPassport) throw new Error(J({ ...r, text: undefined }));
        });
        await b.step('Super admin: verified → To‘xtatilgan', () => setWorkshopStatus('To‘xtatilgan', 'suspended'));
    }
    if (wsStatus() === 'suspended') {
        await b.step('suspended: ustaxona yangi tashrif / pasport yarata olmaydi', async () => {
            const r = await ustaCan('60-usta-suspended-find', true);
            const p = [];
            if (r.createStatus === 200) p.push('/visits/create ochildi (200)');
            if (r.canNewPassport) p.push(`"Yangi pasport yaratish" faol (bosilganda pasport yaratildi: ${r.passportCreated}; xabar: ${r.passportNote})`);
            ux('suspended: "Yangi pasport yaratish" tugmasi umuman ko‘rinmaydi yoki sababi yozilgan', r.passportBtnDisabled === undefined, 'tugma o‘chirilgan (disabled) holda, izohsiz ko‘rinadi');
            if (r.listButtons.length) p.push('ro‘yxatda tugma: ' + r.listButtons.join(', '));
            if (p.length) throw new Error(p.join('; '));
            return `create HTTP ${r.createStatus}`;
        });
        await as(T.usta.phone);
        await b.goto(`/workshop/${w.slug}`); await sleep(1500);
        await shot('61-usta-suspended-dashboard');
        ux('suspended: ustaxona panelida holat haqida ogohlantirish bor', /to‘xtatilgan|to‘xtatilgan|vaqtincha/i.test(await b.text()), 'dashboardda "to‘xtatilgan" haqida hech narsa yo‘q');
        await b.step('suspended: eski yozuvlar admin panelda ko‘rinadi', async () => {
            await as(USERS.moderator);
            const vs = visitsOf(T.V3);
            if (!vs.length) return 'tashrif yo‘q (nizo bosqichi o‘tkazilmagan)';
            const st = await b.goto('/admin/service-visits/' + vs[0].pid); await b.waitText('Ishonch');
            if (st !== 200) throw new Error('HTTP ' + st);
            if (!(await b.has('To‘xtatilgan'))) throw new Error('ustaxona holati ko‘rinmadi');
        });
        await b.step('Super admin: To‘xtatilgan → Bloklangan', () => setWorkshopStatus('Bloklangan', 'blocked'));
    }
    if (wsStatus() === 'blocked') {
        await b.step('blocked: ustaxona yangi tashrif yarata olmaydi', async () => {
            const r = await ustaCan('64-usta-blocked-find', true);
            if (r.createStatus === 200 || r.passportCreated) throw new Error(J({ ...r, text: undefined }));
            return `create HTTP ${r.createStatus}; "Yangi pasport yaratish" ko‘rinadi: ${r.canNewPassport}; yaratildi: ${r.passportCreated}; xabar: ${r.passportNote}`;
        });
        await b.step('blocked: eski yozuvda "Ustaxona bloklangan" ogohlantirishi va past ishonch (admin)', async () => {
            await as(USERS.moderator);
            const vs = visitsOf(T.V3);
            if (!vs.length) return 'tashrif yo‘q';
            await b.goto('/admin/service-visits/' + vs[0].pid); await b.waitText('Ishonch');
            const t = await b.text();
            await shot('62-visit-blocked-workshop');
            if (!t.includes('Ustaxona bloklangan')) throw new Error('belgi yo‘q');
            if (!t.includes('Past ishonch')) throw new Error('ishonch darajasi past emas');
        });
        await b.step('blocked: ega kabinetida ham ogohlantirish (FR-4.3)', async () => {
            if (!own(T.V3, T.ownerB.phone)) return 'egalik yo‘q';
            await as(T.ownerB.phone);
            await b.goto('/garage/vehicles/' + veh(T.V3).pid); await b.waitText('Motor moyi'); await sleep(1500);
            await b.eval(`[...document.querySelectorAll('main [aria-expanded="false"]')].forEach(e=>e.click())`); await sleep(1000);
            const t = await b.text();
            await shot('63-owner-blocked-workshop');
            if (!/bloklangan/i.test(t)) throw new Error('"bloklangan" so‘zi yo‘q');
        });
        await b.step('Super admin: Bloklangan → Tasdiqlangan (qaytarish)', async () => {
            const r = await setWorkshopStatus('Tasdiqlangan', 'verified');
            if (r.includes('Bloklangan')) throw new Error('joriy holat variantlar ichida: ' + r);
            return r;
        });
    }
    await b.step('verified (qaytgach): ustaxona yana tashrif yarata oladi', async () => {
        if (wsStatus() !== 'verified') throw new Error('holat: ' + wsStatus());
        const r = await ustaCan();
        if (r.createStatus !== 200 || !r.canNewPassport) throw new Error(J({ ...r, text: undefined }));
    });
    await b.step('Audit: ustaxona holati o‘zgarishlari yozilgan (eski → yangi)', async () => {
        const r = sql(`select (old_values->>'status')||'>'||(new_values->>'status')||'@'||actor_user_id from audit_logs where action='workshop.status_changed' and entity_id=${w.id} order by id`).split('\n');
        const want = ['pending>verified', 'verified>suspended', 'suspended>blocked', 'blocked>verified'];
        for (const x of want) if (!r.some((y) => y === `${x}@${SUP_ID}`)) throw new Error(`yo‘q: ${x}; bor: ${r.join(', ')}`);
        return r.join(', ');
    });
}

// ============================================================ 6. O‘ZGARMASLIK
if (on('immutable')) {
    const demoVisit = one(`select sv.id||'|'||sv.public_id from service_visits sv join vehicles v on v.id=sv.vehicle_id where v.vin='XWBJA69V9KA123456' and sv.status='confirmed' order by sv.id limit 1`).split('|');
    const lastAudit = one('select max(id) from audit_logs');
    const anyVehicle = one(`select public_id from vehicles where vin='XWBJA69V9KA123456'`);
    const anyUser = one(`select public_id from users where phone='${USERS.owner}'`);
    const anyWorkshop = one(`select public_id from workshops where slug='turbo-servis'`);
    const anyOwnership = one(`select id from ownerships order by id limit 1`);
    const anyDispute = one(`select public_id from disputes order by id limit 1`);
    // Faqat shu tashrif va shu paytgacha bo‘lgan audit yozuvlari (boshqa sinovlar parallel ishlashi mumkin).
    const snapshot = () => one(`select md5(t::text) from service_visits t where id=${demoVisit[0]}`) + '/' + one(`select md5(coalesce(string_agg(t::text,'|' order by id),'')) from service_items t where service_visit_id=${demoVisit[0]}`) + '/' + one(`select count(*) from service_evidence where service_visit_id=${demoVisit[0]}`) + '/' + one(`select count(*)||':'||md5(string_agg(hash,'' order by id)) from audit_logs where id<=${lastAudit}`);

    for (const [role, phone] of [['super admin', USERS.superAdmin], ['moderator', USERS.moderator]]) {
        await as(phone);
        await b.step(`[${role}] tahrirlash/yaratish URL’lari yo‘q (404/403)`, async () => {
            const urls = [
                `/admin/service-visits/${demoVisit[1]}/edit`, '/admin/service-visits/create', `/admin/audit-logs/${lastAudit}/edit`, '/admin/audit-logs/create',
                `/admin/vehicles/${anyVehicle}/edit`, '/admin/vehicles/create', `/admin/users/${anyUser}/edit`, '/admin/users/create',
                `/admin/workshops/${anyWorkshop}/edit`, '/admin/workshops/create', `/admin/ownerships/${anyOwnership}/edit`, '/admin/ownerships/create', `/admin/disputes/${anyDispute}/edit`, '/admin/disputes/create',
            ];
            const bad = [];
            for (const u of urls) { const st = await b.goto(u); if (![404, 403].includes(st)) bad.push(`${u} → ${st}`); }
            if (bad.length) throw new Error(bad.join('; '));
            return urls.length + ' ta URL';
        });
        await b.step(`[${role}] tasdiqlangan tashrif: Edit/Delete tugmasi yo‘q, to‘g‘ridan-to‘g‘ri chaqiruv ta’sirsiz`, async () => {
            const snap = snapshot();
            await b.goto('/admin/service-visits/' + demoVisit[1]); await b.waitText('Ishonch');
            const hb = await headerButtons();
            if (hb.length) throw new Error('tugmalar: ' + hb.join(', '));
            const res = [];
            for (const a of ['edit', 'delete', 'forceDelete', 'replicate']) { res.push(a + ':' + await wireCall('mountAction', a)); await wireCall('callMountedAction'); }
            await b.goto('/admin/service-visits'); await waitTable();
            for (const a of ['edit', 'delete']) { await wireCall('mountAction', a, {}, { table: true, recordKey: demoVisit[0] }); await wireCall('callMountedAction'); }
            for (const a of ['delete', 'forceDelete']) { await wireCall('mountAction', a, {}, { table: true, bulk: true, selectedRecords: [demoVisit[0]] }); await wireCall('callMountedAction'); }
            await wireSet('selectedTableRecords', [demoVisit[0]]); await wireCall('mountTableBulkAction', 'delete'); await wireCall('callMountedAction');
            await sleep(500);
            if (snapshot() !== snap) throw new Error('MA’LUMOT O‘ZGARDI!');
            return res.join(' | ').slice(0, 300);
        });
        await b.step(`[${role}] HTTP PUT/PATCH/DELETE to‘g‘ridan-to‘g‘ri → rad etiladi`, async () => {
            const snap = snapshot();
            await b.goto('/admin/service-visits/' + demoVisit[1]); await b.waitText('Ishonch');
            const token = await b.eval(`document.querySelector('meta[name=csrf-token]')?.content||''`);
            const out = [];
            for (const m of ['PUT', 'PATCH', 'DELETE', 'POST']) {
                for (const u of [`/admin/service-visits/${demoVisit[1]}`, `/admin/audit-logs/${lastAudit}`]) {
                    const r = await fetchStatus(u, { method: m, headers: { 'X-CSRF-TOKEN': token, 'Content-Type': 'application/json', Accept: 'application/json' }, body: '{"odometer_km":1}' });
                    if (r.status >= 200 && r.status < 300) throw new Error(`${m} ${u} → ${r.status}`);
                    out.push(`${m}:${r.status}`);
                }
            }
            if (snapshot() !== snap) throw new Error('MA’LUMOT O‘ZGARDI!');
            return out.join(' ');
        });
        await b.step(`[${role}] audit yozuvi: Edit/Delete yo‘q, to‘g‘ridan-to‘g‘ri chaqiruv ta’sirsiz`, async () => {
            const snap = snapshot();
            await b.goto('/admin/audit-logs/' + lastAudit); await b.waitText('Hash zanjiri');
            const hb = await headerButtons();
            if (hb.length) throw new Error('tugmalar: ' + hb.join(', '));
            for (const a of ['edit', 'delete']) { await wireCall('mountAction', a); await wireCall('callMountedAction'); }
            await b.goto('/admin/audit-logs'); await waitTable();
            for (const a of ['edit', 'delete']) { await wireCall('mountAction', a, {}, { table: true, recordKey: lastAudit }); await wireCall('callMountedAction'); }
            if (snapshot() !== snap) throw new Error('AUDIT O‘ZGARDI!');
        });
        await b.step(`[${role}] mashina sahifasidagi tashriflar jadvali faqat o‘qish uchun`, async () => {
            await b.goto('/admin/vehicles/' + anyVehicle); await b.waitText('Raqamlar tarixi'); await sleep(2500);
            const t = await b.text();
            if (!/Tashriflar|Xizmat tarixi|tashrif/i.test(t)) throw new Error('relation manager ko‘rinmadi');
            const btns = (await visibleButtons('main')).filter((x) => /tahrir|o‘chir|o‘chir|yaratish|qo‘shish|qo‘shish|edit|delete|create|new/i.test(x));
            if (role === 'super admin') await shot('70-vehicle-view-relation');
            if (btns.length) throw new Error('tugmalar: ' + btns.join(', '));
            const p = await b.health(); const en = await english(); if (en.length) p.push('inglizcha: ' + en.join(', '));
            if (p.length) throw new Error(p.join('; '));
            return `${(await rows()).length} qator`;
        });
    }
}

// ============================================================ 7. FOYDALANUVCHILAR (rollar)
const roleOf = (phone) => one(`select platform_role from users where phone='${phone}'`);
async function changeRole(targetName, targetPhone, label) {
    await b.goto('/admin/users'); await waitTable(); await tableSearch(targetPhone); await sleep(400);
    await rowClick(targetName, 'Rolni o‘zgartirish');
    await waitModal('Platforma rolini o‘zgartirish');
    const opts = await pickSelect('Yangi rol', label, `(${MODAL})`);
    await modalClick('Saqlash');
    await waitNotification('Rol yangilandi');
    await sleep(500);
    return opts;
}
if (on('users')) {
    const ustaId = uid(T.usta.phone), bId = uid(T.ownerB.phone);
    try {
        await as(USERS.superAdmin);
        await b.step('Super admin: o‘z qatorida "Rolni o‘zgartirish" yo‘q', async () => {
            await b.goto('/admin/users'); await waitTable(); await tableSearch(USERS.superAdmin); await sleep(400);
            const a = await rowActions('Bekzod Karimov');
            if (!a) throw new Error('qator yo‘q');
            if (a.includes('Rolni o‘zgartirish')) throw new Error(a.join(', '));
            const r = await wireCall('mountAction', 'changeRole', {}, { table: true, recordKey: SUP_ID });
            await wireSet('mountedActions.0.data.platform_role', 'user');
            await wireCall('callMountedAction');
            if (roleOf(USERS.superAdmin) !== 'super_admin') throw new Error('SUPER ADMIN ROLI O‘ZGARDI!');
            await b.goto('/admin/users/' + one(`select public_id from users where id=${SUP_ID}`)); await b.waitText('Platforma roli');
            const hb = await headerButtons(); if (hb.includes('Rolni o‘zgartirish')) throw new Error('ko‘rish sahifasida tugma bor');
            return r;
        });
        await b.step('Super admin: Sinov Usta → Moderator', async () => {
            if (roleOf(T.usta.phone) !== 'user') throw new Error('boshlang‘ich rol: ' + roleOf(T.usta.phone));
            const opts = await changeRole(T.usta.name, T.usta.phone, 'Moderator');
            await shot('80-role-changed');
            if (roleOf(T.usta.phone) !== 'moderator') throw new Error('DB: ' + roleOf(T.usta.phone));
            if (!(await rows()).join(' ').includes('Moderator')) throw new Error('jadvalda badge yangilanmadi');
            return 'variantlar: ' + opts.join(', ');
        });
        await b.step('Yangi moderator /admin ga kiradi (qayta login’siz)', async () => {
            await as(T.usta.phone);
            const st = await b.goto('/admin');
            if (st !== 200) throw new Error('HTTP ' + st);
            const p = await b.health(); if (p.length) throw new Error(p.join('; '));
        });
        await b.step('Moderator: "Rolni o‘zgartirish" ko‘rinmaydi va to‘g‘ridan-to‘g‘ri chaqiruv ta’sirsiz', async () => {
            await b.goto('/admin/users'); await waitTable(); await sleep(400);
            const acts = await b.eval(`[...document.querySelectorAll('table tbody tr')].flatMap(r=>[...r.querySelectorAll('button,a')].map(e=>e.innerText.trim())).filter(Boolean)`);
            if (acts.some((x) => x.includes('Rolni'))) throw new Error('tugma bor');
            const n = Number(one(`select count(*) from audit_logs where action='user.role_changed'`));
            for (const key of [bId, ustaId, SUP_ID]) {
                await wireCall('mountAction', 'changeRole', {}, { table: true, recordKey: key });
                await wireSet('mountedActions.0.data.platform_role', 'super_admin');
                await wireCall('callMountedAction');
            }
            await b.goto('/admin/users/' + one(`select public_id from users where id=${bId}`)); await b.waitText('Platforma roli');
            const hb = await headerButtons(); if (hb.length) throw new Error('ko‘rish sahifasida tugma: ' + hb.join(', '));
            await wireCall('mountAction', 'changeRole'); await wireCall('callMountedAction');
            if (roleOf(T.ownerB.phone) !== 'user' || roleOf(T.usta.phone) !== 'moderator' || roleOf(USERS.superAdmin) !== 'super_admin') throw new Error('ROL O‘ZGARDI!');
            if (Number(one(`select count(*) from audit_logs where action='user.role_changed'`)) !== n) throw new Error('audit ko‘paydi');
        });
        await b.step('Super admin: Sinov Usta → Super admin; u o‘zini pasaytira olmaydi', async () => {
            await as(USERS.superAdmin);
            await changeRole(T.usta.name, T.usta.phone, 'Super admin');
            if (roleOf(T.usta.phone) !== 'super_admin') throw new Error('DB: ' + roleOf(T.usta.phone));
            await as(T.usta.phone);
            await b.goto('/admin/users'); await waitTable(); await tableSearch(T.usta.phone); await sleep(400);
            const a = await rowActions(T.usta.name);
            if (a.includes('Rolni o‘zgartirish')) throw new Error('o‘z qatorida tugma bor');
            await wireCall('mountAction', 'changeRole', {}, { table: true, recordKey: ustaId }); await wireCall('callMountedAction');
            if (roleOf(T.usta.phone) !== 'super_admin') throw new Error('o‘zini o‘zgartirdi');
            await tableSearch(T.ownerB.phone); await sleep(400);
            const a2 = await rowActions(T.ownerB.name);
            if (!a2.includes('Rolni o‘zgartirish')) throw new Error('yangi super adminда boshqalar uchun tugma yo‘q');
        });
    } finally {
        await b.step('Super admin: Sinov Usta → Foydalanuvchi (qaytarish)', async () => {
            if (roleOf(T.usta.phone) === 'user') return 'allaqachon user';
            await as(USERS.superAdmin);
            await changeRole(T.usta.name, T.usta.phone, 'Foydalanuvchi');
            if (roleOf(T.usta.phone) !== 'user') throw new Error('DB: ' + roleOf(T.usta.phone));
        });
    }
    await b.step('Roli olingan foydalanuvchi /admin → 403 (darhol)', async () => {
        await as(T.usta.phone);
        const st = await b.goto('/admin');
        if (st !== 403) throw new Error('HTTP ' + st);
    });
    await b.step('Bir xil rol tanlansa — audit yozilmaydi', async () => {
        await as(USERS.superAdmin);
        const n = Number(one(`select count(*) from audit_logs where action='user.role_changed'`));
        await changeRole(T.ownerA.name, T.ownerA.phone, 'Foydalanuvchi');
        if (Number(one(`select count(*) from audit_logs where action='user.role_changed'`)) !== n) throw new Error('o‘zgarishsiz audit yozildi');
        ux('Bir xil rol saqlanganda "o‘zgarish yo‘q" deyiladi', false, 'rol o‘zgarmasa ham "Rol yangilandi" bildirishnomasi chiqadi');
    });
    await b.step('Demo rollar joyida; super admin bitta', async () => {
        const r = sql(`select phone||':'||platform_role from users where platform_role<>'user' order by id`).split('\n').join(', ');
        if (r !== `${USERS.superAdmin}:super_admin, ${USERS.moderator}:moderator`) throw new Error(r);
        return r;
    });
    await b.step('Audit: rol o‘zgarishlari (kim, eski → yangi)', async () => {
        const r = sql(`select (old_values->>'platform_role')||'>'||(new_values->>'platform_role')||'@'||actor_user_id from audit_logs where action='user.role_changed' and entity_id=${ustaId} order by id desc limit 3`).split('\n').reverse();
        const want = [`user>moderator@${SUP_ID}`, `moderator>super_admin@${SUP_ID}`, `super_admin>user@${SUP_ID}`];
        if (J(r) !== J(want)) throw new Error(r.join(', '));
        return r.join(', ');
    });
}

// ============================================================ 8. AUDIT
if (on('audit')) {
    await as(USERS.moderator);
    const o1 = own(T.V1, T.ownerA.phone), o2 = own(T.V2, T.ownerB.phone), w = wsRow();
    await b.step('Audit: mening amallarim DB jurnalida (actor, eski/yangi)', async () => {
        const miss = [];
        const has = (action, id, actor, cond = 'true') => one(`select count(*) from audit_logs where action='${action}' and entity_id=${id} and actor_user_id=${actor} and ${cond}`) !== '0';
        if (!has('ownership.verified', o1.id, MOD_ID, `old_values->>'status'='pending_verification' and new_values->>'status'='active' and new_values->>'has_document'='true'`)) miss.push('ownership.verified V1');
        if (!has('ownership.rejected', o2.id, MOD_ID, `new_values->>'status'='rejected' and new_values->>'reason' like '%VIN mos emas%'`)) miss.push('ownership.rejected V2');
        if (!has('vehicle.status_changed', veh(T.V1).id, MOD_ID, `new_values->>'status'='verified'`)) miss.push('vehicle.status_changed V1');
        if (!has('vehicle.status_changed', veh(T.V2).id, MOD_ID, `new_values->>'status'='unclaimed'`)) miss.push('vehicle.status_changed V2');
        if (w && !has('workshop.status_changed', w.id, SUP_ID)) miss.push('workshop.status_changed');
        for (const d of disputesOf(T.V3)) { if (!has('dispute.resolved', d.id, MOD_ID, `new_values->>'status'='${d.status}'`)) miss.push('dispute.resolved ' + d.id); if (!has('visit.dispute_closed', d.visitId, MOD_ID)) miss.push('visit.dispute_closed ' + d.visitId); }
        const noMeta = one(`select count(*) from audit_logs where actor_user_id in (${MOD_ID},${SUP_ID}) and id>22 and (ip is null or user_agent is null)`);
        if (noMeta !== '0') miss.push(`ip/user_agent bo‘sh yozuvlar: ${noMeta}`);
        if (miss.length) throw new Error(miss.join('; '));
    });
    await b.step('Audit UI: "ownership.rejected" qidiruvi va ko‘rish sahifasi (sabab, eski/yangi qiymat)', async () => {
        await b.goto('/admin/audit-logs'); await waitTable();
        await tableSearch('ownership.rejected'); await sleep(600);
        const r = await rows();
        if (!r.length || !r.every((x) => x.includes('ownership.rejected'))) throw new Error('qidiruv natijasi: ' + r.join(' || ').slice(0, 200));
        if (!r.some((x) => x.includes('Dilnoza Rahimova') && x.includes(`Egalik #${o2.id}`))) throw new Error('mening yozuvim yo‘q: ' + r.join(' || ').slice(0, 300));
        const id = one(`select id from audit_logs where action='ownership.rejected' and entity_id=${o2.id}`);
        await b.goto('/admin/audit-logs/' + id); await b.waitText('Hash zanjiri');
        const t = await b.text();
        await shot('85-audit-view');
        for (const x of ['ownership.rejected', 'Dilnoza Rahimova', 'pending_verification', 'rejected', 'VIN mos emas', 'Oldingi qiymatlar', 'Yangi qiymatlar', 'Brauzer']) if (!t.includes(x)) throw new Error('ko‘rinmadi: ' + x);
        const p = await b.health(); const en = await english(); if (en.length) p.push('inglizcha: ' + en.join(', ')); if (p.length) throw new Error(p.join('; '));
    });
    await b.step('Audit UI: "Bajaruvchi" bo‘yicha qidiruv va obyekt turi filtri', async () => {
        await b.goto('/admin/audit-logs?filters[entity_type][value]=workshop'); await waitTable(); await sleep(600);
        const r = await rows();
        if (!r.length || !r.every((x) => x.includes('Ustaxona #'))) throw new Error('filtr: ' + r.join(' || ').slice(0, 200));
        await b.goto('/admin/audit-logs'); await waitTable(); await tableSearch('Bekzod'); await sleep(600);
        const r2 = await rows();
        if (!r2.length || !r2.every((x) => x.includes('Bekzod Karimov'))) throw new Error('bajaruvchi qidiruvi: ' + r2.join(' || ').slice(0, 200));
    });
    await b.step('Audit UI: sana filtri (bugun / kelajak)', async () => {
        const today = one(`select to_char(now() at time zone 'Asia/Tashkent','YYYY-MM-DD')`);
        await b.goto(`/admin/audit-logs?filters[created_at][from]=${today}&filters[created_at][until]=${today}`); await waitTable(); await sleep(600);
        if (!(await rows()).length) throw new Error('bugungi yozuvlar chiqmadi');
        await b.goto('/admin/audit-logs?filters[created_at][from]=2099-01-01'); await waitTable(); await sleep(600);
        if (!(await b.has('Audit yozuvlari yo‘q'))) throw new Error('kelajak sanada bo‘sh holat chiqmadi');
        await shot('86-audit-date-filter');
    });
    await b.step('audit:verify → OK', async () => {
        const out = artisan('audit:verify');
        if (!/^OK:/.test(out)) throw new Error(out.slice(0, 300));
        return out;
    });
}

// ============================================================ 9. DASHBOARD, GLOBAL QIDIRUV, BILDIRISHNOMALAR
if (on('dashboard')) {
    for (const [role, phone] of [['moderator', USERS.moderator], ['super admin', USERS.superAdmin]]) {
        await as(phone);
        await b.step(`[${role}] dashboard statistikasi DB ga mos`, async () => {
            let last = '';
            for (let attempt = 0; attempt < 3; attempt++) {
                await b.goto('/admin'); await b.waitText('Umumiy ko‘rinish'); await sleep(1500);
                const ui = await b.eval(`Object.fromEntries([...document.querySelectorAll('.fi-wi-stats-overview-stat')].map(s=>[s.querySelector('.fi-wi-stats-overview-stat-label')?.innerText.trim(), s.querySelector('.fi-wi-stats-overview-stat-value')?.innerText.trim()]))`);
                const db = sql(`select (select count(*) from vehicles)||'|'||(select count(*) from service_visits where status='confirmed')||'|'||(select count(*) from workshops where status='verified')||'|'||(select count(*) from ownerships where status='pending_verification' and ended_at is null)||'|'||(select count(*) from disputes where status in ('open','workshop_responded'))||'|'||(select count(*) from service_visits where odometer_anomaly)`).split('|');
                const want = { Mashinalar: db[0], 'Tasdiqlangan tashriflar': db[1], Ustaxonalar: db[2], 'Egalik da‘volari': db[3], 'Ochiq nizolar': db[4], 'Probeg anomaliyalari': db[5] };
                const diff = Object.keys(want).filter((k) => String(ui[k]).replace(/\s/g, '') !== want[k]);
                last = diff.map((k) => `${k}: UI ${ui[k]} / DB ${want[k]}`).join('; ');
                if (!diff.length) {
                    const pw = one(`select count(*) from workshops where status='pending'`);
                    const t = await b.text();
                    if (pw !== '0' && !t.includes(`${pw} ta tasdiq kutmoqda`)) throw new Error('kutayotgan ustaxonalar soni ko‘rinmadi');
                    return J(ui);
                }
            }
            throw new Error(last);
        });
        await b.step(`[${role}] menyu badge’lari DB ga mos`, async () => {
            await b.goto('/admin'); await sleep(800);
            const nav = await navItems();
            const po = one(`select count(*) from ownerships where status='pending_verification' and ended_at is null`), od = one(`select count(*) from disputes where status in ('open','workshop_responded')`);
            const eg = nav.find((x) => x.startsWith('Egaliklar')), nz = nav.find((x) => x.startsWith('Nizolar'));
            if (po !== '0' && eg !== `Egaliklar ${po}`) throw new Error(`${eg} / DB ${po}`);
            if (od !== '0' && nz !== `Nizolar ${od}`) throw new Error(`${nz} / DB ${od}`);
            return `${eg}, ${nz}`;
        });
    }
    await as(USERS.moderator);
    await b.step('Dashboard: "Ochiq nizolar" widgeti va stat havolalari', async () => {
        await b.goto('/admin'); await b.waitText('Ochiq nizolar'); await sleep(2500);
        const r = await rows();
        const od = Number(one(`select count(*) from disputes where status in ('open','workshop_responded')`));
        if (r.length !== Math.min(od, 5)) throw new Error(`widget ${r.length} qator, DB ${od}`);
        const p = await b.health(); const en = await english(); if (en.length) p.push('inglizcha: ' + en.join(', ')); if (p.length) throw new Error(p.join('; '));
        const hrefs = await b.eval(`[...document.querySelectorAll('a.fi-wi-stats-overview-stat')].map(a=>a.getAttribute('href'))`);
        if (hrefs.length !== 6) throw new Error('stat havolalari: ' + hrefs.length);
        await b.clickText('Probeg anomaliyalari', 'a.fi-wi-stats-overview-stat'); await sleep(2500); await waitTable(); await sleep(800);
        if (!(await b.path()).startsWith('/admin/service-visits')) throw new Error('yo‘l: ' + await b.path());
        const rr = await rows(); const an = Number(one(`select count(*) from service_visits where odometer_anomaly`));
        if (rr.length !== Math.min(an, 10)) throw new Error(`anomaliya filtri: ${rr.length} qator, DB ${an}`);
        return `widget ${r.length}, anomaliya ${rr.length}`;
    });
    const gsearch = async (q) => {
        await b.eval(`(()=>{const el=document.querySelector('.fi-global-search-field input');el.focus();Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set.call(el,${J(q)});el.dispatchEvent(new Event('input',{bubbles:true}));})()`);
        await sleep(2500);
        return b.eval(`document.querySelector('.fi-global-search-results-ctn')?.innerText.replace(/\\s+/g,' ').trim()||''`);
    };
    await b.step('Global qidiruv: VIN', async () => {
        await b.goto('/admin'); await sleep(1000);
        const r = await gsearch('XWBJA69V9KA123456');
        await shot('90-global-search-vin');
        if (!r.includes('XWBJA69V9KA123456') || !r.includes('Cobalt')) throw new Error('natija: ' + r.slice(0, 200));
        return r.slice(0, 140);
    });
    await b.step('Global qidiruv: telefon (+998… va bo‘shliqlar bilan)', async () => {
        const r = await gsearch(USERS.owner);
        if (!r.includes('Aziz Nematov')) throw new Error('natija: ' + r.slice(0, 200));
        const r2 = await gsearch('90 000 00 30');
        ux('Global qidiruv telefonni bo‘shliqlar bilan ham topadi ("90 000 00 30")', r2.includes('Aziz Nematov'), 'natija: ' + (r2.slice(0, 80) || 'bo‘sh'));
        return r.slice(0, 140);
    });
    await b.step('Global qidiruv: davlat raqami, STIR, ustaxona nomi', async () => {
        const plate = one(`select plate from vehicle_plates where valid_to is null order by id limit 1`);
        const out = [];
        if (plate) { const r = await gsearch(plate); if (!r.includes(plate)) throw new Error(`raqam ${plate}: ${r.slice(0, 120)}`); out.push('raqam OK'); }
        let r = await gsearch('305123456'); if (!r.includes('Turbo Servis')) throw new Error('STIR: ' + r.slice(0, 120));
        r = await gsearch('Avto Usta'); if (!r.includes('Avto Usta Pro')) throw new Error('nom: ' + r.slice(0, 120));
        r = await gsearch('zzzqqqxxx');
        await shot('91-global-search-empty');
        if (!/topilmadi|yo‘q|yo‘q/i.test(r)) throw new Error('bo‘sh natija matni: ' + r);
        const en = r.match(ENGLISH); if (en) throw new Error('inglizcha: ' + en.join(','));
        return out.concat(['STIR OK', 'nom OK', 'bo‘sh: ' + r]).join(', ');
    });
    await b.step('Bildirishnomalar paneli ochiladi (o‘zbekcha)', async () => {
        await b.goto('/admin'); await sleep(1200);
        await b.eval(`document.querySelector('.fi-topbar-database-notifications-btn').click()`); await sleep(1500);
        const t = await b.eval(`[...document.querySelectorAll('.fi-modal-window')].filter(e=>e.offsetParent!==null).pop()?.innerText||''`);
        await shot('92-admin-notifications');
        if (!t.trim()) throw new Error('panel ochilmadi');
        const en = t.match(ENGLISH); if (en) throw new Error('inglizcha: ' + en.join(','));
        await b.eval(`[...document.querySelectorAll('.fi-modal-close-btn')].filter(e=>e.offsetParent!==null).pop()?.click()`); await sleep(500);
        return t.replace(/\s+/g, ' ').slice(0, 100);
    });
    await b.step('FR-11: saqlangan bildirishnomalar panel qo‘ng‘irog‘ida ko‘rinadi (ustaxona admini)', async () => {
        const id = uid(T.usta.phone);
        if (!id) return 'test foydalanuvchi yo‘q';
        const n = Number(one(`select count(*) from notifications where notifiable_id=${id}`));
        if (!n) return 'DB da bildirishnoma yo‘q';
        const w = wsRow();
        await as(T.usta.phone);
        await b.goto('/workshop/' + w.slug); await sleep(1500);
        const badge = await b.eval(`document.querySelector('.fi-topbar-database-notifications-btn .fi-badge')?.innerText||''`);
        await b.eval(`document.querySelector('.fi-topbar-database-notifications-btn').click()`); await sleep(1800);
        const t = await b.eval(`[...document.querySelectorAll('.fi-modal-window')].filter(e=>e.offsetParent!==null).pop()?.innerText.replace(/\\s+/g,' ')||''`);
        await shot('44-usta-notification');
        await b.eval(`[...document.querySelectorAll('.fi-modal-close-btn')].filter(e=>e.offsetParent!==null).pop()?.click()`); await sleep(500);
        if (/mavjud emas/.test(t) || !/tasdiqlandi|tiroz/i.test(t)) throw new Error(`DB da ${n} ta bildirishnoma bor, panelda: "${t.slice(0, 80)}", badge: "${badge}"`);
        await as(USERS.moderator);
    });
    await b.step('Foydalanuvchi menyusi: mavzu almashtirgich va chiqish', async () => {
        await as(USERS.moderator);
        await b.goto('/admin'); await sleep(1000);
        const panels = `[...document.querySelectorAll('.fi-dropdown-panel')].filter(e=>getComputedStyle(e).display!=='none').map(e=>e.innerText+' '+[...e.querySelectorAll('button')].map(b=>b.getAttribute('aria-label')||'').join(' ')).join(' ').replace(/\\s+/g,' ')`;
        const opened = await b.eval(`(()=>{const t=document.querySelector('.fi-user-menu .fi-dropdown-trigger')||document.querySelector('.fi-topbar .fi-dropdown-trigger:last-of-type')||[...document.querySelectorAll('.fi-topbar .fi-dropdown-trigger')].pop();if(!t)return false;t.dispatchEvent(new MouseEvent('mousedown',{bubbles:true,button:0}));return true})()`);
        if (!opened) throw new Error('foydalanuvchi menyusi tugmasi topilmadi');
        await sleep(900);
        const t = await b.eval(panels);
        await shot('93-user-menu');
        if (!/Chiqish/.test(t)) throw new Error('menyu: ' + t);
        for (const x of ['Yorqin rejim', "To‘q rejim", 'Tizim rejim']) if (!t.includes(x)) throw new Error('mavzu tugmasi yo‘q: ' + x + ' — ' + t);
        // mavzuni qo‘lda almashtirish: To‘q → Yorqin
        const setTheme = async (label) => { await b.eval(`[...document.querySelectorAll('.fi-dropdown-panel button')].filter(b=>(b.getAttribute('aria-label')||'').startsWith(${J(label)}))[0].click()`); await sleep(500); return b.eval(`document.documentElement.classList.contains('dark')`); };
        const dark = await setTheme("To‘q rejim"); const light = await setTheme('Yorqin rejim');
        await setTheme('Tizim rejim');
        if (dark !== true || light !== false) throw new Error(`mavzu almashmadi: dark=${dark}, light=${light}`);
        const en = t.match(ENGLISH); if (en) throw new Error('inglizcha: ' + en.join(',') + ' — ' + t);
        return t.slice(0, 160);
    });
}

// ============================================================ 9b. ADMIN LOGIN SAHIFASI (salbiy holatlar) va chiqish
if (on('login')) {
    const tryLogin = async (phone, password) => {
        await guest();
        await b.goto('/admin/login');
        await b.waitFor(`!!document.querySelector('input[type=tel]')`, 15000, 'login formasi');
        await b.fill('input[type=tel]', phone); await b.fill('input[type=password]', password);
        // Login formasining o'z tugmasi (sahifada til almashtirgich formasi ham bor — oxirgi tugma "Русский").
        await b.eval(`document.querySelector('input[type=tel]').closest('form').querySelector('button[type=submit]').click()`);
        await sleep(2500);
        return { path: await b.path(), text: (await b.eval(`document.querySelector('main, .fi-simple-main')?.innerText||document.body.innerText`)).replace(/\s+/g, ' ') };
    };
    await b.step('Admin login: noto‘g‘ri format → o‘zbekcha xato', async () => {
        const r = await tryLogin('12345', 'password');
        await shot('95-login-bad-phone');
        if (!r.path.startsWith('/admin/login')) throw new Error('yo‘l: ' + r.path);
        if (!/noto‘g‘ri|noto‘g‘ri/.test(r.text)) throw new Error(r.text.slice(0, 200));
        const p = await b.health(); if (p.length) throw new Error(p.join('; '));
    });
    await b.step('Admin login: noto‘g‘ri parol → o‘zbekcha xato', async () => {
        const r = await tryLogin(T.ownerA.phone, 'notogri-parol-1');
        if (!r.path.startsWith('/admin/login') || !/parol noto‘g‘ri/.test(r.text)) throw new Error(r.path + ' ' + r.text.slice(0, 200));
    });
    await b.step('Admin login: oddiy foydalanuvchi to‘g‘ri parol bilan ham kira olmaydi', async () => {
        const r = await tryLogin(T.ownerA.phone, PASSWORD);
        await shot('96-login-plain-user');
        const st = await b.goto('/admin');
        if (st === 200 && (await b.path()) === '/admin') throw new Error('oddiy foydalanuvchi admin panelga kirdi!');
        return `login'dan keyin: ${r.path}; /admin → ${st} ${await b.path()}; xabar: ${r.text.slice(0, 120)}`;
    });
    await b.step('Admin: "Chiqish" ishlaydi, keyin /admin yana login so‘raydi', async () => {
        await guest();
        await b.login('admin', USERS.moderator);
        current = null;
        await b.goto('/admin'); await sleep(1000);
        await b.clickText('Chiqish', 'button');
        await b.waitFor(`location.pathname.startsWith('/admin/login')`, 15000, 'chiqish');
        await b.goto('/admin/users');
        if (!(await b.path()).startsWith('/admin/login')) throw new Error('chiqishdan keyin ham ochildi: ' + await b.path());
        jar.delete(USERS.moderator);
    });
}

// ============================================================ 10. MOBIL (375×812) va YORUG'/QORONG‘I
if (on('responsive')) {
    await as(USERS.moderator);
    const visit = one(`select sv.public_id from service_visits sv join vehicles v on v.id=sv.vehicle_id where v.vin='XWBJA69V9KA123456' and sv.odometer_anomaly limit 1`);
    const dispute = one(`select public_id from disputes order by id limit 1`);
    const pages = [['dashboard', '/admin', 'Umumiy ko‘rinish'], ['ownerships', '/admin/ownerships', 'Da‘vogar'], ['visits', '/admin/service-visits', 'Probeg'], ['visit-view', '/admin/service-visits/' + visit, 'Ishonch'], ['dispute-view', '/admin/disputes/' + dispute, 'Tomonlar fikri'], ['audit', '/admin/audit-logs', 'Amal']];
    for (const scheme of ['light', 'dark']) {
        await b.send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-color-scheme', value: scheme }] });
        for (const [vp, w, h, mobile] of [['desktop', 1280, 900, false], ['mobile', 375, 812, true]]) {
            await b.setViewport(w, h, mobile);
            for (const [name, url, wait] of pages) {
                await b.step(`${vp}/${scheme}: ${name}`, async () => {
                    await b.goto(url); await b.waitText(wait, 20000); await sleep(1500);
                    const isDark = await b.eval(`document.documentElement.classList.contains('dark')`);
                    await shot(`m-${vp}-${scheme}-${name}`);
                    const p = await b.health();
                    if (isDark !== (scheme === 'dark')) p.push(`mavzu: dark=${isDark}`);
                    if (vp === 'mobile') {
                        const tooSmall = await b.eval(`[...document.querySelectorAll('.fi-main button, .fi-main a.fi-btn, .fi-topbar button')].filter(e=>e.offsetParent!==null).map(e=>{const r=e.getBoundingClientRect();return {t:(e.innerText||e.getAttribute('aria-label')||'').trim().slice(0,20),w:Math.round(r.width),h:Math.round(r.height)}}).filter(x=>x.h>0&&x.h<28).slice(0,5)`);
                        if (tooSmall.length) ux(`mobil ${name}: bosish maydonlari ≥ 28px`, false, J(tooSmall));
                    }
                    if (p.length) throw new Error(p.join('; '));
                });
            }
            if (vp === 'mobile') await b.step(`mobile/${scheme}: yon menyu ochiladi`, async () => {
                await b.goto('/admin'); await sleep(1200);
                await b.eval(`document.querySelector('.fi-topbar-open-sidebar-btn, .fi-topbar button[aria-label]').click()`); await sleep(900);
                await shot(`m-mobile-${scheme}-sidebar`);
                const vis = await b.eval(`(()=>{const a=[...document.querySelectorAll('.fi-sidebar-nav a')].filter(a=>a.innerText.includes('Egaliklar'))[0];if(!a)return false;const r=a.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth&&r.width>0})()`);
                if (!vis) throw new Error('menyu ko‘rinmadi');
            });
        }
    }
    await b.setViewport(1280, 900, false);
    await b.send('Emulation.setEmulatedMedia', { features: [] });
}

if (dialogs.length) console.log('\nJS DIALOGLAR (avtomatik qabul qilindi):\n  ' + [...new Set(dialogs)].join('\n  '));
if (uxNotes.length) console.log('\nUX KAMCHILIKLARI:\n  ' + uxNotes.join('\n  '));
await saveJar();
await b.finish();
