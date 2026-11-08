namespace BlackBox.Core;

public enum GameOutcome
{
    /// <summary>All atoms found.</summary>
    Solved,
    /// <summary>Checked with one or more wrong guesses.</summary>
    Failed,
    /// <summary>The time limit ran out.</summary>
    TimedOut,
    /// <summary>The player gave up or left the game.</summary>
    GaveUp,
}

public enum MarkerKind
{
    Hit,
    Reflection,
    Detour,
}

/// <summary>What is shown at a port after a ray was fired. Both ends of a detour share a <see cref="DetourNumber"/>.</summary>
public sealed record PortMarker(Port Port, MarkerKind Kind, int DetourNumber = 0);

public sealed record GameResult(
    GameOutcome Outcome,
    int Score,
    TimeSpan Duration,
    int RaysFired,
    IReadOnlySet<Cell> Correct,
    IReadOnlySet<Cell> Wrong,
    IReadOnlySet<Cell> Missed)
{
    public bool IsSolved => Outcome == GameOutcome.Solved;
}

/// <summary>
/// One play-through of a layout. Lower scores are better:
/// hit or reflection costs 1, a detour costs 2 (two ports revealed), each atom not found costs 5.
/// </summary>
public sealed class GameSession
{
    public const int HitCost = 1;
    public const int ReflectionCost = 1;
    public const int DetourCost = 2;
    public const int MissedAtomCost = 5;

    private readonly TimeProvider _time;
    private readonly long _startTimestamp;
    private readonly Dictionary<int, PortMarker> _markers = new();
    private readonly HashSet<Cell> _guesses = new();
    private readonly List<int> _firedPorts = new();
    private TimeSpan? _finalDuration;
    private int _detourCount;

    public GameSession(Layout layout, TimeSpan? timeLimit = null, TimeProvider? timeProvider = null)
    {
        ArgumentNullException.ThrowIfNull(layout);
        if (layout.Count < Layout.MinAtoms)
        {
            throw new ArgumentException("A game needs at least one atom.", nameof(layout));
        }
        if (timeLimit is { } limit && limit <= TimeSpan.Zero)
        {
            throw new ArgumentOutOfRangeException(nameof(timeLimit));
        }

        Layout = layout;
        TimeLimit = timeLimit;
        _time = timeProvider ?? TimeProvider.System;
        _startTimestamp = _time.GetTimestamp();
    }

    public Layout Layout { get; }

    public TimeSpan? TimeLimit { get; }

    public IReadOnlyDictionary<int, PortMarker> Markers => _markers;

    public IReadOnlySet<Cell> Guesses => _guesses;

    /// <summary>Ports in the order they were fired (the online service replays them to check the score).</summary>
    public IReadOnlyList<int> FiredPorts => _firedPorts;

    public int RayScore { get; private set; }

    public int RaysFired { get; private set; }

    public GameResult? Result { get; private set; }

    public bool IsOver => Result is not null;

    public TimeSpan Elapsed
    {
        get
        {
            if (_finalDuration is { } final)
            {
                return final;
            }
            TimeSpan elapsed = _time.GetElapsedTime(_startTimestamp);
            return TimeLimit is { } limit && elapsed > limit ? limit : elapsed;
        }
    }

    public TimeSpan? Remaining => TimeLimit is { } limit ? limit - Elapsed : null;

    public bool CanFire(Port port) => !IsOver && !_markers.ContainsKey(port.Number);

    /// <summary>Fires a ray. Returns null if the game is over, time ran out, or the port was already used.</summary>
    public RayResult? Fire(Port port)
    {
        if (UpdateClock() || !CanFire(port))
        {
            return null;
        }

        RayResult ray = RayTracer.Trace(Layout, port);
        RaysFired++;
        _firedPorts.Add(port.Number);
        switch (ray.Outcome)
        {
            case RayOutcome.Hit:
                _markers[port.Number] = new PortMarker(port, MarkerKind.Hit);
                RayScore += HitCost;
                break;
            case RayOutcome.Reflection:
                _markers[port.Number] = new PortMarker(port, MarkerKind.Reflection);
                RayScore += ReflectionCost;
                break;
            case RayOutcome.Detour:
                _detourCount++;
                _markers[port.Number] = new PortMarker(port, MarkerKind.Detour, _detourCount);
                _markers[ray.Exit!.Value.Number] = new PortMarker(ray.Exit.Value, MarkerKind.Detour, _detourCount);
                RayScore += DetourCost;
                break;
        }
        return ray;
    }

    public bool CanGuess(Cell cell) => !IsOver && Board.Contains(cell) && (_guesses.Contains(cell) || _guesses.Count < Layout.Count);

    /// <summary>Places or removes a guess. You can place at most as many guesses as there are atoms.</summary>
    public bool ToggleGuess(Cell cell)
    {
        if (UpdateClock() || !CanGuess(cell))
        {
            return false;
        }
        if (!_guesses.Remove(cell))
        {
            _guesses.Add(cell);
        }
        return true;
    }

    public bool CanCheck => !IsOver && _guesses.Count == Layout.Count;

    /// <summary>Ends the game and scores the guesses.</summary>
    public GameResult Check()
    {
        if (UpdateClock())
        {
            return Result!;
        }
        if (!CanCheck)
        {
            throw new InvalidOperationException("Place one guess per atom before checking.");
        }
        return End(null);
    }

    public GameResult GiveUp() => Result ?? End(GameOutcome.GaveUp);

    /// <summary>Call regularly in timed games. Returns true if the game is over because time ran out.</summary>
    public bool UpdateClock()
    {
        if (Result is not null)
        {
            return Result.Outcome == GameOutcome.TimedOut;
        }
        if (TimeLimit is { } limit && _time.GetElapsedTime(_startTimestamp) >= limit)
        {
            End(GameOutcome.TimedOut);
            return true;
        }
        return false;
    }

    private GameResult End(GameOutcome? forcedOutcome)
    {
        _finalDuration = Elapsed;
        var correct = _guesses.Where(Layout.Contains).ToHashSet();
        var wrong = _guesses.Where(c => !Layout.Contains(c)).ToHashSet();
        var missed = Layout.Atoms.Where(a => !_guesses.Contains(a)).ToHashSet();

        GameOutcome outcome = forcedOutcome ?? (missed.Count == 0 ? GameOutcome.Solved : GameOutcome.Failed);
        int score = RayScore + MissedAtomCost * missed.Count;
        Result = new GameResult(outcome, score, _finalDuration.Value, RaysFired, correct, wrong, missed);
        return Result;
    }
}
