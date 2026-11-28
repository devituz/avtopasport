// Tezkor tekshiruv: har rol o'z paneliga kira oladimi va bosh sahifasi sog'lommi.
import { Browser, USERS } from './lib.mjs';
const b = await new Browser().start();
const cases = [
    ['garage', 'owner', '/garage'], ['garage', 'buyer', '/garage'],
    ['workshop', 'turboAdmin', '/workshop/turbo-servis'], ['workshop', 'turboMechanic', '/workshop/turbo-servis'],
    ['workshop', 'proAdmin', '/workshop/avto-usta-pro'], ['workshop', 'proMechanic', '/workshop/avto-usta-pro'],
    ['admin', 'moderator', '/admin'], ['admin', 'superAdmin', '/admin'],
];
for (const [panel, user, expected] of cases) {
    await b.step(`${user} → ${panel}`, async () => {
        const p = await b.login(panel, USERS[user]);
        if (!p.startsWith(expected)) throw new Error(`kutilgan ${expected}, keldi ${p}`);
        const problems = await b.health();
        if (problems.length) throw new Error(problems.join('; '));
        return p;
    });
}
await b.finish();
