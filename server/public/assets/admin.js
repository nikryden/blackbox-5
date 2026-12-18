// BlackBox admin: confirmation for dangerous actions, the 2FA QR code and the norms (solver in a Web Worker).
// No inline scripts (strict CSP).
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });

    const qr = document.getElementById('qr');
    if (qr && window.QRCode) {
        new window.QRCode(qr, { text: qr.dataset.uri, width: 200, height: 200, correctLevel: window.QRCode.CorrectLevel.M });
    }

    const norms = document.getElementById('norms');
    if (norms) {
        setUpMissingNorms(norms);
    }
    document.querySelectorAll('button[data-norm-one]').forEach(setUpOneNorm);
});

/**
 * The solver (assets/js/norm-worker.js) for one game at a time. run(code) resolves with the worker's answer
 * ({ code, result, ms } or { code, error }), or null once stop() was called.
 */
function solver(url) {
    const worker = new Worker(url, { type: 'module' });
    let pending = null;
    const settle = (value) => {
        const p = pending;
        pending = null;
        p?.resolve(value);
    };
    worker.onmessage = (event) => settle(event.data);
    worker.onerror = (event) => {
        event.preventDefault();
        const p = pending;
        pending = null;
        p?.reject(new Error('The solver could not start: ' + (event.message || 'Web Worker error')));
    };
    return {
        run(code) {
            return new Promise((resolve, reject) => {
                pending = { resolve, reject };
                worker.postMessage({ code });
            });
        },
        stop() {
            worker.terminate();
            settle(null);
        },
    };
}

/** fetch for the admin's JSON endpoints: a sign-in that ran out sends the login page, which is not JSON. */
async function adminJson(url, options = {}) {
    const response = await fetch(url, { credentials: 'same-origin', ...options });
    const type = response.headers.get('Content-Type') || '';
    if (!type.includes('json')) {
        throw new Error(response.ok ? 'Signed out? Reload the page and sign in again.' : `The server answered ${response.status} ${response.statusText}.`);
    }
    const data = await response.json();
    if (!response.ok) {
        throw new Error(data.detail || data.title || `The server answered ${response.status}.`);
    }
    return data;
}

function storeNorms(panel, mode, results) {
    return adminJson(panel.dataset.storeUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': panel.dataset.csrf },
        body: JSON.stringify({ mode, results }),
    });
}

/** "norm 11 (M 4, difficulty 2)", "not fair" or "undecided". `kept`: a booklet or hand-set norm that stays. */
function describeNorm(result, kept = null) {
    if (result.fair === true) {
        const facts = `M ${result.normRays}, difficulty ${result.difficulty}`;
        return kept ? `fair (${facts}); the ${kept} norm stays` : `norm ${result.norm} (${facts})`;
    }
    return result.fair === false ? 'not fair' : 'undecided (out of steps)';
}

const games = (n) => (n === 1 ? '1 game' : `${n} games`);
const seconds = (ms) => (ms < 10000 ? (ms / 1000).toFixed(1) : Math.round(ms / 1000)) + ' s';

/** The "Compute missing norms" panel: asks for a batch of games, solves them one by one, saves the batch, again. */
function setUpMissingNorms(panel) {
    const start = panel.querySelector('[data-start]');
    const stop = panel.querySelector('[data-stop]');
    const max = panel.querySelector('select[name=max]');
    const status = panel.querySelector('[data-status]');
    const progress = panel.querySelector('[data-progress]');
    const log = panel.querySelector('[data-log]');
    let running = null;

    const addLine = (text, className = '') => {
        const li = document.createElement('li');
        li.textContent = text;
        li.className = className;
        log.prepend(li);
        while (log.children.length > 300) log.lastElementChild.remove();
    };

    const run = async () => {
        const job = { solver: solver(panel.dataset.worker), stopped: false };
        running = job;
        start.disabled = true;
        max.disabled = true;
        stop.disabled = false;
        const skip = []; // codes the solver failed on: not asked for again in this run
        let done = 0;
        let saved = 0;
        let total = null;
        try {
            while (!job.stopped) {
                const query = new URLSearchParams({ max: max.value });
                if (skip.length > 0) query.set('skip', skip.join(','));
                const batch = await adminJson(`${panel.dataset.missingUrl}?${query}`);
                if (total === null) {
                    total = batch.left;
                    progress.max = Math.max(1, total);
                    progress.hidden = false;
                }
                if (batch.games.length === 0) break;
                const results = [];
                for (const game of batch.games) {
                    status.textContent = `Game ${done + 1} of ${total}: ${game.name} (${game.size}×${game.size}, ${game.atoms} atoms)…`;
                    const answer = await job.solver.run(game.code);
                    if (answer === null) break; // stopped
                    const label = `${game.name} · ${game.size}×${game.size} · ${game.atoms} atoms`;
                    if (answer.error) {
                        skip.push(game.code);
                        addLine(`${label}: failed (${answer.error})`, 'failed');
                        continue;
                    }
                    results.push({ code: game.code, ...answer.result });
                    done++;
                    progress.value = done;
                    addLine(`${label}: ${describeNorm(answer.result, game.kept)} · ${seconds(answer.ms)}`, answer.result.fair === true ? '' : 'unfair');
                }
                if (results.length > 0) {
                    status.textContent = `Saving ${games(results.length)}…`;
                    saved += (await storeNorms(panel, 'missing', results)).saved;
                }
            }
            status.textContent = job.stopped
                ? `Stopped: ${games(saved)} saved.`
                : `Done: ${games(saved)} saved${skip.length > 0 ? `, ${skip.length} failed` : ''}. Reload the page for the new counts.`;
        } catch (error) {
            status.textContent = `Stopped: ${error.message} (${games(saved)} saved)`;
        } finally {
            job.solver.stop();
            running = null;
            start.disabled = false;
            max.disabled = false;
            stop.disabled = true;
        }
    };

    start.addEventListener('click', () => {
        if (!running) run();
    });
    stop.addEventListener('click', () => {
        if (!running) return;
        running.stopped = true;
        running.solver.stop(); // the game being solved is dropped; the rest of the batch is still saved
        stop.disabled = true;
    });
    window.addEventListener('beforeunload', (event) => {
        if (running) event.preventDefault();
    });
}

/** The game page's "Compute norm" button: solves this one game and saves it (mode "recompute"). */
function setUpOneNorm(button) {
    button.addEventListener('click', async () => {
        if (button.dataset.confirm && !window.confirm(button.dataset.confirm)) return;
        const status = button.parentElement.querySelector('[data-norm-status]');
        const work = solver(button.dataset.worker);
        button.disabled = true;
        status.textContent = 'Computing… (a big board can take minutes)';
        try {
            const answer = await work.run(button.dataset.code);
            if (answer.error) throw new Error(answer.error);
            await storeNorms(button, 'recompute', [{ code: button.dataset.code, ...answer.result }]);
            status.textContent = `${describeNorm(answer.result, button.dataset.kept)} · ${seconds(answer.ms)}. Reloading…`;
            window.location.reload();
        } catch (error) {
            status.textContent = error.message;
            button.disabled = false;
        } finally {
            work.stop();
        }
    });
}
