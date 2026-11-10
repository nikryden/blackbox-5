// The interactive how-to-play guide (GuideViewModel / GuideView.xaml): small boards that show one rule each,
// a hidden atom to find, and a summary. The steps are in core/guide.js. Nothing is saved or shared.
import { SoundEffect } from '../audio/catalog.js';
import { cellIndex } from '../core/board.js';
import { GUIDE_STEPS, GuideStepKind } from '../core/guide.js';
import { Layout } from '../core/layout.js';
import { RayOutcome } from '../core/raytracer.js';
import { GameSession } from '../core/session.js';
import { createBoard } from '../board-view.js';
import { button, fill, h } from '../ui.js';

/** What a ray did, e.g. "Port 7: detour, out at port 18." */
export function describeRay(ray) {
    if (ray.outcome === RayOutcome.Hit) return `Port ${ray.entry}: hit.`;
    if (ray.outcome === RayOutcome.Reflection) return `Port ${ray.entry}: reflection.`;
    return `Port ${ray.entry}: detour, out at port ${ray.exit}.`;
}

const ONE_ATOM = Layout.from([{ col: 0, row: 0 }]);

export function guidePage(app, startStep = 0) {
    const { sounds } = app;
    const board = createBoard({ onFire: fire, onCell: toggleGuess });

    let index = 0;
    let step = GUIDE_STEPS[0];
    let session = null;
    let doneText = null;   // ray steps: shown once the target port was fired
    let lastRay = null;    // ray steps: the last ray when trying other ports
    let result = null;     // puzzle: the checked answer
    let checkMessage = null; // puzzle: after a wrong check (the atom stays hidden)

    // ----- side panel -----
    const title = h('h1.page-title');
    const stepNumber = h('span.muted.small');
    const dots = GUIDE_STEPS.map((s, i) => h('button.guide-dot', {
        type: 'button', title: s.title, 'aria-label': `Step ${i + 1}: ${s.title}`, onclick: () => show(i),
    }, String(i + 1)));
    const text = h('p.guide-text');
    const body = h('div');

    const back = button('‹ Back', () => show(index - 1));
    const next = button('Next ›', () => show(index + 1), 'accent');
    const menu = h('a.btn', { href: app.url('/play'), 'data-link': '' }, 'Menu');

    const side = h('aside.side',
        h('div.row.side-top', h('a.btn.link.back-link.grow-left', { href: app.url('/play'), 'data-link': '' }, '‹ Menu')),
        h('span.field-label', 'How to play'),
        title,
        h('div.row.guide-progress.mt10', h('div.guide-dots.grow', dots), stepNumber),
        text,
        body,
        h('div.grid2.mt16.guide-nav', back, next, menu));

    const el = h('div.play-page', board.el, side);

    // ----- steps -----
    function show(i) {
        index = Math.max(0, Math.min(GUIDE_STEPS.length - 1, i));
        step = GUIDE_STEPS[index];
        session = new GameSession(step.layout.count > 0 ? step.layout : ONE_ATOM, null);
        doneText = null;
        lastRay = null;
        result = null;
        checkMessage = null;
        board.showPath([]);

        title.textContent = step.title;
        stepNumber.textContent = `Step ${index + 1} of ${GUIDE_STEPS.length}`;
        dots.forEach((d, n) => d.classList.toggle('current', n === index));
        text.textContent = step.text;
        back.disabled = index === 0;
        const last = index === GUIDE_STEPS.length - 1;
        next.hidden = last;
        menu.hidden = !last;
        if (last) app.online.guideFinished();
        render();
    }

    const isRay = () => step.kind === GuideStepKind.Ray;
    const isPuzzle = () => step.kind === GuideStepKind.Puzzle;

    function render() {
        board.showMarkers(session.markers);
        const full = session.guesses.size >= session.layout.count;
        for (let i = 0; i < 64; i++) {
            if (isRay()) {
                board.setCell(i, step.layout.atoms.some((a) => cellIndex(a) === i) ? 'atom' : '', false);
            } else if (isPuzzle() && !result) {
                const guessed = session.guesses.has(i);
                board.setCell(i, guessed ? 'guess' : '', guessed || !full);
            } else if (!isPuzzle()) {
                board.setCell(i, '', false);
            }
        }
        // Ray steps: only the port the step asks for, until it was fired; then any port.
        const waiting = isRay() && doneText === null;
        board.setTarget(waiting ? step.targetPort : null);
        for (let port = 1; port <= 32; port++) {
            board.setPortEnabled(port, step.kind !== GuideStepKind.Finish && !result && session.canFire(port)
                && (!waiting || port === step.targetPort));
        }
        renderBody();
    }

    function renderBody() {
        if (isRay()) {
            fill(body, doneText === null ? null : [
                h('section.card.mt16.guide-done',
                    h('div.success-text.strong.mb8', '✓ Well done'),
                    h('p.m0', doneText),
                    h('p.muted.small.mt10.m0', "The lit cells show the ray's path. Try other ports too, or press Next."),
                    lastRay ? h('p.guide-last.mt8.m0', lastRay) : null),
                button('Start this step again', () => show(index), 'link back-link', { class: 'mt8' }),
            ]);
        } else if (isPuzzle()) {
            const check = button('Check answer', checkAnswer, 'accent big block', { class: 'mt16' });
            check.disabled = !session.canCheck;
            fill(body,
                h('section.card.mt16.grid2',
                    h('div', h('span.field-label', 'Points'), h('div.stat-value', String(session.score))),
                    h('div', h('span.field-label', 'Guesses'), h('div.stat-value', `${session.guesses.size} / ${session.layout.count}`))),
                checkMessage && !result ? h('p.warning-text.strong.mt16.m0', { role: 'status' }, checkMessage) : null,
                result ? puzzleResult() : check);
        } else {
            const legend = (cls, label, t) => h('div.legend', h(`span.legend-dot.${cls}`, label), h('span.muted', t));
            fill(body,
                h('section.card.mt16',
                    legend('hit', 'H', 'Hit · 1 point'),
                    legend('reflection', 'R', 'Reflection · 1 point'),
                    legend('detour', '1', 'Detour · 1 point'),
                    legend('missed', '', 'Atom in the wrong place at a check, or not found · 5 points')),
                button('Play a game with 3 atoms', () => app.playRandom(3, null), 'accent big block', { class: 'mt16' }));
        }
    }

    function puzzleResult() {
        const rays = result.raysFired === 1 ? '1 ray' : `${result.raysFired} rays`;
        return h('section.card.mt16',
            h('div.result-title.guide-result.success-text', 'Found it!'),
            h('p.muted', `You found the atom with ${rays}: ${result.score} points. In a real game, fewer points is better.`),
            button('Try again', () => show(index)));
    }

    // ----- play -----
    function fire(port) {
        const ray = session.fire(port);
        if (!ray) return;
        sounds.play(ray.outcome === RayOutcome.Hit ? SoundEffect.Hit : ray.outcome === RayOutcome.Reflection ? SoundEffect.Reflection : SoundEffect.Detour);
        if (isRay()) {
            board.showPath(ray.path);
            if (doneText === null && port === step.targetPort) doneText = step.done;
            else lastRay = describeRay(ray);
        }
        render();
    }

    function toggleGuess(c) {
        if (!isPuzzle() || !session.toggleGuess(c)) return;
        sounds.play(session.guesses.has(cellIndex(c)) ? SoundEffect.PlaceAtom : SoundEffect.RemoveAtom);
        render();
    }

    function checkAnswer() {
        if (!session.canCheck) return;
        const check = session.check();
        if (!check.result) {
            sounds.play(SoundEffect.Failed);
            checkMessage = `Not quite: the atom is not there. That cost ${check.penalty} points. Fire more rays, move your guess and check again.`;
            render();
            return;
        }
        result = check.result;
        checkMessage = null;
        sounds.play(SoundEffect.Solved);
        for (let i = 0; i < 64; i++) {
            const state = result.correct.has(i) ? 'correct' : result.wrong.has(i) ? 'wrong' : result.missed.has(i) ? 'missed' : '';
            board.setCell(i, state, false);
        }
        render();
    }

    show(startStep);

    return { el, title: 'How to play' };
}
