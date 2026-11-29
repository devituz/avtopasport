#!/usr/bin/env node
// i18n tekshiruvi: `t('…')`, `tk('…')`, `tChoice('…')` (resources/js) va `__('…')`, `trans_choice('…')`
// (app/Http, Support, bootstrap, xato blade'lari) kalitlarini yig'ib, `lang/ru.json` da yo'qlarini chiqaradi.
// Qo'shimcha evristikalar (ru qiymatlari): o'zbekcha qolib ketgan matn, bitta so'z ichida kirill+lotin aralashmasi,
// `:placeholder` mos kelmasligi, tarjima qilinmagan (kalitning o'zi) qiymat.
//
//   node scripts/i18n-check.mjs                 # hammasi
//   node scripts/i18n-check.mjs --dict a.json   # ru.json ustiga qo'shimcha lug'at (parallel ish uchun)
//   node scripts/i18n-check.mjs --only resources/js/Pages/Garage   # faqat shu yo'l
//   node scripts/i18n-check.mjs --unused        # ru.json'dagi ishlatilmagan kalitlar (faqat ma'lumot)
// Chiqish kodi: 0 — muammo yo'q, 1 — bor.
import { readFileSync, readdirSync, statSync, existsSync } from 'node:fs';
import { join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(fileURLToPath(new URL('.', import.meta.url)), '..');
const args = process.argv.slice(2);
const extraDicts = [];
const only = [];
let showUnused = false;
for (let i = 0; i < args.length; i++) {
    if (args[i] === '--dict') extraDicts.push(args[++i]);
    else if (args[i] === '--only') only.push(args[++i]);
    else if (args[i] === '--unused') showUnused = true;
}

const SOURCES = [
    { dir: 'resources/js', ext: /\.(tsx?|mjs)$/, fns: ['t', 'tk', 'tChoice'] },
    { dir: 'resources/views/errors', ext: /\.blade\.php$/, fns: ['__', 'trans_choice', '@lang'] },
    { dir: 'app/Http', ext: /\.php$/, fns: ['__', 'trans_choice'] },
    { file: 'app/Support/ErrorPage.php', fns: ['__'] },
    { file: 'app/Support/RetryAfter.php', fns: ['__', 'trans_choice'] },
    { file: 'app/Support/SupportContact.php', fns: ['__'] },
    { file: 'bootstrap/app.php', fns: ['__'] },
];

// Tarjima qilinmasa ham bo'ladigan (ikkala tilda bir xil) qiymatlar.
const SAME_OK = new Set(['AvtoPasport', 'VIN', 'QR', 'Telegram', 'WhatsApp', 'OK', 'PDF', 'PNG', 'JPG', 'WebP', 'Super admin']);

function walk(dir) {
    const abs = join(ROOT, dir);
    if (!existsSync(abs)) return [];
    const out = [];
    for (const name of readdirSync(abs)) {
        const path = join(abs, name);
        if (statSync(path).isDirectory()) out.push(...walk(relative(ROOT, path)));
        else out.push(relative(ROOT, path));
    }
    return out;
}

function unescape(body, quote, php) {
    if (php && quote === "'") return body.replace(/\\(['\\])/g, '$1');
    return body
        .replace(/\\u\{([0-9a-fA-F]+)\}/g, (_, h) => String.fromCodePoint(parseInt(h, 16)))
        .replace(/\\u([0-9a-fA-F]{4})/g, (_, h) => String.fromCharCode(parseInt(h, 16)))
        .replace(/\\n/g, '\n')
        .replace(/\\t/g, '\t')
        .replace(/\\(.)/g, '$1');
}

function extract(file, fns) {
    const text = readFileSync(join(ROOT, file), 'utf8');
    const php = file.endsWith('.php');
    const names = fns.map((f) => f.replace(/[.*+?^${}()|[\]\\@]/g, '\\$&')).join('|');
    const re = new RegExp(`(?<![\\w$])(?:${names})\\(\\s*(['"\`])((?:\\\\.|(?!\\1)[^\\\\])*)\\1\\s*[,)]`, 'gs');
    const keys = [];
    let m;
    while ((m = re.exec(text))) {
        const [, quote, body] = m;
        if (quote === '`' && body.includes('${')) continue; // dinamik — kalit emas
        if (php && quote === '"' && /\$\w|\{\$/.test(body.replace(/\\\$/g, ''))) {
            keys.push({ key: null, file, line: text.slice(0, m.index).split('\n').length, raw: body });
            continue;
        }
        keys.push({ key: unescape(body, quote, php), file, line: text.slice(0, m.index).split('\n').length });
    }
    return keys;
}

const files = [];
for (const src of SOURCES) {
    const list = src.file ? [src.file] : walk(src.dir).filter((f) => src.ext.test(f));
    for (const f of list) {
        if (only.length && !only.some((o) => f.startsWith(o))) continue;
        files.push({ file: f, fns: src.fns });
    }
}

const used = new Map();
const problems = [];
for (const { file, fns } of files) {
    for (const k of extract(file, fns)) {
        if (k.key === null) {
            problems.push(`${k.file}:${k.line}  PHP "…$var…" interpolatsiya kalit ichida — :placeholder ishlating: ${k.raw.slice(0, 80)}`);
            continue;
        }
        if (!used.has(k.key)) used.set(k.key, []);
        used.get(k.key).push(`${k.file}:${k.line}`);
    }
}

const ru = {};
for (const path of ['lang/ru.json', ...extraDicts]) {
    const abs = path.startsWith('/') ? path : join(ROOT, path);
    if (!existsSync(abs)) continue;
    try {
        Object.assign(ru, JSON.parse(readFileSync(abs, 'utf8')));
    } catch (e) {
        console.error(`JSON xato: ${path}: ${e.message}`);
        process.exit(1);
    }
}

const missing = [...used.keys()].filter((k) => typeof ru[k] !== 'string' || ru[k] === '');

// Evristikalar faqat ishlatilgan (yoki --only bo'lmasa — hamma) kalitlar uchun.
const UZ_HINT = /[A-Za-z][‘’ʻʼ'`][A-Za-z]|\b(va|uchun|bilan|yo[‘’ʻ']q|emas|kerak|qiling|bo[‘’ʻ']lsa|mashina|ustaxona|tashrif|egasi|kirish|xato|sahifa|qo[‘’ʻ']shish|tasdiq\w*|yuborish|nusxa\w*|hisobot|ruxsat)\b/i;
const CYR = /[А-Яа-яЁё]/;
const LAT = /[A-Za-z]/;
const placeholders = (s) => [...s.matchAll(/:([a-z_]+)/gi)].map((m) => m[1]).sort().join(',');

const scope = only.length ? [...used.keys()] : Object.keys(ru);
for (const key of scope) {
    const value = ru[key];
    if (typeof value !== 'string' || value === '') continue;
    for (const form of value.split('|')) {
        const words = form.split(/[\s.,;:!?()«»"“”—–/-]+/).filter(Boolean);
        const mixed = words.filter((w) => CYR.test(w) && LAT.test(w.replace(/[^A-Za-zА-Яа-яЁё]/g, '')));
        if (mixed.length) problems.push(`aralash yozuv: ${JSON.stringify(key)} → ${JSON.stringify(form)} (${mixed.join(' ')})`);
    }
    const latinOnly = value.replace(/:[a-z_]+/gi, '');
    if (!CYR.test(latinOnly) && LAT.test(latinOnly) && !SAME_OK.has(value) && UZ_HINT.test(latinOnly)) {
        problems.push(`o'zbekcha qolgan: ${JSON.stringify(key)} → ${JSON.stringify(value)}`);
    }
    if (value === key && LAT.test(key) && !SAME_OK.has(key) && UZ_HINT.test(key)) {
        problems.push(`tarjima qilinmagan: ${JSON.stringify(key)}`);
    }
    const kp = placeholders(key);
    for (const form of value.split('|')) {
        const vp = placeholders(form);
        // tChoice: `:count` avtomatik — shakllarda bo'lmasligi ham mumkin.
        const strip = (s) => s.split(',').filter((p) => p && p !== 'count').join(',');
        if (strip(kp) !== strip(vp)) problems.push(`placeholder mos emas: ${JSON.stringify(key)} [${kp}] → ${JSON.stringify(form)} [${vp}]`);
    }
}

if (missing.length) {
    console.log(`\nru.json'da YO'Q kalitlar (${missing.length}):`);
    for (const k of missing) console.log(`  ${JSON.stringify(k)}  ← ${used.get(k)[0]}`);
}
if (problems.length) {
    console.log(`\nMuammolar (${problems.length}):`);
    for (const p of problems) console.log(`  ${p}`);
}
if (showUnused) {
    const unused = Object.keys(ru).filter((k) => !used.has(k));
    console.log(`\nIshlatilmagan ru kalitlar (${unused.length}) — enum/notification (2-agent) yoki backend label bo'lishi mumkin:`);
    for (const k of unused) console.log(`  ${JSON.stringify(k)}`);
}

console.log(`\ni18n-check: ${files.length} fayl, ${used.size} kalit ishlatilgan, ru.json ${Object.keys(ru).length} kalit; yo'q: ${missing.length}, muammo: ${problems.length}`);
process.exit(missing.length || problems.length ? 1 : 0);
