// Port of src/BlackBox.Core/Guide.cs: the steps of the interactive how-to-play guide. Change both together
// (tests/BlackBox.Core.Tests/GuideTests.cs and server/dev/test-js.mjs check that they agree).
import { parseCell } from './board.js';
import { Layout } from './layout.js';
import { RayOutcome } from './raytracer.js';

export const GuideStepKind = Object.freeze({ Ray: 'Ray', Puzzle: 'Puzzle', Finish: 'Finish' });

const atoms = (...names) => Layout.from(names.map(parseCell));

/** @type {ReadonlyArray<{title: string, text: string, kind: string, layout: Layout, targetPort?: number, expected?: string, done?: string}>} */
export const GUIDE_STEPS = Object.freeze([
    {
        title: 'Fire a ray',
        text: 'Atoms are hidden in the 8 × 8 box. The numbers around it are ports: click one to send a ray straight in. '
            + 'In this guide you can see the atoms; in a real game they are hidden. Click port 2.',
        kind: GuideStepKind.Ray, layout: atoms('D5'), targetPort: 2, expected: RayOutcome.Detour,
        done: 'The ray met nothing and came out at port 23. Both ends get the same number and colour: that is a detour. '
            + 'Every ray you fire costs 1 point, whatever it does.',
    },
    {
        title: 'Hit',
        text: 'A ray that runs straight into an atom is absorbed and never comes out. Click port 5.',
        kind: GuideStepKind.Ray, layout: atoms('D5'), targetPort: 5, expected: RayOutcome.Hit,
        done: 'The ray hit the atom, so the port shows H. A hit costs 1 point.',
    },
    {
        title: 'Deflection',
        text: 'When an atom is diagonally ahead of a ray, the ray turns 90° away from it. Click port 4.',
        kind: GuideStepKind.Ray, layout: atoms('D5'), targetPort: 4, expected: RayOutcome.Detour,
        done: 'The atom was diagonally ahead, so the ray turned up and came out at port 30. '
            + 'Where a detour comes out tells you how it was turned.',
    },
    {
        title: 'Reflection',
        text: 'With atoms diagonally ahead on both sides, the ray turns right round. Click port 12.',
        kind: GuideStepKind.Ray, layout: atoms('C5', 'E5'), targetPort: 12, expected: RayOutcome.Reflection,
        done: 'The ray came back out of port 12, where it went in, so the port shows R. A reflection costs 1 point.',
    },
    {
        title: 'Reflection at the edge',
        text: 'An atom on the rim of the box, right beside the cell where a ray enters, sends the ray back before it gets in. Click port 2.',
        kind: GuideStepKind.Ray, layout: atoms('A3'), targetPort: 2, expected: RayOutcome.Reflection,
        done: 'The atom at A3 is beside the entry cell A2, so the ray was reflected at once. '
            + 'A reflection with no way back tells you an atom is close to the edge.',
    },
    {
        title: 'Find the atom',
        text: 'Now one atom is hidden. Fire rays to work out where it is, click that cell to mark your guess, then press Check answer. '
            + 'Every ray costs 1 point. If your guess is wrong when you check, it costs 5 points and you look again. The lowest score wins.',
        kind: GuideStepKind.Puzzle, layout: atoms('F3'),
    },
    {
        title: "You're ready",
        text: 'A real game hides 3 to 8 atoms and works the same way. Every ray you fire costs 1 point. '
            + 'Mark one guess per atom, then check your answer: each atom in the wrong place costs 5 points and you play on, '
            + 'and the atoms are only shown when all are right. If you give up or the time runs out, each atom not found costs 5 points. '
            + 'Choose a time mode if you want a countdown.',
        kind: GuideStepKind.Finish, layout: Layout.empty,
    },
]);
