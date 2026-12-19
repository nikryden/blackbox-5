// Web Worker for the admin's norms page (assets/admin.js): runs the solver on one game code at a time, off the page's
// thread. Message in: { code }. Message out: { code, result, ms } (computeNorm in core/solver.js) or { code, error }.
import { computeNormOfCode } from './core/solver.js';

self.onmessage = (event) => {
    const { code } = event.data;
    const started = performance.now();
    try {
        const result = computeNormOfCode(code);
        self.postMessage({ code, result, ms: Math.round(performance.now() - started) });
    } catch (error) {
        self.postMessage({ code, error: String(error?.message ?? error) });
    }
};
