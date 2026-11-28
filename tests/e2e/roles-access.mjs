// Ruxsat matritsasi: har rol o'ziga tegishli BO'LMAGAN sahifalarga kira olmasligini haqiqiy brauzerda tekshiradi.
// Demo seed kerak (make fresh). ID'lar bazadan olinadi.
//   APP_URL=http://localhost:8770 CDP_PORT=9344 node tests/e2e/roles-access.mjs
import { execFileSync } from 'node:child_process';
import { Browser, USERS } from './lib.mjs';

const sql = (q) => execFileSync('docker', ['compose', 'exec', '-T', 'postgres', 'psql', '-U', 'avtopasport', '-d', 'avtopasport', '-tAc', q], { encoding: 'utf8' }).trim();
const id = {
    cobalt: sql("select public_id from vehicles where vin='XWBJA69V9KA123456'"),
    gentra: sql("select public_id from vehicles where vin='XWBJF69V0MA654321'"),
    byd: sql("select public_id from vehicles where vin='LGXCE4CB3R0123457'"),
    turboVisit: sql("select v.public_id from service_visits v join workshops w on w.id=v.workshop_id where w.slug='turbo-servis' and v.status='confirmed' order by v.id limit 1"),
    proVisit: sql("select v.public_id from service_visits v join workshops w on w.id=v.workshop_id where w.slug='avto-usta-pro' and v.status='confirmed' order by v.id limit 1"),
    confirmedVisitId: sql("select public_id from service_visits where status='confirmed' order by id limit 1"),
    evidence: sql('select public_id from service_evidence order by id limit 1'),
    bydOwnership: sql("select o.id from ownerships o join vehicles v on v.id=o.vehicle_id where v.vin='LGXCE4CB3R0123457' and o.ended_at is null"),
    auditId: sql('select id from audit_logs order by id limit 1'),
};

const b = await new Browser({ port: Number(process.env.CDP_PORT || 9344) }).start();

/** URL ochadi va natijani tasniflaydi: 'ok' | 'forbidden' | 'notfound' | 'login' | 'error'. */
async function probe(url) {
    const status = await b.goto(url);
    const path = await b.path();
    if (path.includes('/login')) return 'login';
    if (status === 403) return 'forbidden';
    if (status === 404) return 'notfound';
    if (status >= 500) return 'error:' + status;
    return status === 200 ? 'ok' : 'status:' + status;
}
/** kutilgan natijalar ro'yxatidan biri bo'lishi kerak. */
async function expect(role, url, allowed, note = '') {
    let got;
    try { got = await probe(url); } catch (e) { got = 'exception:' + e.message.slice(0, 80); }
    b.check(`${role}: ${url}${note ? ' (' + note + ')' : ''}`, allowed.includes(got), `kutilgan ${allowed.join('|')}, keldi ${got}`);
}
const DENY = ['forbidden', 'notfound'];

// ---------- MEHMON ----------
await b.logout();
await expect('mehmon', `/evidence/${id.evidence}`, ['login', 'forbidden'], 'dalil fayli');
for (const u of ['/garage', `/garage/vehicles/${id.cobalt}`, '/garage/vehicles/create', `/admin-files/ownership/${id.bydOwnership}`,
    '/admin', '/admin/users', '/admin/audit-logs', '/workshop', '/workshop/turbo-servis', '/workshop/turbo-servis/visits']) {
    await expect('mehmon', u, ['login']);
}
await expect('mehmon', '/', ['ok'], 'landing ochiq');
await expect('mehmon', `/v/${id.cobalt}`, ['ok'], 'QR sahifasi ochiq');
await b.step('mehmon: QR sahifasida tarix va shaxsiy ma\'lumot yo\'q', async () => {
    const html = await b.eval('document.documentElement.innerHTML');
    for (const s of ['+998900000030', '998900000030', 'Aziz', '68 400', '01A123BC', 'Turbo Servis']) if (html.includes(s)) throw new Error('sizib chiqdi: ' + s);
});
await expect('mehmon', '/s/notogri-token-0000000000000000000000000000', ['notfound'], 'noto\'g\'ri token');

// ---------- EGA (Cobalt) ----------
await b.login('garage', USERS.owner);
await expect('ega', `/garage/vehicles/${id.cobalt}`, ['ok'], 'o\'z mashinasi');
await expect('ega', `/garage/vehicles/${id.byd}`, DENY, 'birovning mashinasi');
await expect('ega', `/garage/vehicles/${id.gentra}`, DENY, 'egasiz mashina');
await expect('ega', `/evidence/${id.evidence}`, ['ok'], 'o\'z mashinasi dalili');
await expect('ega', `/admin-files/ownership/${id.bydOwnership}`, DENY, 'birovning texpasporti');
for (const u of ['/admin', '/admin/users', '/admin/audit-logs', `/admin/service-visits/${id.confirmedVisitId}`]) await expect('ega', u, DENY);
for (const u of ['/workshop/turbo-servis', '/workshop/turbo-servis/visits', `/workshop/turbo-servis/visits/${id.turboVisit}`, '/workshop/turbo-servis/members']) await expect('ega', u, DENY);

// ---------- XARIDOR (BYD egasi) ----------
await b.login('garage', USERS.buyer);
await expect('xaridor', `/garage/vehicles/${id.byd}`, ['ok'], 'o\'z mashinasi');
await expect('xaridor', `/garage/vehicles/${id.cobalt}`, DENY, 'birovning mashinasi');
await expect('xaridor', `/evidence/${id.evidence}`, DENY, 'birovning dalili');
await expect('xaridor', '/admin', DENY);

// ---------- USTA (Turbo Servis) ----------
await b.login('workshop', USERS.turboMechanic);
await expect('turbo usta', '/workshop/turbo-servis/visits', ['ok']);
await expect('turbo usta', '/workshop/turbo-servis/find-vehicle', ['ok']);
await expect('turbo usta', '/workshop/turbo-servis/members', DENY, 'xodimlar faqat adminga');
await expect('turbo usta', '/workshop/turbo-servis/profile', DENY, 'profil faqat adminga');
for (const u of ['/workshop/avto-usta-pro', '/workshop/avto-usta-pro/visits', '/workshop/avto-usta-pro/members', `/workshop/avto-usta-pro/visits/${id.proVisit}`]) await expect('turbo usta', u, DENY, 'boshqa ustaxona');
await expect('turbo usta', `/workshop/turbo-servis/visits/${id.proVisit}`, DENY, 'boshqa ustaxona tashrifi o\'z tenant URL\'ida');
await expect('turbo usta', `/workshop/turbo-servis/visits/${id.turboVisit}/edit`, DENY, 'tasdiqlangan yozuvni tahrirlash');
for (const u of ['/admin', '/admin/vehicles']) await expect('turbo usta', u, DENY);
await expect('turbo usta', `/garage/vehicles/${id.cobalt}`, DENY, 'grant garaj sahifasini ochmaydi');
await expect('turbo usta', `/admin-files/ownership/${id.bydOwnership}`, DENY);

// ---------- USTA (Avto Usta Pro) ----------
await b.login('workshop', USERS.proMechanic);
for (const u of ['/workshop/turbo-servis', '/workshop/turbo-servis/visits', `/workshop/turbo-servis/visits/${id.turboVisit}`]) await expect('pro usta', u, DENY, 'boshqa ustaxona');
await expect('pro usta', `/workshop/avto-usta-pro/visits/${id.proVisit}`, ['ok'], 'o\'z tashrifi');
await expect('pro usta', `/workshop/avto-usta-pro/visits/${id.proVisit}/edit`, DENY, 'tasdiqlangan yozuvni tahrirlash');

// ---------- USTAXONA ADMINI (Turbo) ----------
await b.login('workshop', USERS.turboAdmin);
for (const u of ['/workshop/turbo-servis/members', '/workshop/turbo-servis/profile', '/workshop/turbo-servis/disputes']) await expect('turbo admin', u, ['ok']);
await expect('turbo admin', `/workshop/turbo-servis/visits/${id.turboVisit}/edit`, DENY, 'admin ham tasdiqlangan yozuvni tahrirlay olmaydi');
for (const u of ['/workshop/avto-usta-pro/members', '/admin', '/admin/workshops']) await expect('turbo admin', u, DENY);

// ---------- MODERATOR ----------
await b.login('admin', USERS.moderator);
for (const u of ['/admin', '/admin/users', '/admin/workshops', '/admin/vehicles', '/admin/service-visits', '/admin/ownerships', '/admin/disputes', '/admin/audit-logs',
    `/admin/service-visits/${id.confirmedVisitId}`, `/admin/audit-logs/${id.auditId}`]) await expect('moderator', u, ['ok']);
for (const u of [`/admin/service-visits/${id.confirmedVisitId}/edit`, '/admin/service-visits/create', `/admin/audit-logs/${id.auditId}/edit`, '/admin/audit-logs/create', '/admin/users/create', '/admin/ownerships/abc', '/admin/audit-logs/abc'])
    await expect('moderator', u, DENY, 'tahrirlash/yaratish yo\'li yo\'q');
for (const u of ['/workshop/turbo-servis', '/workshop/turbo-servis/visits']) await expect('moderator', u, DENY, 'a\'zo bo\'lmagan ustaxona');

// ---------- SUPER ADMIN ----------
await b.login('admin', USERS.superAdmin);
for (const u of ['/admin', '/admin/users', '/admin/audit-logs']) await expect('super admin', u, ['ok']);
for (const u of [`/admin/service-visits/${id.confirmedVisitId}/edit`, `/admin/audit-logs/${id.auditId}/edit`])
    await expect('super admin', u, DENY, 'super admin ham tarixni tahrirlay olmaydi');
await b.step('super admin: tasdiqlangan tashrif sahifasida Tahrirlash/O\'chirish tugmasi yo\'q', async () => {
    await b.goto(`/admin/service-visits/${id.confirmedVisitId}`);
    const t = await b.text();
    for (const w of ['Tahrirlash', "O'chirish", 'O‘chirish', 'Delete', 'Edit']) if (t.includes(w)) throw new Error('topildi: ' + w);
});

await b.finish();
