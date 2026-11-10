// What a guest sees on a page that needs an account (the library, the editor): what it is, and Sign in / Create
// account. Guests can only play random games (MainViewModel.RequireAccount in the app).
import { h } from '../ui.js';

export function lockedPage(app, title, text) {
    const next = encodeURIComponent(location.pathname.slice(app.base.length) || '/play');
    const el = h('div.page.narrow',
        h('a.btn.link.back-link', { href: app.url('/play'), 'data-link': '' }, '‹ Menu'),
        h('h1.page-title', title),
        h('section.card.mt16.locked-card',
            h('div.locked-icon', { 'aria-hidden': 'true' }, '🔒'),
            h('p', text),
            h('p.muted', 'As a guest you can play random games with the number of atoms and time mode you choose. '
                + 'A free account also puts your scores on the leaderboards and lets you earn reward badges.'),
            h('div.row.mt16',
                app.boot.registrationOpen ? h('a.btn.accent', { href: app.url('/register') }, 'Create free account') : null,
                h('a.btn', { href: app.url(`/login?next=${next}`) }, 'Sign in'),
                h('a.btn.link', { href: app.url('/play'), 'data-link': '' }, 'Play a random game'))));
    return { el, title };
}
