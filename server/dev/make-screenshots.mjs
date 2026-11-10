// Makes the pictures for the front page (public/assets/landing) from the real web game in the dev stack.
// Run in the Playwright image on the dev stack's network (see DEPLOY.md, "Front page pictures"):
//   docker run --rm --network blackbox-dev_default -v "$PWD/server:/srv" -w /tmp mcr.microsoft.com/playwright:v1.49.1-noble \
//     sh -c 'npm i playwright@1.49.1 >/dev/null 2>&1 && cp /srv/dev/make-screenshots.mjs . && node make-screenshots.mjs'
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright';

const BASE = process.env.BASE ?? 'http://web';
const OUT = process.env.OUT ?? '/srv/public/assets/landing';
const fixtures = JSON.parse(readFileSync('/srv/private/tests/fixtures.json', 'utf8'));

// Puzzles: a five-atom one for the hero (no atom on the rim, so the rays tell a story), others for the library.
const inner = (f) => f.atoms.every((a) => !/^[AH]|[18]$/.test(a));
const hero = fixtures.layouts.find((f) => f.atoms.length >= 4 && f.atoms.length <= 5 && inner(f))
    ?? fixtures.layouts.find((f) => f.atoms.length === 4 || f.atoms.length === 5);
const others = fixtures.layouts.filter((f) => f !== hero && f.atoms.length >= 3 && f.atoms.length <= 6).slice(0, 9);

// A browser library with a few players and results, so the leaderboards and the library have something to show.
const players = ['Ada', 'Linus', 'Grace', 'Alan', 'Margaret', 'Edsger'];
function seededLibrary() {
    let seed = 7;
    const rnd = () => ((seed = (seed * 1103515245 + 12345) % 2147483648) / 2147483648);
    const day = Date.parse('2026-11-01T18:00:00Z');
    const games = others.map((f, i) => ({
        id: `00000000-0000-4000-8000-00000000000${i}`, code: f.code, origin: i % 3 === 0 ? 'Created' : 'Random',
        name: i % 3 === 0 ? ['Corner trap', 'The spiral', 'Twin peaks'][i / 3] : `Random #${i + 1}`,
        createdAt: new Date(day - i * 86400000).toISOString(), author: players[i % players.length], onServer: true,
        plays: Array.from({ length: 4 + (i % 4) }, (_, k) => {
            const solved = rnd() > 0.2;
            return {
                scoreId: `11111111-0000-4000-8000-${String(i * 10 + k).padStart(12, '0')}`, onlineId: null, fromOnline: false,
                player: players[Math.floor(rnd() * players.length)], outcome: solved ? 'Solved' : 'Failed',
                score: solved ? 8 + Math.floor(rnd() * 14) : 20 + Math.floor(rnd() * 10),
                durationMs: 40000 + Math.floor(rnd() * 200000), timeLimitMs: k % 3 === 0 ? 300000 : null,
                raysFired: 4 + Math.floor(rnd() * 8), playedAt: new Date(day - i * 86400000 + k * 3600000).toISOString(),
            };
        }),
    }));
    // The hero puzzle, made by Ada and not played yet.
    games.push({ id: '00000000-0000-4000-8000-0000000000ff', code: hero.code, origin: 'Created', name: 'Midnight run',
        createdAt: new Date(day).toISOString(), author: 'Ada', onServer: true, plays: [] });
    return { version: 1, settings: { playerName: 'Ada', players, soundEnabled: true, musicEnabled: true, leaderboardOrder: 'Points' }, games };
}

const browser = await chromium.launch();

async function open(viewport, scale = 1.5) {
    const context = await browser.newContext({ viewport, deviceScaleFactor: scale, bypassCSP: true });
    await context.addInitScript((lib) => localStorage.setItem('blackbox.library.guest', lib), JSON.stringify(seededLibrary()));
    const page = await context.newPage();
    page.on('pageerror', (e) => console.log('pageerror', e.message));
    return page;
}

/** Hides the account strip: the pictures show the game itself. */
async function clean(page) {
    await page.addStyleTag({ content: '#account { display: none !important; } .toast { display: none !important; }' });
}

async function shot(page, name) {
    await page.waitForTimeout(400);
    await page.screenshot({ path: `${OUT}/${name}.png` });
    console.log('saved', name);
}

async function fire(page, ports) {
    for (const n of ports) {
        const port = page.locator(`.port[aria-label="Port ${n}"]`);
        if (await port.isEnabled()) await port.click();
    }
}

async function guess(page, cells) {
    for (const name of cells) await page.locator(`.cell[aria-label="Cell ${name}"]`).click();
}

// ----- hero: a game in progress -----
{
    const page = await open({ width: 1200, height: 800 });
    await page.goto(`${BASE}/play/${hero.code}`);
    await page.waitForSelector('.board .port');
    await clean(page);
    await fire(page, [2, 5, 11, 14, 19, 22, 26, 30]);
    await guess(page, hero.atoms.slice(0, 3));
    await shot(page, 'hero');

    // ----- solved: the same game, checked -----
    await guess(page, hero.atoms.slice(3));
    await page.getByRole('button', { name: 'Check answer' }).click();
    await page.waitForSelector('.result-title');
    await page.evaluate(() => window.scrollTo(0, 0));
    await shot(page, 'solved');
}

// ----- the start page as a signed-in player sees it (home.png) -----
// Nobody signs in: the page gets a stand-in user in its boot data, and the rewards and the newest games are
// answered here, so the picture doesn't depend on what the dev database holds.
{
    const page = await open({ width: 1200, height: 800 });
    const user = { userId: '99999999-0000-4000-8000-000000000001', username: 'Ada', playerId: '99999999-0000-4000-8000-000000000002' };
    await page.addInitScript(([key, lib]) => localStorage.setItem(key, lib),
        [`blackbox.library.user.${user.userId}`, JSON.stringify(seededLibrary())]);
    await page.route(/\/play$/, async (route) => {
        const response = await route.fetch();
        const body = (await response.text()).replace('"user":null', `"user":${JSON.stringify(user)}`);
        await route.fulfill({ response, body });
    });
    const catalog = await (await page.request.get(`${BASE}/api/v1/achievements/catalog`)).json();
    const earned = ['first-solve', 'learner', 'clean-check', 'sharp-eye', 'speedrunner', 'big-box', 'leader', 'champion-1', 'game-maker'];
    const items = catalog.items.map((b, i) => (earned.includes(b.id)
        ? { ...b, unlocked: true, unlockedAt: new Date(Date.parse('2026-11-01T18:00:00Z') + i * 3600000).toISOString() }
        : b));
    await page.route('**/api/v1/achievements', (route) => route.fulfill({
        json: { eligible: true, unlocked: earned.length, total: items.length, items, unseen: [] },
    }));
    const latest = others.slice(0, 5).map((f, i) => ({
        code: f.code, name: ['Corner trap', 'The spiral', 'Twin peaks', 'Starfall', 'Midnight run'][i], atoms: f.atoms.length,
        leader: i === 2 ? null : { playerName: players[(i * 2) % players.length], score: 8 + i * 3, gameTimeMs: 52000 + i * 17000 },
    }));
    await page.route('**/api/v1/leaderboard/latest*', (route) => route.fulfill({ json: { items: latest } }));
    await page.goto(`${BASE}/play`);
    await page.waitForSelector('.rewards-strip .reward-chip');
    await clean(page);
    await page.waitForTimeout(2600); // let the demo board fire a ray or two
    await shot(page, 'home');
}

// ----- editor with the ray preview -----
{
    const page = await open({ width: 1200, height: 800 });
    await page.goto(`${BASE}/editor`);
    await page.waitForSelector('.board .cell');
    await clean(page);
    await page.fill('input[aria-label="Name"]', 'Starfall');
    await guess(page, ['C3', 'F3', 'D6', 'E5']);
    await shot(page, 'editor');
}

// ----- leaderboards (this browser's, filled with the seeded results) -----
{
    const page = await open({ width: 1200, height: 800 });
    await page.goto(`${BASE}/leaderboards?online=0`);
    await page.waitForSelector('.board-card');
    await clean(page);
    await shot(page, 'leaderboards');
}

// ----- phone -----
{
    const page = await open({ width: 390, height: 844 }, 2);
    await page.goto(`${BASE}/play/${others[1].code}`);
    await page.waitForSelector('.board .port');
    await clean(page);
    await fire(page, [1, 6, 12, 20, 27]);
    await shot(page, 'phone');
}

// ----- social preview (og.png, 1200x630): the top of the front page -----
{
    const context = await browser.newContext({ viewport: { width: 1200, height: 630 }, deviceScaleFactor: 1 });
    const page = await context.newPage();
    await page.goto(`${BASE}/`);
    await page.waitForLoadState('networkidle');
    await page.screenshot({ path: `${OUT}/og.png` });
    console.log('saved og');
}

await browser.close();
