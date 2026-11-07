namespace BlackBox.Core;

public enum RayOutcome
{
    /// <summary>The ray ran straight into an atom.</summary>
    Hit,
    /// <summary>The ray came back out where it entered.</summary>
    Reflection,
    /// <summary>The ray left the box through a different port.</summary>
    Detour,
}

public sealed record RayResult(Port Entry, RayOutcome Outcome, Port? Exit, IReadOnlyList<Cell> Path);

/// <summary>
/// Traces rays using the standard Black Box rules:
/// <list type="bullet">
/// <item>An atom directly ahead absorbs the ray (hit).</item>
/// <item>An atom diagonally ahead turns the ray 90° away from it; atoms diagonally ahead on both sides send it back.</item>
/// <item>An atom diagonally next to the entry cell reflects the ray before it enters (edge reflection).</item>
/// <item>A ray that leaves through its own entry port is a reflection; any other exit is a detour.</item>
/// </list>
/// </summary>
public static class RayTracer
{
    public static RayResult Trace(Layout layout, Port entry)
    {
        Cell position = entry.Outside;
        Direction direction = entry.Inward;
        bool outsideAtStart = true;
        var path = new List<Cell>();

        // A ray visits each (cell, direction) at most once, so this bound is never reached in practice.
        for (int step = 0; step < Board.Size * Board.Size * 4 + 8; step++)
        {
            Cell ahead = position.Step(direction);
            if (Board.Contains(ahead))
            {
                if (layout.Contains(ahead))
                {
                    return new RayResult(entry, RayOutcome.Hit, null, path);
                }

                bool atomLeft = layout.Contains(ahead.Step(direction.TurnLeft()));
                bool atomRight = layout.Contains(ahead.Step(direction.TurnRight()));
                if (atomLeft || atomRight)
                {
                    if (outsideAtStart)
                    {
                        return new RayResult(entry, RayOutcome.Reflection, entry, path);
                    }
                    direction = (atomLeft, atomRight) switch
                    {
                        (true, true) => direction.Reverse(),
                        (true, false) => direction.TurnRight(),
                        _ => direction.TurnLeft(),
                    };
                    continue;
                }
            }

            position = ahead;
            outsideAtStart = false;
            if (!Board.Contains(position))
            {
                Port exit = Port.FromOutside(position);
                return exit == entry
                    ? new RayResult(entry, RayOutcome.Reflection, entry, path)
                    : new RayResult(entry, RayOutcome.Detour, exit, path);
            }
            path.Add(position);
        }

        throw new InvalidOperationException("Ray did not terminate.");
    }
}
