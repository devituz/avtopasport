// Sun'iy kamera bilan QR skaner E2E sinovi (Chrome DevTools Protocol, tashqi paketlarsiz).
// Chrome: --use-fake-device-for-media-stream --use-file-for-fake-video-capture=cam.y4m
const PORT = process.env.CDP_PORT || 9333;
const BASE = process.env.APP_URL || 'http://localhost:8000';
const PHONE = '+998900000021';      // demo usta (Avto Usta Pro)
const PASSWORD = 'password';        // demo seed paroli (faqat lokal)

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function connect() {
    for (let i = 0; i < 40; i++) {
        try {
            const res = await fetch(`http://127.0.0.1:${PORT}/json/new?about:blank`, { method: 'PUT' });
            const t = await res.json();
            return t.webSocketDebuggerUrl;
        } catch { await sleep(250); }
    }
    throw new Error('Chrome CDP ga ulanib bo\'lmadi');
}

const wsUrl = await connect();
const ws = new WebSocket(wsUrl);
await new Promise((r, j) => { ws.onopen = r; ws.onerror = j; });
let id = 0; const pending = new Map(); const consoleLog = [];
ws.onmessage = (e) => {
    const m = JSON.parse(e.data);
    if (m.id && pending.has(m.id)) { const { res, rej } = pending.get(m.id); pending.delete(m.id); m.error ? rej(new Error(m.error.message)) : res(m.result); }
    if (m.method === 'Runtime.consoleAPICalled') consoleLog.push(m.params.args.map((a) => a.value ?? a.description).join(' '));
};
const send = (method, params = {}) => new Promise((res, rej) => { const i = ++id; pending.set(i, { res, rej }); ws.send(JSON.stringify({ id: i, method, params })); });
const evaluate = async (expr) => {
    const r = await send('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true });
    if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || r.exceptionDetails.text);
    return r.result.value;
};
const waitFor = async (expr, timeout = 20000, label = expr) => {
    const end = Date.now() + timeout;
    while (Date.now() < end) { try { const v = await evaluate(expr); if (v) return v; } catch {} await sleep(300); }
    throw new Error('Kutish vaqti tugadi: ' + label);
};
const goto = async (url) => { await send('Page.navigate', { url }); await sleep(800); await waitFor('document.readyState === "complete"', 20000, 'load ' + url); };

await send('Page.enable'); await send('Runtime.enable');
const steps = [];
const step = (name, ok, detail = '') => { steps.push({ name, ok, detail }); console.log(`${ok ? 'OK  ' : 'FAIL'} ${name}${detail ? ' — ' + detail : ''}`); };

try {
    // 1. Kamera haqiqatan mavjudmi (sun'iy qurilma)
    await goto(`${BASE}/workshop/login`);
    const cam = await evaluate(`(async()=>{const s=await navigator.mediaDevices.getUserMedia({video:true});const t=s.getVideoTracks()[0];const r={label:t.label,w:t.getSettings().width,h:t.getSettings().height};s.getTracks().forEach(x=>x.stop());return r})()`);
    step('Sun\'iy kamera ochildi', !!cam.label, `${cam.label} ${cam.w}x${cam.h}`);

    // 2. Usta sifatida kirish (Filament/Livewire formasi)
    await waitFor(`!!document.querySelector('input[type=tel]') && !!document.querySelector('input[type=password]')`, 20000, 'login formasi');
    await evaluate(`(()=>{const set=(el,v)=>{const d=Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set;d.call(el,v);el.dispatchEvent(new Event('input',{bubbles:true}));el.dispatchEvent(new Event('change',{bubbles:true}));};set(document.querySelector('input[type=tel]'),${JSON.stringify(PHONE)});set(document.querySelector('input[type=password]'),${JSON.stringify(PASSWORD)});return true})()`);
    await sleep(400);
    await evaluate(`document.querySelector('form button[type=submit]').click()`);
    await waitFor(`location.pathname.startsWith('/workshop/') && !location.pathname.includes('login')`, 25000, 'kirishdan keyingi sahifa');
    step('Usta paneliga kirildi', true, await evaluate('location.pathname'));

    // 3. Mashinani topish sahifasi → QR skanerlash tugmasi
    const slug = (await evaluate('location.pathname')).split('/')[2];
    await goto(`${BASE}/workshop/${slug}/find-vehicle`);
    await waitFor(`typeof window.Html5Qrcode === 'function'`, 20000, 'html5-qrcode kutubxonasi');
    await waitFor(`[...document.querySelectorAll('button')].some(b=>b.textContent.includes('QR skanerlash'))`, 20000, 'QR tugmasi');
    const before = await evaluate('location.href');
    // Skaner QR ni juda tez o'qishi mumkin — video holatini oldindan kuzatib boramiz (poyga holatisiz).
    await evaluate(`(()=>{window.__qrVideo=null;window.__qrTimer=setInterval(()=>{const v=document.querySelector('#ap-qr-reader video');if(v&&v.videoWidth>0){window.__qrVideo={w:v.videoWidth,h:v.videoHeight}}},15);return true})()`);
    await evaluate(`[...document.querySelectorAll('button')].find(b=>b.textContent.includes('QR skanerlash')).click()`);
    step('QR skaner oynasi ochildi', true);

    // 5. QR o'qildi → server mashinani topdi (hech qanday qo'lda chaqiruvsiz)
    await waitFor(`document.body.innerText.includes('XWBJA69V9KA123456') && document.body.innerText.includes('Chevrolet Cobalt')`, 30000, 'skaner natijasi');
    const after = await evaluate('location.href');
    const video = await evaluate('(()=>{clearInterval(window.__qrTimer);return window.__qrVideo})()');
    step('Skaner kamera oqimini oldi', !!video, video ? `${video.w}x${video.h}` : 'video kadri kuzatilmadi');
    const closed = await evaluate(`!document.querySelector('#ap-qr-reader video')`);
    step('QR kameradan o\'qildi va mashina topildi', true, after.replace(BASE, ''));
    step('Skaner o\'qigach yopildi va kamera bo\'shatildi', closed);
    const errText = await evaluate(`document.body.innerText.includes('Kameraga ruxsat berilmadi')`);
    step('Kamera xatosi yo\'q', !errText);
    step('URL o\'zgardi', before !== after, `${before.replace(BASE, '')} → ${after.replace(BASE, '')}`);
} catch (e) {
    step('SINOV TO\'XTADI', false, e.message);
    try { console.log('URL:', await evaluate('location.href')); console.log('MATN:', (await evaluate('document.body.innerText')).slice(0, 600)); } catch {}
}
const failed = steps.filter((s) => !s.ok).length;
console.log(`\nNATIJA: ${steps.length - failed}/${steps.length} qadam o'tdi`);
ws.close();
process.exit(failed ? 1 : 0);
