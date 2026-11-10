// Port of src/BlackBox.Core/Audio/SoundSynth.cs: the game's sound effects made from code (44.1 kHz mono, -1..1).
export const SAMPLE_RATE = 44100;

export const BuiltInSound = Object.freeze({
    ArrowImpact: 'ArrowImpact', Explosion: 'Explosion', PingPong: 'PingPong', Laser: 'Laser', BlipUp: 'BlipUp',
    BlipDown: 'BlipDown', Tick: 'Tick', Chime: 'Chime', WahWah: 'WahWah', Buzzer: 'Buzzer', Sparkle: 'Sparkle',
});

/** True for the sounds made here (the arrow impact is a recorded file). */
export const canRender = (sound) => sound !== BuiltInSound.ArrowImpact && sound in BuiltInSound;

/** @returns {Float32Array} */
export function render(sound) {
    const samples = {
        Explosion, PingPong, Laser,
        BlipUp: () => blip(660, 990, 0.07),
        BlipDown: () => blip(520, 330, 0.07),
        Tick: click, Chime: fanfare, WahWah: wahWah, Buzzer: buzzer, Sparkle: sparkle,
    }[sound]?.();
    if (!samples) throw new RangeError(`${sound} is not synthesized.`);
    fadeEdges(samples);
    // Sustained, buzzy sounds are perceived much louder than short ones, so they get a lower peak.
    normalize(samples, ['Tick', 'BlipUp', 'BlipDown'].includes(sound) ? 0.45 : ['WahWah', 'Buzzer'].includes(sound) ? 0.5 : sound === 'Laser' ? 0.7 : 0.9);
    return samples;
}

/** Small seeded random generator (the C# version uses System.Random with a seed). */
function seeded(seed) {
    let a = seed >>> 0;
    return () => {
        a = (a + 0x6D2B79F5) >>> 0;
        let t = a;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

const fresh = (seconds) => new Float32Array(Math.floor(seconds * SAMPLE_RATE));
const at = (sample) => sample / SAMPLE_RATE;
const envelope = (t, attack, decay) => (t < attack ? t / attack : Math.exp(-(t - attack) / decay));
const triangle = (phase) => 4 * Math.abs(((phase / (2 * Math.PI)) % 1) - 0.5) - 1;
const saw = (phase) => 2 * ((phase / (2 * Math.PI)) % 1) - 1;

/** Crack of high noise, a rumbling low-passed noise tail, and a falling sub thump. */
function Explosion() {
    const buffer = fresh(1.1);
    const random = seeded(1234);
    let low = 0, lower = 0, thumpPhase = 0;
    for (let i = 0; i < buffer.length; i++) {
        const t = at(i);
        const noise = random() * 2 - 1;
        const cutoff = 3500 * Math.exp(-t * 5) + 120;
        const a = 1 - Math.exp((-2 * Math.PI * cutoff) / SAMPLE_RATE);
        low += a * (noise - low);
        lower += a * (low - lower);
        const rumble = lower * 3.2 * envelope(t, 0.004, 0.32);
        const crack = noise * envelope(t, 0.001, 0.025) * 0.8;
        thumpPhase += (2 * Math.PI * (30 + 70 * Math.exp(-t * 9))) / SAMPLE_RATE;
        const thump = Math.sin(thumpPhase) * envelope(t, 0.003, 0.18) * 0.9;
        buffer[i] = Math.tanh(rumble + crack + thump);
    }
    return buffer;
}

/** A light ball bouncing: three short "tok"s getting closer together and quieter. */
function PingPong() {
    const buffer = fresh(0.6);
    const random = seeded(77);
    for (const [start, volume, pitch] of [[0, 1.0, 1.0], [0.21, 0.6, 1.04], [0.35, 0.33, 1.08]]) {
        const first = Math.floor(start * SAMPLE_RATE);
        for (let i = first; i < buffer.length; i++) {
            const t = at(i - first);
            if (t > 0.12) break;
            const body = Math.sin(2 * Math.PI * 1250 * pitch * t) * Math.exp(-t / 0.018)
                + 0.45 * Math.sin(2 * Math.PI * 2650 * pitch * t) * Math.exp(-t / 0.009)
                + 0.25 * Math.sin(2 * Math.PI * 520 * pitch * t) * Math.exp(-t / 0.03);
            const clickNoise = (random() * 2 - 1) * Math.exp(-t / 0.0015) * 0.6;
            buffer[i] += (body + clickNoise) * volume;
        }
    }
    return buffer;
}

/** "Pew": a fast falling sweep with a bit of wobble and a short echo. */
function Laser() {
    const buffer = fresh(0.5);
    let phase = 0;
    for (let i = 0; i < buffer.length; i++) {
        const t = at(i);
        phase += (2 * Math.PI * (1600 * Math.exp(-t * 7) + 180 + 25 * Math.sin(2 * Math.PI * 28 * t))) / SAMPLE_RATE;
        const tone = Math.sin(phase) + 0.3 * Math.sin(3 * phase) + 0.15 * Math.sin(5 * phase);
        buffer[i] = tone * envelope(t, 0.004, 0.11);
    }
    const delay = Math.floor(0.09 * SAMPLE_RATE);
    for (let i = buffer.length - 1; i >= delay; i--) buffer[i] += buffer[i - delay] * 0.35;
    return buffer;
}

function blip(fromHz, toHz, seconds) {
    const buffer = fresh(seconds + 0.03);
    let phase = 0;
    for (let i = 0; i < buffer.length; i++) {
        const t = at(i);
        phase += (2 * Math.PI * (fromHz + (toHz - fromHz) * Math.min(1, t / seconds))) / SAMPLE_RATE;
        buffer[i] = triangle(phase) * envelope(t, 0.003, seconds / 3);
    }
    return buffer;
}

function click() {
    const buffer = fresh(0.04);
    for (let i = 0; i < buffer.length; i++) {
        const t = at(i);
        buffer[i] = Math.sin(2 * Math.PI * 2200 * t) * Math.exp(-t / 0.006);
    }
    return buffer;
}

/** Rising bell arpeggio C-E-G-C. */
function fanfare() {
    const buffer = fresh(1.3);
    const notes = [523.25, 659.25, 783.99, 1046.5];
    notes.forEach((hz, n) => addBell(buffer, n * 0.11, hz, n === notes.length - 1 ? 0.45 : 0.2, n === notes.length - 1 ? 1.0 : 0.8));
    return buffer;
}

/** A quick, high bell arpeggio G-C-E-G for a reward (higher and shorter than the victory chime). */
function sparkle() {
    const buffer = fresh(1.0);
    const notes = [1567.98, 2093.0, 2637.02, 3135.96];
    notes.forEach((hz, n) => addBell(buffer, n * 0.07, hz, n === notes.length - 1 ? 0.35 : 0.15, n === notes.length - 1 ? 1.0 : 0.7));
    return buffer;
}

/** Sad trombone-ish "wah wah wah-waaah". */
function wahWah() {
    const buffer = fresh(1.5);
    for (const [start, length, hz] of [[0, 0.28, 392], [0.3, 0.28, 370], [0.6, 0.28, 349], [0.9, 0.6, 330]]) {
        const first = Math.floor(start * SAMPLE_RATE);
        let phase = 0;
        for (let i = first; i < buffer.length; i++) {
            const t = at(i - first);
            if (t > length + 0.05) break;
            const vibrato = t > 0.12 && length > 0.4 ? 6 * Math.sin(2 * Math.PI * 6 * t) : 0;
            phase += (2 * Math.PI * (hz + vibrato)) / SAMPLE_RATE;
            const tone = saw(phase) * 0.6 + Math.sin(phase) * 0.4;
            const env = Math.min(1, t / 0.02) * (t < length ? 1 : Math.max(0, 1 - (t - length) / 0.05));
            const wah = 0.55 + 0.45 * Math.sin(Math.PI * Math.min(1, t / length));
            buffer[i] += tone * env * wah * 0.7;
        }
    }
    return buffer;
}

/** Two harsh buzzer blasts. */
function buzzer() {
    const buffer = fresh(0.75);
    for (let i = 0; i < buffer.length; i++) {
        const t = at(i);
        if (!(t < 0.3 || (t > 0.38 && t < 0.7))) continue;
        const local = t < 0.3 ? t : t - 0.38;
        const phase = 2 * Math.PI * 140 * t;
        const tone = saw(phase) * 0.6 + saw(phase * 1.01) * 0.4;
        const env = Math.min(1, local / 0.01) * Math.min(1, (0.3 - Math.min(local, 0.3)) / 0.02 + 0.001);
        buffer[i] = tone * env;
    }
    return buffer;
}

function addBell(buffer, start, hz, decay, volume) {
    const first = Math.floor(start * SAMPLE_RATE);
    for (let i = first; i < buffer.length; i++) {
        const t = at(i - first);
        const env = Math.min(1, t / 0.004) * Math.exp(-t / decay);
        if (env < 0.0005 && t > 0.05) break;
        const tone = Math.sin(2 * Math.PI * hz * t) + 0.35 * Math.sin(2 * Math.PI * hz * 2 * t) * Math.exp(-t / 0.08)
            + 0.15 * Math.sin(2 * Math.PI * hz * 3.01 * t) * Math.exp(-t / 0.05);
        buffer[i] += tone * env * volume;
    }
}

/** Short fades at both ends so sounds never start or stop with a click. */
function fadeEdges(samples) {
    const fadeIn = Math.min(Math.floor(samples.length / 4), Math.floor(SAMPLE_RATE / 2000));
    const fadeOut = Math.min(Math.floor(samples.length / 4), Math.floor(SAMPLE_RATE / 100));
    for (let i = 0; i < fadeIn; i++) samples[i] *= i / fadeIn;
    for (let i = 0; i < fadeOut; i++) samples[samples.length - 1 - i] *= i / fadeOut;
}

function normalize(samples, peak) {
    let max = 0;
    for (const s of samples) max = Math.max(max, Math.abs(s));
    if (max <= 0) return;
    const gain = peak / max;
    for (let i = 0; i < samples.length; i++) samples[i] *= gain;
}
