namespace BlackBox.Core;

public enum GameOutcome
{
    /// <summary>All atoms found.</summary>
    Solved,
    /// <summary>Checked with wrong guesses. Only in plays saved by older versions: a wrong check no longer ends the game.</summary>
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
/// What pressing Check found. When some guesses were wrong the game goes on and <see cref="Result"/> is null:
/// the player is only told how many were wrong, never which, so the solution stays hidden.
/// </summary>
public sealed record CheckResult(int WrongCount, int Penalty, GameResult? Result)
{
    public bool IsOver => Result is not null;
}

/// <summary>
/// One play-through of a layout. Lower scores are better: every ray fired (a clue) costs 1, every wrong atom
/// at a check costs 5 and the game goes on, and a game that ends unsolved (time out, give up) adds 5 per atom not found.
/// </summary>
public sealed class GameSession
{
    public const int RayCost = 1;
    public const int WrongAtomCost = 5;
    public const int MissedAtomCost = 5;

    private readonly TimeProvider _time;
    private readonly long _startTimestamp;
    private readonly Dictionary<int, PortMarker> _markers = new();
    private readonly HashSet<Cell> _guesses = new();
    private readonly List<int> _firedPorts = new();
    private readonly List<IReadOnlyList<Cell>> _wrongChecks = new();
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

    /// <summary>Points for the rays fired: one per ray.</summary>
    public int RayScore { get; private set; }

    /// <summary>Points for wrong atoms at checks.</summary>
    public int PenaltyScore { get; private set; }

    /// <summary>The score so far.</summary>
    public int Score => RayScore + PenaltyScore;

    /// <summary>The guesses of every check that had wrong atoms, in order (the online service replays them).</summary>
    public IReadOnlyList<IReadOnlyList<Cell>> WrongChecks => _wrongChecks;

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
        RayScore += RayCost;
        _firedPorts.Add(port.Number);
        switch (ray.Outcome)
        {
            case RayOutcome.Hit:
                _markers[port.Number] = new PortMarker(port, MarkerKind.Hit);
                break;
            case RayOutcome.Reflection:
                _markers[port.Number] = new PortMarker(port, MarkerKind.Reflection);
                break;
            case RayOutcome.Detour:
                _detourCount++;
                _markers[port.Number] = new PortMarker(port, MarkerKind.Detour, _detourCount);
                _markers[ray.Exit!.Value.Number] = new PortMarker(ray.Exit.Value, MarkerKind.Detour, _detourCount);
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

    /// <summary>
    /// True when every atom has a guess and the guesses changed since the last wrong check
    /// (checking the same guesses again would only cost points).
    /// </summary>
    public bool CanCheck => !IsOver && _guesses.Count == Layout.Count
        && (_wrongChecks.Count == 0 || !_guesses.SetEquals(_wrongChecks[^1]));

    /// <summary>
    /// Checks the guesses. All right: the game is solved and over. Otherwise each wrong atom costs
    /// <see cref="WrongAtomCost"/> and the game goes on.
    /// </summary>
    public CheckResult Check()
    {
        if (UpdateClock())
        {
            return new CheckResult(0, 0, Result);
        }
        if (!CanCheck)
        {
            throw new InvalidOperationException("Place one guess per atom, and change them after a wrong check, before checking.");
        }
        int wrong = _guesses.Count(c => !Layout.Contains(c));
        if (wrong == 0)
        {
            return new CheckResult(0, 0, End(GameOutcome.Solved));
        }
        int penalty = WrongAtomCost * wrong;
        PenaltyScore += penalty;
        _wrongChecks.Add(_guesses.OrderBy(c => c.Row).ThenBy(c => c.Col).ToList());
        return new CheckResult(wrong, penalty, null);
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

    private GameResult End(GameOutcome outcome)
    {
        _finalDuration = Elapsed;
        var correct = _guesses.Where(Layout.Contains).ToHashSet();
        var wrong = _guesses.Where(c => !Layout.Contains(c)).ToHashSet();
        var missed = Layout.Atoms.Where(a => !_guesses.Contains(a)).ToHashSet();

        int score = Score + MissedAtomCost * missed.Count;
        Result = new GameResult(outcome, score, _finalDuration.Value, RaysFired, correct, wrong, missed);
        return Result;
    }
}
