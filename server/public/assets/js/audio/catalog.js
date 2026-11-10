// Port of src/BlackBox.Core/Audio/SoundCatalog.cs: game events, their standard sounds and names.
import { BuiltInSound } from './synth.js';

export const SoundEffect = Object.freeze({
    Hit: 'Hit', Reflection: 'Reflection', Detour: 'Detour', PlaceAtom: 'PlaceAtom', RemoveAtom: 'RemoveAtom',
    Tick: 'Tick', Solved: 'Solved', Failed: 'Failed', TimeUp: 'TimeUp', Achievement: 'Achievement',
});

export const SUPPORTED_EXTENSIONS = ['.mp3', '.wav', '.m4a', '.aac', '.ogg', '.webm'];
export const MAX_CUSTOM_FILE_BYTES = 10 * 1024 * 1024;

export function defaultFor(effect) {
    return {
        Hit: BuiltInSound.ArrowImpact, Reflection: BuiltInSound.PingPong, Detour: BuiltInSound.Laser,
        PlaceAtom: BuiltInSound.BlipUp, RemoveAtom: BuiltInSound.BlipDown, Tick: BuiltInSound.Tick,
        Solved: BuiltInSound.Chime, Failed: BuiltInSound.WahWah, TimeUp: BuiltInSound.Buzzer, Achievement: BuiltInSound.Sparkle,
    }[effect];
}

export function soundName(sound) {
    return {
        ArrowImpact: 'Arrow impact', Explosion: 'Explosion', PingPong: 'Ping-pong ball', Laser: 'Laser', BlipUp: 'Blip up',
        BlipDown: 'Blip down', Tick: 'Clock tick', Chime: 'Victory chime', WahWah: 'Sad trombone', Buzzer: 'Buzzer', Sparkle: 'Sparkle',
    }[sound] ?? sound;
}

export function effectTitle(effect) {
    return {
        Hit: 'Hit', Reflection: 'Reflection', Detour: 'Detour', PlaceAtom: 'Place a guess', RemoveAtom: 'Remove a guess',
        Tick: 'Countdown tick', Solved: 'Solved', Failed: 'Wrong atoms', TimeUp: "Time's up", Achievement: 'Reward',
    }[effect] ?? effect;
}

export function effectDescription(effect) {
    return {
        Hit: 'A ray runs into an atom',
        Reflection: 'A ray comes back where it entered',
        Detour: 'A ray comes out at another port',
        PlaceAtom: 'You mark a cell as an atom',
        RemoveAtom: 'You remove a mark',
        Tick: 'Each of the last 10 seconds in a timed game',
        Solved: 'You found all the atoms',
        Failed: 'You checked with wrong guesses',
        TimeUp: 'The time limit ran out',
        Achievement: 'You unlock a reward badge',
    }[effect] ?? '';
}

/** "builtin:Name", "file:name.mp3" or "none" (same text form as the app's settings). */
export function parseSource(text) {
    if (text === 'none') return { kind: 'none' };
    if (typeof text === 'string' && text.startsWith('builtin:') && text.slice(8) in BuiltInSound) return { kind: 'builtin', sound: text.slice(8) };
    if (typeof text === 'string' && text.startsWith('file:') && /^[^/\\]{1,120}$/.test(text.slice(5))) return { kind: 'file', name: text.slice(5) };
    return null;
}
