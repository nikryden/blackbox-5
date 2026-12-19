// Settings (SettingsViewModel / SettingsView.xaml): players (or the account when signed in), online, music and
// the sound for each game event. Changes are saved at once.
import { SoundEffect, defaultFor, effectDescription, effectTitle, soundName } from '../audio/catalog.js';
import { BuiltInSound } from '../audio/synth.js';
import { applyLooks, detourColor, detourLabel } from '../board-view.js';
import { ATOM_STYLES, DETOUR_THEMES, rainbowHue } from '../looks.js';
import { button, confirm, fill, field, h, icon, info, prompt, select } from '../ui.js';
import { syncBar } from './syncbar.js';

export function settingsPage(app) {
    const { library, sounds, online } = app;
    const s = library.settings;

    // ----- players / account -----
    const playersCard = h('section.card');
    function renderPlayers() {
        if (app.user) {
            fill(playersCard,
                h('h2.section-title', 'Account'),
                h('p', 'Signed in as ', h('strong', app.user.username), '. Your scores and the games you make are shared online.'),
                h('div.row', h('a.btn', { href: app.url('/account') }, 'Account settings'),
                    h('span.muted.small', 'Password, e-mail, two-factor authentication and signed-in apps.')));
            return;
        }
        fill(playersCard,
            h('div.row.head-row', h('h2.section-title.grow.m0', 'Players'),
                button([icon('add'), 'Add player'], async () => {
                    const name = await prompt('Add player', 'Name of the new player:', '', (t) => library.validatePlayerName(t), 40);
                    if (!name) return;
                    library.addPlayer(name);
                    app.save();
                    renderPlayers();
                }, 'small', { 'aria-label': 'Add player' })),
            h('p.muted.small', 'Scores are saved under the player who is playing. Switch player here or on the start screen.'),
            library.players.map((name) => {
                const current = name === library.currentPlayer;
                return h('div.list-row',
                    h('div.grow', h('strong', name), current ? h('span.tag', 'playing') : null),
                    current ? null : button('Play as', () => { library.selectPlayer(name); app.save(); renderPlayers(); }, 'small', { 'aria-label': `Play as ${name}` }),
                    button(icon('edit'), async () => {
                        const newName = await prompt('Rename player', `New name for ${name}. Their scores keep their new name.`, name,
                            (t) => library.validatePlayerName(t, name), 40);
                        if (!newName || newName === name) return;
                        library.renamePlayer(name, newName);
                        app.save();
                        renderPlayers();
                    }, 'small', { title: 'Rename', 'aria-label': `Rename ${name}` }),
                    button(icon('delete'), async () => {
                        if (!(await confirm('Remove player', `Remove ${name} from the player list? Their scores stay in the game history.`))) return;
                        library.removePlayer(name);
                        app.save();
                        renderPlayers();
                    }, 'small', { title: 'Remove', 'aria-label': `Remove ${name}`, disabled: library.players.length <= 1 }));
            }));
    }
    renderPlayers();

    // ----- online -----
    let onlineCard = null;
    if (app.boot.accounts) {
        onlineCard = app.user
            ? h('section.card',
                h('h2.section-title', 'Online'),
                h('p', h('span.success-text', '● Connected. '), 'Your plays and the games you make are sent to the server; leaderboards show everyone.'),
                syncBar(app))
            : h('section.card',
                h('h2.section-title', 'Online'),
                h('p.muted', 'You are playing as a guest: your games and scores stay in this browser. Sign in or create an account to share them and to use the same account in the BlackBox app.'),
                h('div.row', h('a.btn.accent', { href: app.url('/login?next=%2Fsettings') }, 'Sign in'),
                    app.boot.registrationOpen ? h('a.btn', { href: app.url('/register') }, 'Create account') : null));
    }

    // ----- look (web only): atom style, detour markers, tips -----
    const preview = h('div.look-preview', { 'aria-hidden': 'true' });
    function renderPreview() {
        const grid = h('div.board-grid');
        for (let i = 0; i < 5; i++) {
            const c = h('span.cell', { dataset: { state: 'guess' } }, h('span.atom'));
            c.style.setProperty('--hue', String(rainbowHue(i, i)));
            grid.append(c);
        }
        for (let n = 1; n <= 5; n++) {
            const label = h('span.label');
            const port = h('span.port.detour', h('span.disc'), label);
            port.style.setProperty('--detour', detourColor(n));
            detourLabel(label, n, s.detourTheme);
            grid.append(port);
        }
        fill(preview, grid);
    }
    const changeLook = (key) => (v) => { s[key] = v; applyLooks(s); renderPreview(); app.save(); };
    const tipsOn = h('input', { type: 'checkbox', checked: s.showTips !== false });
    tipsOn.addEventListener('change', () => { s.showTips = tipsOn.checked; app.save(); });
    const lookCard = h('section.card',
        h('h2.section-title', 'Look'),
        h('div.grid2',
            field('Your atoms', select(Object.entries(ATOM_STYLES).map(([value, label]) => ({ label, value })), s.atomStyle ?? 'classic',
                changeLook('atomStyle'), { 'aria-label': 'Atom style' })),
            field('Detour markers', select(Object.entries(DETOUR_THEMES).map(([value, t]) => ({ label: t.label, value })), s.detourTheme ?? 'numbers',
                changeLook('detourTheme'), { 'aria-label': 'Detour markers' }))),
        preview,
        h('p.muted.small.mt4', 'Both ends of a detour get the same colour and symbol. After a game, right atoms are still green and missed atoms amber.'),
        h('label.check.mt10', tipsOn, 'Show a tip when a game starts'));
    renderPreview();

    // ----- music -----
    let listening = false;
    const musicVolumeText = h('span.muted.pct');
    const musicSlider = h('input', { type: 'range', min: 0, max: 100, step: 5, value: Math.round((s.musicVolume ?? 0.3) * 100), 'aria-label': 'Music volume' });
    const listen = button([icon('music'), 'Listen'], () => {
        listening = !listening;
        listen.setAttribute('aria-pressed', String(listening));
        sounds.setMusicWanted(listening);
    }, 'small', { title: 'Play the music here while you set the volume', 'aria-label': 'Listen to music', 'aria-pressed': 'false' });
    const musicOn = h('input', { type: 'checkbox', checked: s.musicEnabled, disabled: sounds.musicTrackCount === 0 });
    const renderMusic = () => {
        musicVolumeText.textContent = `${musicSlider.value}%`;
        musicSlider.disabled = listen.disabled = !s.musicEnabled;
    };
    musicSlider.addEventListener('input', () => { s.musicVolume = Number(musicSlider.value) / 100; sounds.musicVolumeChanged(); renderMusic(); app.save(); });
    musicOn.addEventListener('change', () => {
        s.musicEnabled = musicOn.checked;
        sounds.updateMusic();
        if (!s.musicEnabled && listening) listen.click();
        renderMusic();
        app.save();
    });
    renderMusic();
    const count = sounds.musicTrackCount;
    const musicCard = h('section.card.two-col',
        h('div',
            h('h2.section-title', 'Music'),
            h('label.check', musicOn, 'Play background music during games'),
            h('p.muted.small.mt4', count === 0 ? 'No music on this server.' : count === 1 ? '1 track. It plays while you play a game.' : `${count} tracks, played in random order while you play a game.`)),
        h('div.pad-top', h('span.field-label', 'Music volume'), h('div.row.slider-row', musicSlider, musicVolumeText, listen)));

    // ----- sound effects -----
    const masterText = h('span.muted.pct');
    const master = h('input', { type: 'range', min: 0, max: 100, step: 5, value: Math.round(s.soundVolume * 100), 'aria-label': 'Master volume' });
    master.addEventListener('input', () => { s.soundVolume = Number(master.value) / 100; masterText.textContent = `${master.value}%`; app.save(); });
    masterText.textContent = `${master.value}%`;
    const soundsOn = h('input', { type: 'checkbox', checked: s.soundEnabled });
    const effectsEl = h('div.effects');
    soundsOn.addEventListener('change', () => { s.soundEnabled = soundsOn.checked; renderEffects(); app.save(); });

    function sourceOf(effect) {
        return s.sounds?.[effect]?.source ?? `builtin:${defaultFor(effect)}`;
    }
    function volumeOf(effect) {
        return Math.round((s.sounds?.[effect]?.volume ?? 1) * 100);
    }
    function apply(effect, source, volume) {
        s.sounds ??= {};
        if (source === `builtin:${defaultFor(effect)}` && volume === 100) delete s.sounds[effect];
        else s.sounds[effect] = { source, volume: volume / 100 };
        sounds.reload(source);
        app.save();
    }

    function effectRow(effect) {
        const standard = defaultFor(effect);
        const current = sourceOf(effect);
        const options = [
            { label: `${soundName(standard)} (standard)`, value: `builtin:${standard}` },
            ...Object.values(BuiltInSound).filter((b) => b !== standard).map((b) => ({ label: soundName(b), value: `builtin:${b}` })),
            ...(current.startsWith('file:') ? [{ label: `Your file: ${sounds.displayName(current)}`, value: current }] : []),
            { label: 'No sound', value: 'none' },
        ];
        const volume = h('input', { type: 'range', min: 0, max: 100, step: 5, value: volumeOf(effect), 'aria-label': `Volume for ${effectTitle(effect)}` });
        const volumeText = h('span.muted.small.pct', `${volume.value}%`);
        const preview = () => sounds.preview(sourceOf(effect), s.soundVolume * Number(volume.value) / 100);
        const choose = select(options, current, (v) => { apply(effect, v, Number(volume.value)); preview(); renderEffects(); },
            { 'aria-label': `Sound for ${effectTitle(effect)}` });
        volume.addEventListener('input', () => { volumeText.textContent = `${volume.value}%`; apply(effect, sourceOf(effect), Number(volume.value)); });
        const file = h('input', { type: 'file', accept: 'audio/*,.mp3,.wav,.m4a,.aac,.ogg,.webm', hidden: true });
        file.addEventListener('change', async () => {
            const chosen = file.files?.[0];
            if (!chosen) return;
            try {
                const source = await sounds.importFile(effect, chosen);
                apply(effect, source, Number(volume.value));
                preview();
                renderEffects();
                sounds.deleteUnusedFiles();
            } catch (e) {
                await info("Can't use this file", e.message);
            }
        });
        const customised = current !== `builtin:${standard}` || Number(volume.value) !== 100;
        const disabled = !s.soundEnabled;
        for (const control of [choose, volume]) control.disabled = disabled;
        return h('div.effect-row',
            h('div', h('div.strong', effectTitle(effect)), h('div.muted.small', effectDescription(effect))),
            choose,
            h('div.row.slider-row', volume, volumeText),
            h('div.row.nowrap',
                button(icon('play'), preview, 'small', { title: 'Play', 'aria-label': `Play ${effectTitle(effect)}`, disabled }),
                button('Your file…', () => file.click(), 'small', { 'aria-label': `Choose file for ${effectTitle(effect)}`, disabled }),
                button(icon('reset'), () => { apply(effect, `builtin:${standard}`, 100); renderEffects(); sounds.deleteUnusedFiles(); }, 'small',
                    { title: 'Back to the standard sound', 'aria-label': `Reset ${effectTitle(effect)}`, disabled: disabled || !customised }),
                file));
    }

    function renderEffects() {
        master.disabled = !s.soundEnabled;
        fill(effectsEl, Object.values(SoundEffect).map(effectRow));
    }
    renderEffects();

    const effectsCard = h('section.card',
        h('div.row.head-row', h('h2.section-title.grow.m0', 'Sound effects'),
            button('Reset all sounds', async () => {
                if (!(await confirm('Reset sounds', 'Use the standard sound for every effect?'))) return;
                s.sounds = {};
                app.save();
                renderEffects();
                sounds.deleteUnusedFiles();
            }, 'link small')),
        h('div.two-col.mt4',
            h('div', h('label.check', soundsOn, 'Play sound effects'),
                h('p.muted.small.mt4', 'Pick a sound for each event, or use your own sound file (MP3, WAV, M4A, AAC or OGG). Choosing a sound plays it.')),
            h('div', h('span.field-label', 'Master volume'), h('div.row.slider-row', master, masterText))),
        effectsEl);

    const el = h('div.page.settings-page',
        h('a.btn.link.back-link', { href: app.url('/play'), 'data-link': '' }, '‹ Menu'),
        h('h1.page-title', 'Settings'),
        h('p.muted.mb20', 'Changes are saved automatically.'),
        h('div.stack', playersCard, onlineCard, lookCard, musicCard, effectsCard));

    return {
        el,
        title: 'Settings',
        onLeft() {
            sounds.setMusicWanted(false);
            sounds.deleteUnusedFiles();
        },
    };
}
