// Plays one game (GameViewModel / GameView.xaml). When the game ends, the play is recorded in the library
// (random games are saved then) and, when signed in, sent to the online service.
import { SoundEffect } from '../audio/catalog.js';
import { Layout, clampRandomAtoms } from '../core/layout.js';
import { RayOutcome } from '../core/raytracer.js';
import { GameOutcome, GameSession } from '../core/session.js';
import { starsFor, threeStarScore } from '../core/stars.js';
import { GameOrigin, best, bestFor, topPlays } from '../library.js';
import { createBoard } from '../board-view.js';
import { TIMED_TIP, TIPS, nextTipIndex } from '../looks.js';
import {
    SIZE_OPTIONS, TIME_OPTIONS, atomOptions, atomsText, button, confirm, copyText, dateTime, duration, field, fill, h, icon, leaderList,
    leaderRow, minutesToMs, normText, originText, prompt, select, sizeText, sortSwitch, starsTag, timeLimitText, toast,
} from '../ui.js';

const LOW_TIME_MS = 30000;
const TICK_FROM_SECONDS = 10;
let timedTipShown = false; // the timed-game tip once per visit

/** The tip toast at the start of a game (web only): the next tip each time, or the timed-game tip first. */
function showTip(app, timed) {
    const s = app.library.settings;
    if (s.showTips === false) return;
    let text;
    if (timed && !timedTipShown) {
        timedTipShown = true;
        text = TIMED_TIP;
    } else {
        s.tipIndex = nextTipIndex(s.tipIndex);
        text = TIPS[s.tipIndex];
        app.save();
    }
    toast(h('span', h('strong', 'Tip: '), text), {
        ms: 15000,
        actions: [
            { label: 'Next tip', onClick: () => showTip(app, false) },
            { label: "Don't show tips", onClick: () => { s.showTips = false; app.save(); toast('Tips are off. Turn them on again in Settings, under Look.'); } },
        ],
    });
}

/** After a wrong check, like GameViewModel.WrongCheckText: "2 atoms are in the wrong place: +10 points. Move them and check again." */
export function wrongCheckText(check) {
    const one = check.wrongCount === 1;
    return `${one ? '1 atom is' : `${check.wrongCount} atoms are`} in the wrong place: +${check.penalty} points. Move ${one ? 'it' : 'them'} and check again.`;
}

export function gamePage(app, layout, game, timeLimitMs) {
    const { library, sounds, online } = app;
    const settings = library.settings;
    const session = new GameSession(layout, timeLimitMs);
    const { cellIndex, portCount } = layout.geometry;
    const cellCount = layout.size * layout.size;
    const player = library.currentPlayer;
    let latest = null;
    let lastTickSecond = -1;
    let finished = false;

    const fallback = (name) => (name && name.trim() ? name : 'unknown');
    function describeBests(g) {
        if (!g) return null;
        const mine = bestFor(g, player);
        const record = best(g);
        const mineText = mine ? `Your best: ${mine.score} points in ${duration(mine.durationMs)}` : null;
        if (!record || record === mine || String(record.player).toLowerCase() === player.toLowerCase()) return mineText;
        const recordText = `Record: ${record.score} points by ${fallback(record.player)}`;
        return mineText ? `${mineText} · ${recordText}` : recordText;
    }

    // ----- board -----
    const board = createBoard({ size: layout.size, onFire: fire, onCell: toggleGuess, onMark: toggleMark });
    /** Cells the player marked as empty (notes only: not scored, not sent anywhere). Web only. */
    const marks = new Set();
    let markMode = false;

    // ----- side panel -----
    const title = h('h1.page-title', game?.name ?? 'Random game');
    const subtitle = game
        ? [sizeText(layout.size), atomsText(layout.count), originText(game.origin), normText(game), timeLimitText(timeLimitMs)].filter(Boolean).join(' · ')
        : `${sizeText(layout.size)} · ${atomsText(layout.count)} · ${timeLimitText(timeLimitMs)}`;
    const previousBest = describeBests(game);
    // Stars (web only): a game with a norm gives one to three stars per solve.
    const norm = game?.norm ?? null;
    const starsBefore = norm ? starsFor(bestFor(game, player)?.score, norm) : 0;
    const starGoal = norm
        ? h('p.muted.small.m2.star-goal', starsTag(starsBefore), ' ',
            `Solve with ${norm} points or less for ★★, ${threeStarScore(norm)} or less for ★★★.`)
        : null;

    const scoreValue = h('div.stat-value', '0');
    const guessValue = h('div.stat-value', `0 / ${layout.count}`);
    const clockValue = h('div.stat-value', '0:00');
    const stats = h('section.card.stats3',
        h('div', h('span.field-label', 'Points'), scoreValue),
        h('div', h('span.field-label', 'Guesses'), guessValue),
        h('div', h('span.field-label', timeLimitMs ? 'Time left' : 'Time'), clockValue));

    const markToggle = h('button.toggle.mark-toggle', {
        type: 'button', 'aria-pressed': 'false',
        title: 'When on, clicking a cell marks it as empty instead of placing an atom. Right-click a cell does the same.',
    }, '✕ Mark empty');
    markToggle.addEventListener('click', () => {
        markMode = !markMode;
        markToggle.setAttribute('aria-pressed', String(markMode));
        markToggle.classList.toggle('on', markMode);
        refresh();
    });
    const checkButton = button('Check answer', checkAnswer, 'accent big block');
    const checkMessage = h('p.warning-text.strong', { hidden: true, role: 'status' });
    const playing = h('div.mt16',
        h('p.muted', 'Click a number on the rim to fire a ray (1 point). Click cells to mark where you think the atoms are. When every atom is marked, check your answer: each atom in the wrong place costs 5 points and you play on.'),
        h('div.row.mb8', markToggle, h('span.muted.small', 'Cross out cells you know are empty (or right-click them). Free.')),
        checkMessage,
        checkButton,
        button('Give up', async () => {
            if (!session.isOver && await confirm('Give up', 'Give up and reveal the atoms?')) finish(session.giveUp());
        }, 'block', { class: 'mt8' }));

    const resultCard = h('section.card.mt16', { hidden: true });
    const rewardBanner = h('section.card.compact.mt16.reward-banner', { hidden: true, role: 'status' });
    const topCard = h('section.card.compact.mt16', { hidden: true });

    // Sound and music toggles (top right, like the app).
    const soundToggle = h('button.toggle', { type: 'button', title: 'Sound effects on/off', 'aria-label': 'Sound' });
    const renderSound = () => fill(soundToggle, icon(settings.soundEnabled ? 'sound' : 'mute'), settings.soundEnabled ? 'Sound' : 'Muted');
    soundToggle.addEventListener('click', () => { settings.soundEnabled = !settings.soundEnabled; renderSound(); app.save(); });
    renderSound();
    const musicToggle = h('button.toggle', { type: 'button', title: 'Background music on/off', 'aria-label': 'Music' }, icon('music'), 'Music');
    const nextTrack = h('button.toggle', { type: 'button', title: 'Next track', 'aria-label': 'Next track', onclick: () => sounds.nextTrack() }, icon('next'));
    const renderMusic = () => {
        musicToggle.classList.toggle('off', !settings.musicEnabled);
        nextTrack.disabled = !settings.musicEnabled;
    };
    musicToggle.addEventListener('click', () => { settings.musicEnabled = !settings.musicEnabled; sounds.updateMusic(); renderMusic(); app.save(); });
    renderMusic();

    const side = h('aside.side',
        h('div.row.side-top',
            h('a.btn.link.back-link.grow-left', { href: app.url('/play'), 'data-link': '' }, '‹ Menu'),
            sounds.musicTrackCount > 0 ? [musicToggle, nextTrack] : null,
            soundToggle),
        title,
        h('p.muted.m2', subtitle),
        h('p.muted.m2', icon('person'), ' ', h('span.strong.text', player)),
        previousBest ? h('p.muted.m2', previousBest) : null,
        starGoal,
        stats, playing, resultCard, rewardBanner, topCard);

    const el = h('div.play-page', board.el, side);

    // ----- play -----
    function fire(port) {
        const ray = session.fire(port);
        if (!ray) {
            tick();
            return;
        }
        sounds.play(ray.outcome === RayOutcome.Hit ? SoundEffect.Hit : ray.outcome === RayOutcome.Reflection ? SoundEffect.Reflection : SoundEffect.Detour);
        refresh();
    }

    function toggleGuess(c) {
        if (markMode) {
            toggleMark(c);
            return;
        }
        const i = cellIndex(c);
        const hadMark = marks.has(i);
        if (hadMark) marks.delete(i);
        if (session.toggleGuess(c)) {
            sounds.play(session.guesses.has(cellIndex(c)) ? SoundEffect.PlaceAtom : SoundEffect.RemoveAtom);
            refresh();
        } else {
            if (hadMark) marks.add(i);
            tick();
        }
    }

    function toggleMark(c) {
        const i = cellIndex(c);
        if (session.isOver || session.guesses.has(i)) {
            tick();
            return;
        }
        if (marks.has(i)) marks.delete(i);
        else marks.add(i);
        refresh();
    }

    function refresh() {
        board.showMarkers(session.markers);
        const full = session.guesses.size >= layout.count;
        for (let i = 0; i < cellCount; i++) {
            const guessed = session.guesses.has(i);
            board.setCell(i, guessed ? 'guess' : '', !session.isOver, !guessed && full && !markMode);
            board.setMark(i, marks.has(i));
        }
        for (let port = 1; port <= portCount; port++) board.setPortEnabled(port, session.canFire(port));
        scoreValue.textContent = String(session.score);
        guessValue.textContent = `${session.guesses.size} / ${layout.count}`;
        checkButton.disabled = !session.canCheck;
        updateClock();
    }

    function checkAnswer() {
        if (!session.canCheck) return;
        const check = session.check();
        if (check.result) {
            finish(check.result);
            return;
        }
        sounds.play(SoundEffect.Failed);
        checkMessage.textContent = wrongCheckText(check);
        checkMessage.hidden = false;
        refresh();
    }

    function tick() {
        if (!finished && session.updateClock()) {
            finish(session.result);
            return;
        }
        updateClock();
    }

    function updateClock() {
        const remaining = session.remainingMs;
        if (remaining !== null) {
            const seconds = Math.ceil(Math.max(0, remaining) / 1000);
            clockValue.textContent = duration(seconds * 1000);
            clockValue.classList.toggle('danger-text', !finished && remaining <= LOW_TIME_MS);
            if (!finished && seconds <= TICK_FROM_SECONDS && seconds > 0 && seconds !== lastTickSecond) {
                lastTickSecond = seconds;
                sounds.play(SoundEffect.Tick);
            }
        } else {
            clockValue.textContent = duration(Math.floor(session.elapsedMs / 1000) * 1000);
        }
    }

    const timer = setInterval(tick, 200);

    // ----- the end -----
    function finish(result) {
        if (finished) return;
        finished = true;
        clearInterval(timer);
        if (result.outcome === GameOutcome.Solved) sounds.play(SoundEffect.Solved);
        else if (result.outcome === GameOutcome.TimedOut) sounds.play(SoundEffect.TimeUp);

        // Reveal the board.
        marks.clear();
        for (let i = 0; i < cellCount; i++) {
            board.setMark(i, false);
            const state = result.correct.has(i) ? 'correct' : result.wrong.has(i) ? 'wrong' : result.missed.has(i) ? 'missed' : '';
            board.setCell(i, state, false);
        }
        board.setAllPortsEnabled(false);

        // Save: random games join the library when finished; every play is recorded.
        game ??= library.getOrAddRandom(layout);
        const recordBefore = best(game);
        const mineBefore = bestFor(game, player);
        const play = library.recordPlay(game, {
            playedAt: new Date().toISOString(), player, outcome: result.outcome, score: result.score,
            durationMs: result.durationMs, timeLimitMs, raysFired: result.raysFired,
        });
        app.save();
        online.scoreFinished(game, play, session.firedPorts, session.guessNames(), session.wrongCheckNames());
        latest = play;

        const beats = (before) => result.isSolved && (!before || result.score < before.score || (result.score === before.score && result.durationMs < before.durationMs));
        const newRecord = beats(recordBefore);
        const newPersonalBest = beats(mineBefore);
        const resultTitle = { Solved: 'Solved!', TimedOut: "Time's up" }[result.outcome] ?? 'Game over';
        const reveal = 'Green atoms were right, red crosses were wrong and amber atoms were not found (5 points each).';
        const message = {
            Solved: `You found all ${atomsText(layout.count)} using ${result.raysFired} ${result.raysFired === 1 ? 'ray' : 'rays'}.`
                + (session.penaltyScore > 0 ? ` Wrong atoms at checks added ${session.penaltyScore} points.` : ''),
            TimedOut: `The time limit ran out. ${reveal}`,
        }[result.outcome] ?? reveal;
        const bestText = newRecord
            ? (recordBefore ? 'New record for this game!' : 'First solve of this game!')
            : newPersonalBest
                ? (mineBefore ? `New personal best! Record: ${recordBefore.score} points by ${fallback(recordBefore.player)}`
                    : `Your first solve, ${player}! Record: ${recordBefore.score} points by ${fallback(recordBefore.player)}`)
                : describeBests(game);

        title.textContent = game.name;
        playing.hidden = true;
        checkMessage.hidden = true;
        const savedAs = h('p', `Saved in your library as "${game.name}"`);
        let newSize = layout.size;
        let newAtoms = clampRandomAtoms(layout.count, newSize);
        const newAtomField = h('div');
        const renderNewAtoms = () => fill(newAtomField, field('Atoms',
            select(atomOptions(newSize), newAtoms, (v) => (newAtoms = v), { 'aria-label': 'Atoms for new game' })));
        renderNewAtoms();
        const stars = norm && result.isSolved ? starsFor(result.score, norm) : 0;
        const starsText = {
            1: `Solved. ${norm} points or less (the norm) gives ★★.`,
            2: `At or under the norm (${norm}). ${threeStarScore(norm)} points or less gives ★★★.`,
            3: `Three stars: ${threeStarScore(norm)} points or less, well under the norm (${norm})!`,
        }[stars];
        const keptStars = starsBefore > stars ? ` You still have ${starsBefore} stars from before.` : '';
        let newMinutes = TIME_OPTIONS.find((o) => minutesToMs(o.value) === timeLimitMs)?.value ?? settings.timeLimitMinutes;
        fill(resultCard,
            h(`div.result-title.${result.isSolved ? 'success-text' : 'warning-text'}`, resultTitle),
            h('p.muted', message),
            h('div.grid2',
                h('div', h('span.field-label', 'Final score'), h('div.big-value', `${result.score} points`)),
                h('div', h('span.field-label', 'Time'), h('div.big-value', duration(result.durationMs)))),
            stars ? h('div.result-stars.mt10', starsTag(stars, '.big'), h('span', starsText + keptStars)) : null,
            bestText ? h('p.success-text.strong.mt10', bestText) : null,
            h('div.divider',
                savedAs,
                h('div.row', h('span.muted.grow', 'Game code: ', h('code.text', Layout.formatCode(game.code))),
                    button('Copy', () => copyText(Layout.formatCode(game.code)), 'link small')),
                button('Rename', async () => {
                    const name = await prompt('Rename game', 'New name for this game:', game.name, (t) => library.validateName(t, game));
                    if (!name) return;
                    library.rename(game, name);
                    app.save();
                    online.gameRenamed(game);
                    title.textContent = game.name;
                    savedAs.textContent = `Saved in your library as "${game.name}"`;
                }, 'link back-link')),
            nextBlock(),
            button('Play this game again', () => app.play(layout, game, timeLimitMs), 'block', { class: 'mt8' }),
            game.origin !== GameOrigin.Random ? null : h('div.card.compact.mt12.inner',
                h('div.strong.mb8', 'New random game'),
                h('div.grid2',
                    field('Board', select(SIZE_OPTIONS, newSize, (v) => {
                        newSize = v;
                        newAtoms = clampRandomAtoms(newAtoms, newSize);
                        renderNewAtoms();
                    }, { 'aria-label': 'Board size for new game' })),
                    newAtomField),
                field('Time mode', select(TIME_OPTIONS, newMinutes, (v) => (newMinutes = v), { 'aria-label': 'Time mode for new game' })),
                button('Play new random game', () => {
                    settings.randomBoardSize = newSize;
                    settings.randomAtomCount = newAtoms;
                    settings.timeLimitMinutes = newMinutes;
                    app.save();
                    app.playRandom(newAtoms, minutesToMs(newMinutes), newSize);
                }, 'block')),
            h('a.btn.block.mt8', {
                href: app.url(`/library/${game.id}`), 'data-link': '',
                onclick: (e) => { if (!app.requireAccount('The game library')) { e.preventDefault(); e.stopPropagation(); } },
            }, app.isGuest ? '🔒 Open in library' : 'Open in library'));
        resultCard.hidden = false;
        updateClock();
        buildLeaderboard();
    }

    /** "Play next game": the next library game this player has not played (or not solved). Like GameViewModel.FindNextGame. */
    function nextBlock() {
        if (game.origin === GameOrigin.Puzzle) return nextPuzzleBlock();
        const next = library.nextToPlay(game, player);
        if (next) {
            return h('div.mt12',
                button(app.isGuest ? '🔒 Play next game ›' : 'Play next game ›', () => {
                    if (app.requireAccount('Play next game')) app.play(Layout.parse(next.code), next, timeLimitMs);
                }, app.isGuest ? 'big block' : 'accent big block'),
                h('p.muted.small.mt4.ellipsis', `Next up: ${next.name}`));
        }
        const text = library.playableGames().some((g) => g !== game)
            ? 'You have solved every game in your library.'
            : 'There are no other games in your library yet.';
        return h('div.mt12',
            h('p.strong.m0', text),
            h('a.btn.link.back-link', { href: app.url('/editor'), 'data-link': '' }, 'Create a game ›'));
    }

    /** After a puzzle: the next one of this board size not solved yet (or under three stars). */
    function nextPuzzleBlock() {
        const nextButton = button('Next puzzle ›', async () => {
            nextButton.disabled = true;
            try {
                const next = await app.puzzles.next(layout.size, game.code);
                if (next) app.play(Layout.parse(next.code), app.puzzles.gameOf(next), timeLimitMs);
                else app.navigate(`/puzzles?size=${layout.size}`);
            } catch {
                toast('The puzzles could not be loaded. Check the connection and try again.');
            } finally {
                nextButton.disabled = false;
            }
        }, 'accent big block');
        // Guests play puzzles too; the score only counts online with an account.
        const guestNote = app.isGuest ? h('p.muted.small', 'Your stars stay in this browser. ',
            h('a', { href: app.url(`/login?next=${encodeURIComponent(`/puzzles?size=${layout.size}`)}`) }, 'Sign in'),
            app.boot.registrationOpen ? [' or ', h('a', { href: app.url('/register') }, 'create a free account')] : null,
            ' to be on the leaderboards and earn rewards.') : null;
        return h('div.mt12', guestNote, nextButton,
            h('a.btn.link.back-link', { href: app.url(`/puzzles?size=${layout.size}`), 'data-link': '' }, `All ${sizeText(layout.size)} puzzles ›`));
    }

    // ----- Top 10 of this game -----
    function buildLeaderboard() {
        if (!game || game.plays.length === 0 || !game.plays.some((p) => p.outcome === 'Solved')) {
            topCard.hidden = true;
            return;
        }
        const order = settings.leaderboardOrder;
        const byTime = order === 'Time';
        const rows = topPlays(game, order, 10).map((p, i) => rowFor(p, i + 1));
        let own = null;
        if (latest?.outcome === 'Solved' && !rows.some((r) => r.isLatest)) {
            const place = topPlays(game, order, Infinity).indexOf(latest) + 1;
            own = rowFor(latest, place);
        }
        fill(topCard,
            h('div.row.head-row', h('span.strong.grow', 'Top 10'), sortSwitch(byTime, (t) => {
                settings.leaderboardOrder = t ? 'Time' : 'Points';
                app.save();
                buildLeaderboard();
            })),
            leaderList(rows, byTime),
            own ? [h('div.muted.center.ellipsis-row', '⋯'), h(`ol.leaders${byTime ? '.by-time' : ''}`, leaderRow(own))] : null);
        topCard.hidden = false;
    }

    function rowFor(p, rank) {
        return {
            rank, player: p.player, score: p.score, durationMs: p.durationMs,
            isCurrentPlayer: String(p.player).toLowerCase() === player.toLowerCase(), isLatest: p === latest,
            title: `Played ${dateTime(p.playedAt)} · ${timeLimitText(p.timeLimitMs)} · ${p.raysFired} rays`,
        };
    }

    const started = () => session.raysFired > 0 || session.guesses.size > 0;

    refresh();
    buildLeaderboard();
    showTip(app, timeLimitMs !== null && timeLimitMs !== undefined);

    return {
        el,
        title: game?.name ?? 'Random game',
        wantsMusic: true,
        /** Leaving a started game counts as giving up, so it is recorded. */
        async tryLeave() {
            if (finished || !started()) return true;
            if (!(await confirm('Leave game', 'This game is still running. Leave and count it as given up?'))) return false;
            finish(session.giveUp());
            return true;
        },
        onLeft() {
            clearInterval(timer);
        },
        /** Badges unlocked by this play (or shown now for another reason). */
        onUnlocked(badges) {
            fill(rewardBanner,
                h('div.strong.mb8', badges.length === 1 ? '🏅 Reward unlocked' : `🏅 ${badges.length} rewards unlocked`),
                badges.map((b) => h('p.m0', h('span.strong', b.title), h('span.muted', ` · ${b.description}`))),
                h('a.btn.link.small.back-link', { href: app.url('/rewards'), 'data-link': '' }, 'See all rewards ›'));
            rewardBanner.hidden = false;
        },
        /** The tab is closing: a started game is recorded as given up. */
        onUnload() {
            if (!finished && started()) finish(session.giveUp());
        },
    };
}
