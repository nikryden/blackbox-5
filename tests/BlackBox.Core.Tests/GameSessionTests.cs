using BlackBox.Core;

namespace BlackBox.Core.Tests;

/// <summary>A clock the tests can move forward by hand.</summary>
internal sealed class ManualTimeProvider : TimeProvider
{
    private long _ticks;
    private DateTimeOffset _now = new(2026, 1, 1, 12, 0, 0, TimeSpan.Zero);

    public override long TimestampFrequency => TimeSpan.TicksPerSecond;

    public override long GetTimestamp() => _ticks;

    public override DateTimeOffset GetUtcNow() => _now;

    public void Advance(TimeSpan by)
    {
        _ticks += by.Ticks;
        _now += by;
    }
}

public class GameSessionTests
{
    private static readonly Layout TwoAtoms = Layout.From([new Cell(3, 0), new Cell(5, 5)]);

    [Fact]
    public void Firing_rays_adds_markers_and_costs_points()
    {
        var game = new GameSession(TwoAtoms);

        Assert.Equal(RayOutcome.Hit, game.Fire(new Port(1))!.Outcome);           // row 0 hits (3,0)
        Assert.Equal(RayOutcome.Detour, game.Fire(new Port(8))!.Outcome);        // row 7 goes straight through

        Assert.Equal(GameSession.HitCost + GameSession.DetourCost, game.RayScore);
        Assert.Equal(MarkerKind.Hit, game.Markers[1].Kind);
        Assert.Equal(MarkerKind.Detour, game.Markers[8].Kind);
        Assert.Equal(1, game.Markers[8].DetourNumber);
        Assert.Equal(1, game.Markers[17].DetourNumber); // the exit port gets the same number
        Assert.Equal(2, game.RaysFired);
    }

    [Fact]
    public void A_port_can_only_be_used_once_including_detour_exits()
    {
        var game = new GameSession(TwoAtoms);
        game.Fire(new Port(8));
        Assert.Null(game.Fire(new Port(8)));
        Assert.Null(game.Fire(new Port(17)));
        Assert.Equal(1, game.RaysFired);
    }

    [Fact]
    public void Cannot_place_more_guesses_than_atoms()
    {
        var game = new GameSession(TwoAtoms);
        Assert.True(game.ToggleGuess(new Cell(0, 0)));
        Assert.True(game.ToggleGuess(new Cell(1, 1)));
        Assert.False(game.ToggleGuess(new Cell(2, 2)));
        Assert.True(game.ToggleGuess(new Cell(1, 1)));  // removing is always allowed
        Assert.Single(game.Guesses);
    }

    [Fact]
    public void Correct_guesses_solve_the_game()
    {
        var game = new GameSession(TwoAtoms);
        game.Fire(new Port(1));
        Assert.False(game.CanCheck);
        game.ToggleGuess(new Cell(3, 0));
        game.ToggleGuess(new Cell(5, 5));

        var result = game.Check();

        Assert.Equal(GameOutcome.Solved, result.Outcome);
        Assert.Equal(1, result.Score);
        Assert.Equal(2, result.Correct.Count);
        Assert.True(game.IsOver);
        Assert.Null(game.Fire(new Port(2)));
    }

    [Fact]
    public void Each_missed_atom_costs_five_points_and_fails_the_game()
    {
        var game = new GameSession(TwoAtoms);
        game.ToggleGuess(new Cell(3, 0));
        game.ToggleGuess(new Cell(0, 7));

        var result = game.Check();

        Assert.Equal(GameOutcome.Failed, result.Outcome);
        Assert.Equal(GameSession.MissedAtomCost, result.Score);
        Assert.Equal([new Cell(0, 7)], result.Wrong);
        Assert.Equal([new Cell(5, 5)], result.Missed);
    }

    [Fact]
    public void Timed_game_ends_when_time_runs_out()
    {
        var clock = new ManualTimeProvider();
        var game = new GameSession(TwoAtoms, TimeSpan.FromMinutes(2), clock);

        clock.Advance(TimeSpan.FromSeconds(90));
        Assert.False(game.UpdateClock());
        Assert.Equal(TimeSpan.FromSeconds(30), game.Remaining);

        clock.Advance(TimeSpan.FromSeconds(31));
        Assert.Null(game.Fire(new Port(1)));   // firing after the deadline ends the game instead

        Assert.True(game.IsOver);
        Assert.Equal(GameOutcome.TimedOut, game.Result!.Outcome);
        Assert.Equal(TimeSpan.FromMinutes(2), game.Result.Duration);
        Assert.Equal(2 * GameSession.MissedAtomCost, game.Result.Score);
        Assert.Equal(TimeSpan.Zero, game.Remaining);
    }

    [Fact]
    public void Clock_stops_when_the_game_ends()
    {
        var clock = new ManualTimeProvider();
        var game = new GameSession(TwoAtoms, timeProvider: clock);
        clock.Advance(TimeSpan.FromSeconds(10));
        game.GiveUp();
        clock.Advance(TimeSpan.FromSeconds(10));

        Assert.Equal(GameOutcome.GaveUp, game.Result!.Outcome);
        Assert.Equal(TimeSpan.FromSeconds(10), game.Elapsed);
        Assert.Null(game.Remaining);
    }
}
