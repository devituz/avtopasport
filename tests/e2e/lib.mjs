// AvtoPasport E2E yordamchi kutubxonasi — headless Chrome'ni CDP orqali boshqaradi (tashqi paketlarsiz, node 22+).
// Foydalanish: tests/e2e/roles-*.mjs fayllariga qarang. Ishga tushirish:
//   APP_URL=http://localhost:8770 CDP_PORT=9341 node tests/e2e/<spec>.mjs
import { spawn } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

export const BASE = process.env.APP_URL || 'http://localhost:8000';
export const PASSWORD = 'password'; // demo seed paroli (faqat lokal)
export const USERS = {
    superAdmin: '+998900000001',
    moderator: '+998900000002',
    turboAdmin: '+998900000010',
    turboMechanic: '+998900000011',
    proAdmin: '+998900000020',
    proMechanic: '+998900000021',
    owner: '+998900000030', // Cobalt egasi
    buyer: '+998900000031', // BYD egasi (egalik tasdiq kutmoqda)
};
export const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

const CHROME = process.env.CHROME_BIN || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
// Xom tarjima kaliti: "filament::loading.label", "filament-forms::components.x" va h.k.
const RAW_KEY = /\b(?:filament[a-z-]*|validation|auth|passwords|pagination)::[a-z0-9_.\/-]+|\bvalidation\.[a-z_]+\b/gi;

export class Browser {
    constructor({ port = Number(process.env.CDP_PORT || 9341), mobile = false, extraArgs = [] } = {}) {
        this.port = port; this.mobile = mobile; this.extraArgs = extraArgs;
        this.id = 0; this.pending = new Map();
        this.consoleErrors = []; this.serverErrors = []; this.lastStatus = null; this.results = [];
    }

    async start() {
        this.profile = fs.mkdtempSync(path.join(os.tmpdir(), 'avtopasport-e2e-'));
        this.proc = spawn(CHROME, ['--headless=new', '--disable-gpu', '--no-first-run', `--user-data-dir=${this.profile}`,
            `--remote-debugging-port=${this.port}`, '--window-size=1280,900', ...this.extraArgs, 'about:blank'], { stdio: 'ignore' });
        let wsUrl;
        for (let i = 0; i < 60 && !wsUrl; i++) {
            try { wsUrl = (await (await fetch(`http://127.0.0.1:${this.port}/json/new?about:blank`, { method: 'PUT' })).json()).webSocketDebuggerUrl; }
            catch { await sleep(250); }
        }
        if (!wsUrl) throw new Error('Chrome CDP ga ulanib bo‘lmadi (port band bo‘lishi mumkin: ' + this.port + ')');
        this.ws = new WebSocket(wsUrl);
        await new Promise((r, j) => { this.ws.onopen = r; this.ws.onerror = j; });
        this.ws.onmessage = (e) => this.#onMessage(JSON.parse(e.data));
        await this.send('Page.enable'); await this.send('Runtime.enable'); await this.send('Network.enable');
        // O‘zbekcha tutuq belgisi: ilova o‘/g‘ (U+2018) ko‘rsatadi, lekin bazadagi demo matnlar ("Ko‘k") va eski
        // yozuvlar ASCII ' bo‘lishi mumkin. Sinovlar belgiga emas, matnga qarasin: sahifa matni o‘/g‘ ga keltiriladi,
        // skriptlardagi kutilgan matnlar ham o‘/g‘ bilan yozilgan.
        await this.send('Page.addScriptToEvaluateOnNewDocument', { source: `(() => {
            const re = /([oOgG])['ʻ’\`](?=\\p{L})/gu;
            const norm = (s) => typeof s === 'string' ? s.replace(re, '$1‘') : s;
            // Faqat innerText (sinovlar o‘qiydi); textContent'ga tegilmaydi — React/Livewire o‘zi ishlatadi.
            const d = Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'innerText');
            if (d && d.get) Object.defineProperty(HTMLElement.prototype, 'innerText', { configurable: true, get() { return norm(d.get.call(this)); }, set: d.set });
        })();` });
        if (this.mobile) await this.setViewport(375, 812, true);
        return this;
    }

    #onMessage(m) {
        if (m.id && this.pending.has(m.id)) {
            const { res, rej } = this.pending.get(m.id); this.pending.delete(m.id);
            m.error ? rej(new Error(m.error.message)) : res(m.result);
        }
        if (m.method === 'Runtime.consoleAPICalled' && m.params.type === 'error') {
            this.consoleErrors.push(m.params.args.map((a) => a.value ?? a.description ?? '').join(' ').slice(0, 300));
        }
        if (m.method === 'Runtime.exceptionThrown') {
            this.consoleErrors.push('EXCEPTION: ' + (m.params.exceptionDetails.exception?.description || m.params.exceptionDetails.text).slice(0, 300));
        }
        if (m.method === 'Network.responseReceived') {
            const { url, status } = m.params.response;
            if (m.params.type === 'Document') this.lastStatus = status;
            if (status >= 500 && url.startsWith(BASE)) this.serverErrors.push(`${status} ${url.replace(BASE, '')}`);
        }
    }

    send(method, params = {}) {
        return new Promise((res, rej) => { const i = ++this.id; this.pending.set(i, { res, rej }); this.ws.send(JSON.stringify({ id: i, method, params })); });
    }

    async setViewport(width, height, mobile = false) {
        await this.send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: mobile ? 2 : 1, mobile });
    }

    /** Sahifada JS bajaradi (Promise kutiladi, qiymat qaytadi). */
    async eval(expr) {
        const r = await this.send('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true });
        if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || r.exceptionDetails.text);
        return r.result.value;
    }

    async waitFor(expr, timeout = 15000, label = expr) {
        const end = Date.now() + timeout;
        while (Date.now() < end) { try { const v = await this.eval(expr); if (v) return v; } catch {} await sleep(250); }
        throw new Error('Kutish vaqti tugadi: ' + String(label).slice(0, 120));
    }

    /** URL ga o‘tadi; hujjatning HTTP statusini qaytaradi. */
    async goto(urlOrPath) {
        const url = urlOrPath.startsWith('http') ? urlOrPath : BASE + urlOrPath;
        this.lastStatus = null;
        await this.send('Page.navigate', { url });
        await sleep(500);
        await this.waitFor('document.readyState === "complete"', 25000, 'load ' + url);
        await sleep(700); // Livewire/Inertia gidratsiyasi
        return this.lastStatus;
    }

    path() { return this.eval('location.pathname + location.search'); }
    text() { return this.eval('document.body.innerText'); }
    async has(text) { return (await this.text()).includes(text); }
    waitText(text, timeout = 15000) { return this.waitFor(`document.body.innerText.includes(${JSON.stringify(text)})`, timeout, 'matn: ' + text); }

    /** Ko‘rinadigan matni bo‘yicha tugma/havolani bosadi (birinchi mos kelgan, ko‘rinadigan element). */
    async clickText(text, selector = 'button, a, [role=button], [role=menuitem], label') {
        const ok = await this.eval(`(()=>{const t=${JSON.stringify(text)};const els=[...document.querySelectorAll(${JSON.stringify(selector)})].filter(e=>e.offsetParent!==null&&(e.innerText||e.textContent||'').trim().includes(t));const el=els.sort((a,b)=>(a.innerText||'').length-(b.innerText||'').length)[0];if(!el)return false;el.scrollIntoView({block:'center'});el.click();return true})()`);
        if (!ok) throw new Error('Element topilmadi: "' + text + '"');
        await sleep(500);
    }

    /** Input qiymatini React/Livewire tushunadigan tarzda o‘rnatadi. */
    async fill(selector, value) {
        const ok = await this.eval(`(()=>{const el=document.querySelector(${JSON.stringify(selector)});if(!el)return false;const proto=el.tagName==='TEXTAREA'?HTMLTextAreaElement.prototype:HTMLInputElement.prototype;Object.getOwnPropertyDescriptor(proto,'value').set.call(el,${JSON.stringify(String(value))});el.dispatchEvent(new Event('input',{bubbles:true}));el.dispatchEvent(new Event('change',{bubbles:true}));el.dispatchEvent(new Event('blur',{bubbles:true}));return true})()`);
        if (!ok) throw new Error('Maydon topilmadi: ' + selector);
        await sleep(200);
    }

    /** Haqiqiy klaviatura kiritish (niqobli maydonlar uchun): avval elementga fokus beradi. */
    async type(selector, text) {
        await this.eval(`(()=>{const el=document.querySelector(${JSON.stringify(selector)});el.focus();el.select&&el.select();return true})()`);
        await this.send('Input.insertText', { text });
        await sleep(200);
    }
    async press(key) {
        const code = { Enter: 13, Escape: 27, Tab: 9 }[key];
        for (const type of ['keyDown', 'keyUp']) await this.send('Input.dispatchKeyEvent', { type, key, code: key, windowsVirtualKeyCode: code, nativeVirtualKeyCode: code, text: key === 'Enter' ? '\r' : undefined });
        await sleep(300);
    }

    /** Fayl inputiga test rasmi qo‘yadi (canvas'dan yaratiladi). */
    async attachImage(inputSelector, name = 'test.jpg', label = 'TEST') {
        return this.eval(`(async()=>{const c=document.createElement('canvas');c.width=1200;c.height=800;const g=c.getContext('2d');g.fillStyle='#dfe7ef';g.fillRect(0,0,1200,800);g.fillStyle='#123';g.font='56px sans-serif';g.fillText(${JSON.stringify(label)},80,200);const b=await new Promise(r=>c.toBlob(r,'image/jpeg',0.9));const f=new File([b],${JSON.stringify(name)},{type:'image/jpeg'});const i=document.querySelector(${JSON.stringify(inputSelector)});if(!i)return false;const dt=new DataTransfer();dt.items.add(f);i.files=dt.files;i.dispatchEvent(new Event('change',{bubbles:true}));return true})()`);
    }

    async screenshot(file) {
        const r = await this.send('Page.captureScreenshot', { format: 'png' });
        fs.mkdirSync(path.dirname(file), { recursive: true });
        fs.writeFileSync(file, Buffer.from(r.data, 'base64'));
        return file;
    }

    /** Cookie'larni tozalaydi (boshqa rol sifatida kirishdan oldin). */
    async logout() { await this.send('Network.clearBrowserCookies'); await this.send('Network.clearBrowserCache'); }

    /**
     * Kirish. panel: 'garage' (Inertia /login) | 'workshop' | 'admin' (Filament).
     * Kirgandan keyingi yo‘lni qaytaradi.
     */
    async login(panel, phone, password = PASSWORD) {
        await this.logout();
        const loginPath = panel === 'garage' ? '/login' : `/${panel}/login`;
        await this.goto(loginPath);
        await this.waitFor(`!!document.querySelector('input[type=tel]')&&!!document.querySelector('input[type=password]')`, 20000, 'login formasi');
        if (panel === 'garage') {
            await this.type('input[type=tel]', phone.replace('+998', ''));
        } else {
            await this.fill('input[type=tel]', phone);
        }
        await this.fill('input[type=password]', password);
        await this.eval(`document.querySelector('form button[type=submit]').click()`);
        await this.waitFor(`!location.pathname.endsWith('/login')`, 25000, `kirish (${panel}, ${phone})`);
        await sleep(1200);
        return this.path();
    }

    /** Sahifa sog‘lomligini tekshiradi: status, 500 matni, xom tarjima kalitlari, gorizontal toshish. */
    async health({ allowStatus = [200] } = {}) {
        const text = await this.text();
        const raw = [...new Set(text.match(RAW_KEY) || [])].filter((k) => !/^https?:/.test(k));
        const overflow = await this.eval('document.documentElement.scrollWidth - window.innerWidth');
        const problems = [];
        if (this.lastStatus !== null && !allowStatus.includes(this.lastStatus)) problems.push(`HTTP ${this.lastStatus}`);
        if (/Internal Server Error|Whoops|SQLSTATE|Exception trace|Stack trace/i.test(text)) problems.push('xato sahifasi matni');
        if (raw.length) problems.push('xom tarjima kalitlari: ' + raw.slice(0, 5).join(', '));
        if (overflow > 4) problems.push(`gorizontal toshish ${overflow}px`);
        return problems;
    }

    // --- natijalarni yig‘ish ---
    ok(name, detail = '') { this.results.push({ ok: true, name, detail }); console.log(`OK   ${name}${detail ? ' — ' + detail : ''}`); }
    fail(name, detail = '') { this.results.push({ ok: false, name, detail }); console.log(`FAIL ${name}${detail ? ' — ' + detail : ''}`); }
    check(name, cond, detail = '') { cond ? this.ok(name, detail) : this.fail(name, detail); return !!cond; }
    /** Qadamni xatoga chidamli bajaradi: istisno bo‘lsa FAIL yozadi va davom etadi. */
    async step(name, fn) {
        try { const d = await fn(); if (d !== false) this.ok(name, typeof d === 'string' ? d : ''); else this.fail(name); }
        catch (e) { this.fail(name, e.message.split('\n')[0].slice(0, 200)); }
    }
    /** Sahifani ochib sog‘lomligini tekshiradi. */
    async visit(name, urlPath, opts = {}) {
        await this.step(name, async () => {
            await this.goto(urlPath);
            if (opts.waitText) await this.waitText(opts.waitText, 20000);
            const p = await this.health(opts);
            if (p.length) throw new Error(p.join('; '));
            return urlPath;
        });
    }

    async finish() {
        const failed = this.results.filter((r) => !r.ok);
        const srv = [...new Set(this.serverErrors)], con = [...new Set(this.consoleErrors)].filter((c) => !/Content Security Policy|report-only|favicon/i.test(c));
        if (srv.length) console.log('\nSERVER XATOLARI (5xx):\n  ' + srv.join('\n  '));
        if (con.length) console.log('\nKONSOL XATOLARI:\n  ' + con.slice(0, 15).join('\n  '));
        console.log(`\nNATIJA: ${this.results.length - failed.length}/${this.results.length} o‘tdi` + (failed.length ? `, ${failed.length} yiqildi` : ''));
        try { this.ws.close(); } catch {}
        try { this.proc.kill(); } catch {}
        process.exit(failed.length || srv.length ? 1 : 0);
    }
}
