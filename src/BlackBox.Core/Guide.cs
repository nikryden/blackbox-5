namespace BlackBox.Core;

/// <summary>What the player does in a step of the how-to-play guide.</summary>
public enum GuideStepKind
{
    /// <summary>The atoms are shown; the player fires <see cref="GuideStep.TargetPort"/> to see a rule at work.</summary>
    Ray,

    /// <summary>The atoms are hidden; the player finds them like in a real game.</summary>
    Puzzle,

    /// <summary>The summary at the end.</summary>
    Finish,
}

/// <summary>One step of the interactive how-to-play guide.</summary>
/// <param name="Done">Shown after the target port was fired (ray steps).</param>
public sealed record GuideStep(
    string Title,
    string Text,
    GuideStepKind Kind,
    Layout Layout,
    int TargetPort = 0,
    RayOutcome? Expected = null,
    string Done = "");

/// <summary>
/// The steps of the how-to-play guide. The web game has the same list in
/// server/public/assets/js/core/guide.js: change both together.
/// </summary>
public static class Guide
{
    private static Layout Atoms(params string[] names) => Layout.From(names.Select(ParseCell));

    private static Cell ParseCell(string name) => new(char.ToUpperInvariant(name[0]) - 'A', name[1] - '1');

    public static IReadOnlyList<GuideStep> Steps { get; } =
    [
        new("Fire a ray",
            "Atoms are hidden in the 8 × 8 box. The numbers around it are ports: click one to send a ray straight in. " +
            "In this guide you can see the atoms; in a real game they are hidden. Click port 2.",
            GuideStepKind.Ray, Atoms("D5"), 2, RayOutcome.Detour,
            "The ray met nothing and came out at port 23. Both ends get the same number and colour: that is a detour. " +
            "Every ray you fire costs 1 point, whatever it does."),
        new("Hit",
            "A ray that runs straight into an atom is absorbed and never comes out. Click port 5.",
            GuideStepKind.Ray, Atoms("D5"), 5, RayOutcome.Hit,
            "The ray hit the atom, so the port shows H. A hit costs 1 point."),
        new("Deflection",
            "When an atom is diagonally ahead of a ray, the ray turns 90° away from it. Click port 4.",
            GuideStepKind.Ray, Atoms("D5"), 4, RayOutcome.Detour,
            "The atom was diagonally ahead, so the ray turned up and came out at port 30. " +
            "Where a detour comes out tells you how it was turned."),
        new("Reflection",
            "With atoms diagonally ahead on both sides, the ray turns right round. Click port 12.",
            GuideStepKind.Ray, Atoms("C5", "E5"), 12, RayOutcome.Reflection,
            "The ray came back out of port 12, where it went in, so the port shows R. A reflection costs 1 point."),
        new("Reflection at the edge",
            "An atom on the rim of the box, right beside the cell where a ray enters, sends the ray back before it gets in. Click port 2.",
            GuideStepKind.Ray, Atoms("A3"), 2, RayOutcome.Reflection,
            "The atom at A3 is beside the entry cell A2, so the ray was reflected at once. " +
            "A reflection with no way back tells you an atom is close to the edge."),
        new("Find the atom",
            "Now one atom is hidden. Fire rays to work out where it is, click that cell to mark your guess, then press Check answer. " +
            "Every ray costs 1 point. If your guess is wrong when you check, it costs 5 points and you look again. The lowest score wins.",
            GuideStepKind.Puzzle, Atoms("F3")),
        new("You're ready",
            "A real game hides 3 to 8 atoms and works the same way. Every ray you fire costs 1 point. " +
            "Mark one guess per atom, then check your answer: each atom in the wrong place costs 5 points and you play on, " +
            "and the atoms are only shown when all are right. If you give up or the time runs out, each atom not found costs 5 points. " +
            "Choose a time mode if you want a countdown.",
            GuideStepKind.Finish, Layout.Empty),
    ];
}
