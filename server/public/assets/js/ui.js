// Small UI toolkit for the web game: building elements, dialogs (like the app's InputDialog and message boxes),
// the toast, the Points/Time switch, leaderboard rows and the text formats from ViewModels/Common.cs.
import { MAX_SIZE, MIN_SIZE, SIZE } from './core/board.js';
import { randomAtomChoices } from './core/layout.js';

/** h('div.card', { onclick }, child, ...) — tag with optional .classes; attrs: on* = listeners, class, text, ... */
export function h(spec, attrs = {}, ...children) {
    const [tag, ...classes] = spec.split('.');
    const el = document.createElement(tag || 'div');
    if (classes.length) el.className = classes.join(' ');
    if (attrs && (typeof attrs !== 'object' || attrs instanceof Node || Array.isArray(attrs))) {
        children.unshift(attrs);
        attrs = {};
    }
    for (const [key, value] of Object.entries(attrs ?? {})) {
        if (value === undefined || value === null || value === false) continue;
        if (key.startsWith('on') && typeof value === 'function') el.addEventListener(key.slice(2), value);
        else if (key === 'class') el.className = [el.className, value].filter(Boolean).join(' ');
        else if (key === 'text') el.textContent = value;
        else if (key === 'dataset') Object.assign(el.dataset, value);
        else if (key in el && typeof value !== 'string') el[key] = value;
        else el.setAttribute(key, value === true ? '' : String(value));
    }
    append(el, children);
    return el;
}

function append(el, children) {
    for (const child of children.flat(Infinity)) {
        if (child === null || child === undefined || child === false) continue;
        el.append(child instanceof Node ? child : document.createTextNode(String(child)));
    }
}

/** Replaces an element's children. */
export function fill(el, ...children) {
    el.replaceChildren();
    append(el, children);
    return el;
}

export function button(label, onClick, kind = '', attrs = {}) {
    return h(`button.btn${kind ? '.' + kind.split(' ').join('.') : ''}`, { type: 'button', onclick: onClick, ...attrs }, label);
}

/** A <select> from [{label, value}]; values can be any type. */
export function select(options, value, onChange, attrs = {}) {
    const el = h('select.select', attrs);
    options.forEach((o, i) => el.append(h('option', { value: String(i), selected: Object.is(o.value, value) || o.value === value }, o.label)));
    el.addEventListener('change', () => onChange(options[Number(el.value)].value));
    return el;
}

export function field(label, control, extra = null) {
    return h('label.field', h('span.field-label', label), control, extra);
}

// ----- dialogs -----

let dialogOpen = null;

function modal(title, body, buttons, initialFocus) {
    return new Promise((resolve) => {
        const previous = document.activeElement;
        const close = (value) => {
            backdrop.remove();
            document.removeEventListener('keydown', onKey, true);
            dialogOpen = null;
            previous?.focus?.();
            resolve(value);
        };
        const onKey = (e) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                close(buttons.cancelValue);
            }
        };
        const box = h('div.dialog', { role: 'dialog', 'aria-modal': 'true', 'aria-label': title },
            h('h2.section-title', title), body, h('div.row.end.dialog-buttons', buttons.make(close)));
        const backdrop = h('div.dialog-backdrop', { onmousedown: (e) => e.target === backdrop && close(buttons.cancelValue) }, box);
        document.body.append(backdrop);
        document.addEventListener('keydown', onKey, true);
        dialogOpen = close;
        (initialFocus?.(box) ?? box.querySelector('.btn.accent'))?.focus();
    });
}

/** Asks for a line of text. validate(text) returns an error message or null. Resolves to the text or null. */
export function prompt(title, message, initial = '', validate = () => null, maxLength = 60) {
    const input = h('input.input', { value: initial, maxLength, spellcheck: false });
    const error = h('span.field-error', { hidden: true });
    let ok;
    const check = () => {
        const problem = validate(input.value);
        error.textContent = problem ?? '';
        error.hidden = !problem || input.value.trim() === '';
        ok.disabled = !!problem;
        return !problem;
    };
    input.addEventListener('input', check);
    return modal(title, h('div', h('p', message), input, error), {
        cancelValue: null,
        make: (close) => {
            ok = button('OK', () => check() && close(input.value.trim()), 'accent');
            input.addEventListener('keydown', (e) => e.key === 'Enter' && check() && close(input.value.trim()));
            setTimeout(check);
            return [ok, button('Cancel', () => close(null))];
        },
    }, () => {
        input.select();
        return input;
    });
}

export function confirm(title, message, yes = 'Yes', no = 'No') {
    return modal(title, h('p', message), {
        cancelValue: false,
        make: (close) => [button(yes, () => close(true), 'accent'), button(no, () => close(false))],
    });
}

/**
 * Tells a guest that `what` needs a free account, with Create free account / Sign in / Not now.
 * Guests can only play random games (like MainViewModel.RequireAccount in the app).
 */
export function accountPrompt(base, what, registrationOpen) {
    const next = encodeURIComponent(location.pathname.slice(base.length) || '/play');
    return modal('Free account needed', [
        h('p', `${what} needs a free account.`),
        h('p.muted', 'As a guest you can play random games with the number of atoms and time mode you choose. '
            + 'A free account also puts your scores on the leaderboards and lets you earn reward badges.'),
    ], {
        cancelValue: null,
        make: (close) => [
            registrationOpen ? button('Create free account', () => { location.href = `${base}/register`; close('register'); }, 'accent') : null,
            button('Sign in', () => { location.href = `${base}/login?next=${next}`; close('login'); }, registrationOpen ? '' : 'accent'),
            button('Not now', () => close(null)),
        ].filter(Boolean),
    });
}

export function info(title, message) {
    return modal(title, h('p', message), { cancelValue: undefined, make: (close) => [button('OK', () => close(undefined), 'accent')] });
}

export const isDialogOpen = () => dialogOpen !== null;

// ----- toast: a short message at the top for 10 seconds -----

let toastTimer = null;
/**
 * @param {string|Node} message
 * @param {{ ms?: number, actions?: { label: string, onClick: () => void }[] }} options buttons close the toast first
 */
export function toast(message, { ms = 10000, actions = [] } = {}) {
    document.querySelector('.toast')?.remove();
    clearTimeout(toastTimer);
    const el = h('div.toast', { role: 'status', 'aria-live': 'polite' }, h('span.toast-text', message),
        actions.map((a) => button(a.label, () => { el.remove(); a.onClick(); }, 'link small toast-action')),
        button('✕', () => el.remove(), 'link', { 'aria-label': 'Close' }));
    document.body.append(el);
    toastTimer = setTimeout(() => el.remove(), ms);
}

export async function copyText(text) {
    try {
        await navigator.clipboard.writeText(text);
        toast(`Copied ${text}`);
    } catch {
        await prompt('Copy', 'Copy the code:', text, () => null);
    }
}

// ----- Points / Time switch (LeaderboardSortSwitch) -----

export function sortSwitch(byTime, onChange) {
    const points = h('button', { type: 'button', 'aria-pressed': String(!byTime), title: 'Lowest score first', 'aria-label': 'Sort by points' }, 'Points');
    const time = h('button', { type: 'button', 'aria-pressed': String(byTime), title: 'Fastest solve first', 'aria-label': 'Sort by time' }, 'Time');
    points.addEventListener('click', () => onChange(false));
    time.addEventListener('click', () => onChange(true));
    return h('div.segment', points, time);
}

// ----- leaderboard rows (LeaderRowTemplate) -----

/** rows: [{ rank, player, score, durationMs, isCurrentPlayer, isLatest, title }] */
export function leaderList(rows, byTime) {
    return h(`ol.leaders${byTime ? '.by-time' : ''}`, rows.map((r) => leaderRow(r)));
}

export function leaderRow(r) {
    return h('li', { class: [`rank-${r.rank}`, r.isCurrentPlayer && 'me', r.isLatest && 'latest'].filter(Boolean).join(' '), title: r.title ?? '' },
        h('span.badge', String(r.rank)),
        h('span.name', r.player || '-', r.isLatest ? h('span.tag', 'new') : null),
        h('span.pts', `${r.score} pts`),
        h('span.time', duration(r.durationMs)));
}

// ----- formats (ViewModels/Common.cs) -----

export function duration(ms) {
    if (ms === null || ms === undefined) return '-';
    const s = Math.floor(ms / 1000);
    const pad = (n) => String(n).padStart(2, '0');
    return s >= 3600 ? `${Math.floor(s / 3600)}:${pad(Math.floor((s % 3600) / 60))}:${pad(s % 60)}` : `${Math.floor(s / 60)}:${pad(s % 60)}`;
}

export const atomsText = (n) => (n === 1 ? '1 atom' : `${n} atoms`);
export const plural = (n, word) => (n === 1 ? `1 ${word}` : `${n} ${word}s`);
export const timeLimitText = (ms) => (ms ? `${Math.round(ms / 60000)} min` : 'Untimed');

export function outcomeText(outcome) {
    return { Solved: 'Solved', Failed: 'Missed atoms', TimedOut: 'Time ran out', GaveUp: 'Gave up' }[outcome] ?? outcome;
}

export function originText(origin) {
    return { Created: 'Created', Random: 'Random', Imported: 'Imported', Legacy: '2012 version', Online: 'Online', Puzzle: 'Puzzle' }[origin] ?? origin;
}

/** Puzzle difficulty 1-4 (web only). */
export const DIFFICULTIES = Object.freeze(['Easy', 'Medium', 'Hard', 'Expert']);
export const difficultyText = (d) => DIFFICULTIES[d - 1] ?? 'Unrated';
/** "Norm 12 · Medium" for a game with a norm, else null. */
export const normText = (game) => (game?.norm ? `Norm ${game.norm}${game.difficulty ? ` · ${difficultyText(game.difficulty)}` : ''}` : null);

/** Stars of a solve (web only): "★★☆", with the count for screen readers. */
export function starsTag(stars, extra = '') {
    return h(`span.stars${extra}`, { role: 'img', 'aria-label': stars === 1 ? '1 star of 3' : `${stars} stars of 3`, title: stars === 1 ? '1 star' : `${stars} stars` },
        ...[1, 2, 3].map((i) => h(i <= stars ? 'span.star.on' : 'span.star', '★')));
}

const pad2 = (n) => String(n).padStart(2, '0');
export function dateTime(iso) {
    const d = new Date(iso);
    return Number.isNaN(d.getTime()) ? '' : `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())} ${pad2(d.getHours())}:${pad2(d.getMinutes())}`;
}

export function date(iso) {
    return dateTime(iso).slice(0, 10);
}

export function relative(iso) {
    if (!iso) return 'Never';
    const when = new Date(iso);
    const now = new Date();
    const ago = now - when;
    if (ago < 60000) return 'Just now';
    if (ago < 3600000) return `${Math.floor(ago / 60000)} min ago`;
    const hm = `${pad2(when.getHours())}:${pad2(when.getMinutes())}`;
    if (when.toDateString() === now.toDateString()) return `Today ${hm}`;
    const yesterday = new Date(now);
    yesterday.setDate(now.getDate() - 1);
    if (when.toDateString() === yesterday.toDateString()) return `Yesterday ${hm}`;
    return date(iso);
}

/** Time modes (TimeOption). */
export const TIME_OPTIONS = [0, 1, 2, 3, 5, 10].map((minutes) => ({ value: minutes, label: minutes === 0 ? 'No time limit' : `${minutes} min` }));
export const ATOM_COUNTS = [3, 4, 5, 6, 7, 8];
/** "10×10". */
export const sizeText = (n) => `${n}×${n}`;
/** Board sizes for a <select> (web only: 6×6 to 15×15; 8×8 is the classic board). */
export const SIZE_OPTIONS = Array.from({ length: MAX_SIZE - MIN_SIZE + 1 }, (_, i) => MIN_SIZE + i)
    .map((n) => ({ value: n, label: sizeText(n) }));
/** Atom counts for a new random game on an n×n board, for a <select>. */
export const atomOptions = (n) => randomAtomChoices(n).map((k) => ({ label: String(k), value: k }));
/** A small "10×10" tag next to a game's name; nothing for the classic 8×8 board unless `always`. */
export const sizeTag = (n, always = false) => (n === SIZE && !always ? null : h('span.size-tag', { title: `${sizeText(n)} board` }, sizeText(n)));
export const minutesToMs = (minutes) => (minutes ? minutes * 60000 : null);

/** Inline SVG icons (stand-ins for Segoe Fluent Icons). */
export function icon(name) {
    const paths = {
        settings: 'M12 15.5a3.5 3.5 0 1 1 0-7 3.5 3.5 0 0 1 0 7Zm7.4-2.5a7.6 7.6 0 0 0 0-2l2.1-1.6-2-3.5-2.5 1a7.4 7.4 0 0 0-1.7-1l-.4-2.6h-4l-.4 2.6c-.6.3-1.2.6-1.7 1l-2.5-1-2 3.5L4.6 11a7.6 7.6 0 0 0 0 2l-2.1 1.6 2 3.5 2.5-1c.5.4 1.1.7 1.7 1l.4 2.6h4l.4-2.6c.6-.3 1.2-.6 1.7-1l2.5 1 2-3.5-2.1-1.6Z',
        add: 'M15 12a4 4 0 1 0-6 0M5 20c0-3 3-5 7-5M19 15v6M16 18h6',
        sound: 'M4 9h4l5-4v14l-5-4H4zM16 9a4 4 0 0 1 0 6M18.5 6.5a8 8 0 0 1 0 11',
        mute: 'M4 9h4l5-4v14l-5-4H4zM17 9l5 6M22 9l-5 6',
        music: 'M9 18V6l11-2v12M9 18a3 3 0 1 1-3-3 3 3 0 0 1 3 3Zm11-2a3 3 0 1 1-3-3 3 3 0 0 1 3 3Z',
        next: 'M5 5l9 7-9 7zM17 5v14',
        sync: 'M20 11a8 8 0 0 0-14.3-4.9L4 8M4 4v4h4M4 13a8 8 0 0 0 14.3 4.9L20 16M20 20v-4h-4',
        globe: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Zm-9 9h18M12 3c2.5 2.5 3.8 5.5 3.8 9s-1.3 6.5-3.8 9c-2.5-2.5-3.8-5.5-3.8-9S9.5 5.5 12 3Z',
        person: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 9c0-4 3-6 7-6s7 2 7 6',
        edit: 'M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4',
        delete: 'M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13M10 11v6M14 11v6',
        play: 'M7 5l12 7-12 7z',
        star: 'M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z',
        library: 'M4 4h4v16H4zM10 4h4v16h-4zM16.5 5.2l3.8 1-3.9 14.6-3.8-1z',
        reset: 'M4 12a8 8 0 1 0 2.3-5.7L4 8.6M4 4v4.6h4.6',
    };
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('class', 'icon');
    svg.setAttribute('aria-hidden', 'true');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', paths[name] ?? '');
    svg.append(path);
    return svg;
}
