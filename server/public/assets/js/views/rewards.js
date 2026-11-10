// Rewards (badges) page (AchievementsViewModel / AchievementsView.xaml). The server decides who has which badge
// (server/private/src/Game/Achievements.php); this page only shows its list. Only signed-in players earn badges.
import { date, h } from '../ui.js';

/** A medal per group (the same in the app). */
export const GROUP_MEDALS = { 'First steps': '🌱', Skill: '🎯', Persistence: '🔥', Competition: '🏆', Creator: '🛠️' };

/** One badge as a small card: medal, title, rule, and the date or the progress so far. */
export function badgeCard(item) {
    const progress = !item.unlocked && item.goal ? Math.round((100 * (item.progress ?? 0)) / item.goal) : null;
    // The width is set through the DOM: the page's CSP (style-src 'self') blocks style attributes.
    const fill = h('span.fill');
    if (progress !== null) fill.style.width = `${progress}%`;
    return h(`div.badge-card.${item.unlocked ? 'unlocked' : 'locked'}`, { title: item.description },
        h('span.badge-medal', { 'aria-hidden': 'true' }, GROUP_MEDALS[item.group] ?? '🏅'),
        h('div.badge-text',
            h('div.strong', item.title),
            h('div.muted.small', item.description),
            item.unlocked && item.unlockedAt ? h('div.success-text.small', `Unlocked ${date(item.unlockedAt)}`) : null,
            progress !== null ? h('div.badge-progress', { role: 'progressbar', 'aria-valuenow': String(item.progress ?? 0), 'aria-valuemax': String(item.goal) },
                h('span.bar', fill), h('span.small.muted', `${item.progress ?? 0} / ${item.goal}`)) : null));
}

export function rewardsPage(app) {
    const { api, online } = app;
    const signedIn = online.isSignedIn;
    const summary = h('p.muted.m0', 'Loading…');
    const body = h('div.mt16');
    const signIn = signedIn ? null : h('section.card.compact.mt16',
        h('p.m0', 'Only signed-in players earn rewards: sign in and your games, wins and records unlock the badges below.'),
        h('div.row.mt12',
            h('a.btn.accent', { href: app.url('/login?next=%2Frewards') }, 'Sign in'),
            app.boot.registrationOpen ? h('a.btn', { href: app.url('/register') }, 'Create account') : null));

    const el = h('div.page.wide',
        h('div.page-head',
            h('div.grow',
                h('a.btn.link.back-link', { href: app.url('/play'), 'data-link': '' }, '‹ Menu'),
                h('h1.page-title', 'Rewards'), summary)),
        signIn, body);

    function show(result) {
        const items = result.items;
        summary.textContent = signedIn
            ? `${result.unlocked} of ${result.total} badges unlocked`
            : `${result.total} badges to earn`;
        const groups = [...new Set(items.map((i) => i.group))];
        body.replaceChildren(...groups.map((group) => h('section.mt16',
            h('h2.section-title', group),
            h('div.badge-grid', items.filter((i) => i.group === group).map(badgeCard)))));
    }

    (signedIn ? online.checkRewards() : api.achievementCatalog()).then(
        (result) => (result ? show(result) : (summary.textContent = 'The rewards could not be loaded.')),
        () => { summary.textContent = 'The rewards could not be loaded.'; });

    return { el, title: 'Rewards' };
}
