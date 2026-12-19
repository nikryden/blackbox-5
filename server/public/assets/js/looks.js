// How the board looks and the tips shown when a game starts (web only; see docs/plan-web-game.md).
// No DOM here, so server/dev/test-js.mjs can check the lists.

/**
 * Detour markers. Both ends of a detour get the same symbol and the same colour (DETOUR_COLORS in board-view.js).
 * Shapes are CSS clip-paths; the other themes are text. Each theme has at least 30 symbols, enough for every detour
 * on a 15×15 board (60 ports). Shapes has 15: with 10 colours, shape + colour is still unique for 30 detours.
 */
export const DETOUR_THEMES = Object.freeze({
    numbers: { label: 'Numbers', kind: 'number', symbols: [] },
    shapes: {
        label: 'Shapes', kind: 'shape', symbols: [
            ['circle(48%)', 'circle'],
            ['polygon(50% 4%, 96% 90%, 4% 90%)', 'triangle'],
            ['inset(10%)', 'square'],
            ['polygon(50% 0, 100% 50%, 50% 100%, 0 50%)', 'diamond'],
            ['polygon(50% 0%, 61% 35%, 98% 35%, 68% 57%, 79% 91%, 50% 70%, 21% 91%, 32% 57%, 2% 35%, 39% 35%)', 'star'],
            ['polygon(25% 6%, 75% 6%, 100% 50%, 75% 94%, 25% 94%, 0% 50%)', 'hexagon'],
            ['polygon(35% 0, 65% 0, 65% 35%, 100% 35%, 100% 65%, 65% 65%, 65% 100%, 35% 100%, 35% 65%, 0 65%, 0 35%, 35% 35%)', 'plus'],
            ['polygon(4% 10%, 96% 10%, 50% 96%)', 'down triangle'],
            ['polygon(50% 0%, 100% 38%, 82% 100%, 18% 100%, 0% 38%)', 'pentagon'],
            ['polygon(20% 0%, 50% 30%, 80% 0%, 100% 20%, 70% 50%, 100% 80%, 80% 100%, 50% 70%, 20% 100%, 0% 80%, 30% 50%, 0% 20%)', 'cross'],
            ['polygon(0% 30%, 55% 30%, 55% 4%, 100% 50%, 55% 96%, 55% 70%, 0% 70%)', 'arrow'],
            ['polygon(50% 0, 100% 50%, 100% 90%, 50% 40%, 0 90%, 0 50%)', 'chevron'],
            ['polygon(0 4%, 50% 42%, 100% 4%, 100% 96%, 50% 58%, 0 96%)', 'bow tie'],
            ['inset(32% 0)', 'bar'],
            ['polygon(50% 0, 100% 45%, 85% 45%, 85% 100%, 15% 100%, 15% 45%, 0 45%)', 'house'],
        ],
    },
    animals: {
        label: 'Animals', kind: 'text', symbols: [
            ['🦊', 'fox'], ['🐸', 'frog'], ['🐼', 'panda'], ['🐙', 'octopus'], ['🦁', 'lion'], ['🐧', 'penguin'],
            ['🐢', 'turtle'], ['🦉', 'owl'], ['🐝', 'bee'], ['🦋', 'butterfly'], ['🐬', 'dolphin'], ['🐨', 'koala'],
            ['🐯', 'tiger'], ['🦄', 'unicorn'], ['🐞', 'ladybird'], ['🦀', 'crab'], ['🐳', 'whale'], ['🐰', 'rabbit'],
            ['🦒', 'giraffe'], ['🐘', 'elephant'], ['🦔', 'hedgehog'], ['🐌', 'snail'], ['🦜', 'parrot'], ['🐷', 'pig'],
            ['🐮', 'cow'], ['🐵', 'monkey'], ['🦓', 'zebra'], ['🐻', 'bear'], ['🐱', 'cat'], ['🐶', 'dog'],
        ],
    },
    food: {
        label: 'Food', kind: 'text', symbols: [
            ['🍎', 'apple'], ['🍌', 'banana'], ['🍇', 'grapes'], ['🍓', 'strawberry'], ['🍒', 'cherries'], ['🍑', 'peach'],
            ['🍍', 'pineapple'], ['🥝', 'kiwi'], ['🍉', 'watermelon'], ['🍋', 'lemon'], ['🍊', 'orange'], ['🍐', 'pear'],
            ['🥥', 'coconut'], ['🥭', 'mango'], ['🫐', 'blueberries'], ['🍈', 'melon'], ['🥑', 'avocado'], ['🍅', 'tomato'],
            ['🌽', 'corn'], ['🥕', 'carrot'], ['🍆', 'aubergine'], ['🥦', 'broccoli'], ['🌶️', 'chilli'], ['🥜', 'peanuts'],
            ['🍄', 'mushroom'], ['🥨', 'pretzel'], ['🍩', 'doughnut'], ['🍪', 'cookie'], ['🧁', 'cupcake'], ['🍰', 'cake'],
        ],
    },
    space: {
        label: 'Space', kind: 'text', symbols: [
            ['🌍', 'Earth'], ['🌙', 'crescent moon'], ['☀️', 'sun'], ['⭐', 'star'], ['🪐', 'planet'], ['🚀', 'rocket'],
            ['🛸', 'flying saucer'], ['☄️', 'comet'], ['🌌', 'galaxy'], ['🛰️', 'satellite'], ['👽', 'alien'], ['🌑', 'new moon'],
            ['🌕', 'full moon'], ['🌠', 'shooting star'], ['🔭', 'telescope'], ['🌞', 'sun face'], ['🌛', 'moon face'],
            ['🌟', 'glowing star'], ['✨', 'sparkles'], ['👾', 'space monster'], ['🤖', 'robot'], ['🌗', 'half moon'],
            ['⚡', 'lightning'], ['🔥', 'fire'], ['💫', 'spinning star'], ['🧑‍🚀', 'astronaut'], ['🌋', 'volcano'],
            ['🧭', 'compass'], ['💎', 'crystal'], ['🌀', 'cyclone'],
        ],
    },
    letters: {
        label: 'Letters', kind: 'text', symbols: [
            ...'ABCDEFGHIJKLMNOPQRSTUVWXYZ'.split('').map((c) => [c, c]),
            ['Δ', 'delta'], ['Σ', 'sigma'], ['Ω', 'omega'], ['Ψ', 'psi'],
        ],
    },
});

export const DEFAULT_DETOUR_THEME = 'numbers';

/**
 * The marker for detour n in a theme: { kind: 'number'|'shape'|'text', value, name }.
 * Numbers (and unknown themes) give the number itself.
 */
export function detourSymbol(theme, n) {
    const t = DETOUR_THEMES[theme];
    if (!t || t.kind === 'number' || t.symbols.length === 0) return { kind: 'number', value: String(n), name: String(n) };
    const [value, name] = t.symbols[(Math.max(1, n) - 1) % t.symbols.length];
    return { kind: t.kind, value, name };
}

/**
 * Atom styles for the player's guesses (and the editor). The reveal keeps its own colours: green = right,
 * amber = not found, so there is no green or amber style.
 */
export const ATOM_STYLES = Object.freeze({
    classic: 'Classic (teal)',
    sapphire: 'Sapphire',
    amethyst: 'Amethyst',
    ruby: 'Ruby',
    pearl: 'Pearl',
    graphite: 'Graphite',
    neon: 'Neon',
    rainbow: 'Rainbow (a colour per cell)',
});

export const DEFAULT_ATOM_STYLE = 'classic';

/** Rainbow style: the hue of a cell, so that cells next to each other (also above and diagonally) differ clearly. */
export const rainbowHue = (col, row) => (col * 67 + row * 151) % 360;

/** Tips for the toast at the start of a game, shown in turn. */
export const TIPS = Object.freeze([
    'A hit (H) means the ray ran straight into an atom. It does not say how far in: fire from the side to find out.',
    'A reflection (R) at once, right at the edge, means an atom sits diagonally next to the cell where the ray comes in.',
    'A ray turns 90° when it passes diagonally next to an atom: it turns away from the atom.',
    'A ray that goes straight across and out the far side means its line and both lines next to it are empty.',
    'A ray heading for the gap between two atoms that have one empty cell between them is sent straight back: a reflection.',
    'The two ends of a detour get the same colour and symbol. Both ports are used, so you only pay for one ray.',
    'Every ray costs 1 point, whatever it does. An atom in the wrong place at a check costs 5, so a ray is often cheaper than a guess.',
    'A wrong check only tells you how many atoms are wrong, never which. You play on, so move some and check again.',
    'Right-click a cell (or turn on "Mark empty") to cross out cells you know are empty. Marks are free.',
    'Hover over a used port to see what its ray did and where it came out.',
    'Lowest score wins. When time runs out or you give up, every atom not found costs 5 points.',
    'You can change the detour symbols and the colour of your atoms in Settings, under Look.',
]);

export const TIMED_TIP = 'This game is timed. Atoms you have not found when the time runs out cost 5 points each, so check before the clock hits 0.';

/** The tip after `index` (wraps around). */
export function nextTipIndex(index) {
    return (Number.isInteger(index) && index >= 0 ? index + 1 : 0) % TIPS.length;
}
