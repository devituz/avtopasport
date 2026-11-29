// i18n (uz / ru) brauzer tekshiruvi: asosiy sahifalar ikkala tilda, 1440 / 390 / 360 / 320 kenglikda.
// Tekshiradi: gorizontal toshish yo'q (clientWidth === innerWidth va scrollWidth <= clientWidth),
// ruscha sahifada o'zbekcha interfeys matni qolmagan (evristika), til almashtirgich ishlaydi. Skrinshot — OUT katalogiga.
//   APP_URL=http://localhost:8770 CDP_PORT=9360 VEHICLE=<public_id> SHARE=<token> OUT=/tmp/i18n node tests/e2e/i18n.mjs
import { Browser, USERS, sleep } from './lib.mjs';

const OUT = process.env.OUT || '/tmp/avtopasport-i18n';
const VEHICLE = process.env.VEHICLE;
const SHARE = process.env.SHARE;
const WIDTHS = (process.env.WIDTHS || '1440,390,360,320').split(',').map(Number);

// O'zbekcha interfeys belgilari (ma'lumotlar — ustaxona/usta nomi, izoh — bundan mustasno bo'lishi mumkin).
const UZ = /\b(?:va|uchun|bilan|yo[‘’']q|emas|kerak|qiling|Kirish|Garaj(?:im)?|Mashina|ustaxona\w*|tashrif\w*|Ulashish|Chop etish|Bosh sahifa|Ro[‘’']yxat\w*)\b/;

const pages = (lang) => {
    const q = (p) => `${p}${p.includes('?') ? '&' : '?'}lang=${lang}`;
    const list = [
        { name: 'landing', path: lang === 'ru' ? '/ru' : '/?lang=uz', auth: false },
        { name: 'login', path: q('/login'), auth: false },
        { name: 'register', path: q('/register'), auth: false },
        { name: 'garage', path: q('/garage'), auth: true },
        { name: 'vehicle-create', path: q('/garage/vehicles/create'), auth: true },
    ];
    if (VEHICLE) list.push({ name: 'vehicle', path: q(`/garage/vehicles/${VEHICLE}`), auth: true });
    if (SHARE) list.push({ name: 'share', path: q(`/s/${SHARE}`), auth: false });
    list.push({ name: 'error404', path: q('/yoq-sahifa-i18n'), auth: false, status: 404 });
    return list;
};

const b = await new Browser({ port: Number(process.env.CDP_PORT || 9360) }).start();
const problems = [];

async function measure() {
    return b.eval(`(()=>{const d=document.documentElement;const wide=[...document.querySelectorAll('body *')].filter(e=>{const r=e.getBoundingClientRect();return r.width>0&&r.right>innerWidth+1&&getComputedStyle(e).position!=='fixed'}).slice(0,3).map(e=>e.tagName+'.'+String(e.className).slice(0,60));return {cw:d.clientWidth,iw:innerWidth,sw:d.scrollWidth,lang:d.lang,wide}})()`);
}

for (const auth of [false, true]) {
    await b.logout();
    if (auth) await b.login('garage', USERS.owner);
    for (const lang of ['uz', 'ru']) {
        for (const page of pages(lang).filter((p) => p.auth === auth)) {
            for (const width of WIDTHS) {
                await b.setViewport(width, width >= 768 ? 900 : 800, width < 768);
                await b.goto(page.path);
                await sleep(400);
                const m = await measure();
                const tag = `${page.name}-${lang}-${width}`;
                if (m.cw !== m.iw || m.sw > m.cw) problems.push(`${tag}: toshish cw=${m.cw} iw=${m.iw} sw=${m.sw} ${m.wide.join(' | ')}`);
                if (m.lang !== lang) problems.push(`${tag}: <html lang>=${m.lang}`);
                if (lang === 'ru') {
                    // Faqat interfeys: sarlavha/menyu/tugma/label matnlari (ma'lumot kartalaridagi izohlar emas).
                    const ui = await b.eval(`[...document.querySelectorAll('header, nav, footer, h1, h2, h3, button, label, a, [role=dialog] *, th, dt')].map(e=>e.innerText||'').join('\\n')`);
                    const hit = ui.split('\n').filter((l) => UZ.test(l)).slice(0, 5);
                    if (hit.length) problems.push(`${tag}: o'zbekcha qoldi? ${JSON.stringify(hit)}`);
                }
                if ([1440, 360].includes(width)) await b.screenshot(`${OUT}/${tag}.png`);
            }
        }
    }
}

// Til almashtirgich: login sahifasida RU → ruscha, UZ → o'zbekcha (POST /locale).
await b.logout();
await b.setViewport(390, 800, true);
await b.goto('/login?lang=uz');
await b.eval(`document.querySelector('a[hreflang=ru]').click()`);
await b.waitFor(`document.documentElement.lang === 'ru' && document.body.innerText.includes('Войти')`, 10000, 'RU ga o\'tish');
await b.goto('/register');
if (!(await b.has('Регистрация'))) problems.push('switcher: cookie keyingi sahifada saqlanmadi');
await b.eval(`document.querySelector('a[hreflang=uz]').click()`);
await b.waitFor(`document.documentElement.lang === 'uz' && document.body.innerText.includes('Ro‘yxatdan o‘tish')`, 10000, 'UZ ga qaytish');
await b.goto('/ru');
await b.eval(`document.querySelector('a[hreflang=uz]').click()`);
await b.waitFor(`location.pathname === '/' && document.documentElement.lang === 'uz'`, 10000, 'landing /ru → /');

console.log(problems.length ? `MUAMMOLAR (${problems.length}):\n  ${problems.join('\n  ')}` : 'i18n e2e: muammo yo\'q');
b.results.push({ ok: problems.length === 0 });
await b.finish();
