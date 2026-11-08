// Port of src/BlackBox/Services/SoundService.cs for the browser. Sound effects play through one AudioContext
// (opened on the first click, as browsers require), so they overlap and start at once. Synthesized sounds come
// from synth.js, the arrow impact is an MP3, and the player's own files are kept in IndexedDB.
// Background music plays random tracks while a game is on screen (and while "Listen" is on in Settings).
import { BuiltInSound, SAMPLE_RATE, canRender, render } from './synth.js';
import { MAX_CUSTOM_FILE_BYTES, SUPPORTED_EXTENSIONS, defaultFor, parseSource } from './catalog.js';

const DB_NAME = 'blackbox-sounds';
const STORE = 'files';

export class SoundService {
    #context = null;
    #buffers = new Map(); // source text -> Promise<AudioBuffer|null>
    #music = null;        // { audio, fade }
    #musicWanted = false;
    #lastTrack = null;

    /**
     * @param {() => object} settings the library settings (read live)
     * @param {string} assets URL of /assets
     * @param {string[]} tracks music file names in /assets/sounds/musik
     */
    constructor(settings, assets, tracks) {
        this.settings = settings;
        this.assets = assets;
        this.tracks = tracks;
    }

    get musicTrackCount() {
        return this.tracks.length;
    }

    /** Plays the sound chosen for an effect, if sound is on. */
    play(effect) {
        const s = this.settings();
        if (!s.soundEnabled) return;
        const custom = s.sounds?.[effect];
        const source = custom?.source ?? `builtin:${defaultFor(effect)}`;
        this.#playSource(source, s.soundVolume * (custom?.volume ?? 1));
    }

    /** Plays a sound for the settings page, even when sound effects are switched off. */
    preview(source, volume) {
        this.#playSource(source, volume);
    }

    /** A setting changed: forget the cached sound (a new file may have the same name). */
    reload(source) {
        this.#buffers.delete(source);
    }

    /**
     * Stores a sound file the player chose. Returns its source text ("file:name").
     * @throws {Error} with a message for the player when the file can't be used
     */
    async importFile(effect, file) {
        const extension = (file.name.match(/\.[^.]+$/)?.[0] ?? '').toLowerCase();
        if (!SUPPORTED_EXTENSIONS.includes(extension)) throw new Error(`Use an MP3, WAV, M4A, AAC, OGG or WEBM file.`);
        if (file.size > MAX_CUSTOM_FILE_BYTES) throw new Error('The file is larger than 10 MB.');
        const data = await file.arrayBuffer();
        try {
            await this.#ensureContext().decodeAudioData(data.slice(0));
        } catch {
            throw new Error('This file could not be played by the browser.');
        }
        const base = file.name.replace(/[^\w.\- ]+/g, '_').slice(-80);
        const name = `${effect}-${Date.now().toString(36)}-${base}`;
        await withStore('readwrite', (store) => store.put({ name: base, data }, name));
        this.#buffers.delete(`file:${name}`);
        return `file:${name}`;
    }

    /** The name to show for a player's file. */
    displayName(source) {
        const parsed = parseSource(source);
        return parsed?.kind === 'file' ? parsed.name.replace(/^[A-Za-z]+-[a-z0-9]+-/, '') : '';
    }

    /** Removes stored files that no effect uses any more. */
    async deleteUnusedFiles() {
        const used = new Set(Object.values(this.settings().sounds ?? {}).map((s) => parseSource(s.source)).filter((p) => p?.kind === 'file').map((p) => p.name));
        try {
            const keys = await withStore('readonly', (store) => store.getAllKeys());
            for (const key of keys) {
                if (!used.has(key)) await withStore('readwrite', (store) => store.delete(key));
            }
        } catch {
            // IndexedDB not available: nothing stored.
        }
    }

    // ----- music -----

    /** Whether a game is on screen (or Settings → Listen is on). */
    setMusicWanted(wanted) {
        this.#musicWanted = wanted;
        this.updateMusic();
    }

    /** Picks up the music on/off setting; the volume is read live. */
    updateMusic() {
        const play = this.#musicWanted && this.settings().musicEnabled && this.tracks.length > 0;
        if (play && !this.#music) this.#startMusic();
        else if (!play && this.#music) this.#stopMusic();
    }

    /** Fades out the current track and starts another random one. */
    nextTrack() {
        if (!this.#music) return;
        this.#stopMusic();
        this.updateMusic();
    }

    /** The music volume changed in Settings. */
    musicVolumeChanged() {
        if (this.#music && !this.#music.fading) this.#music.audio.volume = this.#musicVolume();
    }

    #musicVolume() {
        return Math.min(1, Math.max(0, this.settings().musicVolume ?? 0.3));
    }

    #pickTrack() {
        const choices = this.tracks.length > 1 ? this.tracks.filter((t) => t !== this.#lastTrack) : this.tracks;
        const track = choices[Math.floor(Math.random() * choices.length)];
        this.#lastTrack = track;
        return `${this.assets}/sounds/musik/${encodeURIComponent(track)}`;
    }

    #startMusic() {
        const audio = new Audio(this.#pickTrack());
        audio.volume = 0;
        const music = { audio, fading: true, timer: null };
        this.#music = music;
        audio.addEventListener('ended', () => {
            if (this.#music === music) {
                audio.src = this.#pickTrack();
                audio.play().catch(() => {});
            }
        });
        audio.addEventListener('error', () => {
            // A missing track: try another one later, but don't loop on errors.
            if (this.#music === music) this.#stopMusic();
        });
        audio.play().catch(() => {
            // Autoplay blocked until the next click: try again then.
            document.addEventListener('pointerdown', () => this.#music === music && audio.play().catch(() => {}), { once: true });
        });
        this.#fade(music, this.#musicVolume(), 1500, () => (music.fading = false));
    }

    #stopMusic() {
        const music = this.#music;
        this.#music = null;
        if (!music) return;
        music.fading = true;
        this.#fade(music, 0, 800, () => {
            music.audio.pause();
            music.audio.removeAttribute('src');
        });
    }

    #fade(music, target, ms, done) {
        clearInterval(music.timer);
        const start = music.audio.volume;
        const began = performance.now();
        music.timer = setInterval(() => {
            const k = Math.min(1, (performance.now() - began) / ms);
            music.audio.volume = Math.min(1, Math.max(0, start + (target - start) * k));
            if (k >= 1) {
                clearInterval(music.timer);
                done();
            }
        }, 50);
    }

    // ----- effects -----

    #ensureContext() {
        if (!this.#context) {
            const Context = window.AudioContext || window.webkitAudioContext;
            this.#context = new Context();
        }
        if (this.#context.state === 'suspended') this.#context.resume().catch(() => {});
        return this.#context;
    }

    async #playSource(source, volume) {
        if (source === 'none' || volume <= 0) return;
        let context;
        try {
            context = this.#ensureContext();
        } catch {
            return; // no audio in this browser
        }
        const buffer = await this.#load(source);
        if (!buffer) return;
        const node = context.createBufferSource();
        node.buffer = buffer;
        const gain = context.createGain();
        gain.gain.value = Math.min(1, Math.max(0, volume));
        node.connect(gain).connect(context.destination);
        node.start();
    }

    #load(source) {
        if (!this.#buffers.has(source)) {
            this.#buffers.set(source, this.#decode(source).catch(() => null));
        }
        return this.#buffers.get(source);
    }

    async #decode(source) {
        const parsed = parseSource(source);
        const context = this.#ensureContext();
        if (!parsed || parsed.kind === 'none') return null;
        if (parsed.kind === 'builtin') {
            if (canRender(parsed.sound)) {
                const samples = render(parsed.sound);
                const buffer = context.createBuffer(1, samples.length, SAMPLE_RATE);
                buffer.copyToChannel(samples, 0);
                return buffer;
            }
            if (parsed.sound === BuiltInSound.ArrowImpact) {
                const response = await fetch(`${this.assets}/sounds/arrow-impact.mp3`);
                return context.decodeAudioData(await response.arrayBuffer());
            }
            return null;
        }
        const stored = await withStore('readonly', (store) => store.get(parsed.name));
        return stored ? context.decodeAudioData(stored.data.slice(0)) : null;
    }
}

/** Runs one request on the sound file store. */
function withStore(mode, request) {
    return new Promise((resolve, reject) => {
        if (!window.indexedDB) {
            reject(new Error('IndexedDB is not available.'));
            return;
        }
        const open = indexedDB.open(DB_NAME, 1);
        open.onupgradeneeded = () => open.result.createObjectStore(STORE);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
            const db = open.result;
            const tx = db.transaction(STORE, mode);
            const req = request(tx.objectStore(STORE));
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error);
            tx.oncomplete = () => db.close();
        };
    });
}
