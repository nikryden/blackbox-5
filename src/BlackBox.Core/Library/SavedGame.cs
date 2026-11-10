using System.Text.Json.Serialization;

namespace BlackBox.Core.Library;

public enum GameOrigin
{
    /// <summary>Made by hand in the editor.</summary>
    Created,
    /// <summary>A random game, saved automatically when it was finished.</summary>
    Random,
    /// <summary>Added from a game code.</summary>
    Imported,
    /// <summary>Imported from the 2012 version of BlackBox.</summary>
    Legacy,
    /// <summary>Downloaded from the online service (made by someone else).</summary>
    Online,
}

/// <summary>How a leaderboard is sorted.</summary>
public enum LeaderboardOrder
{
    /// <summary>Lowest score first; ties go to the faster play.</summary>
    Points,
    /// <summary>Fastest solve first; ties go to the lower score.</summary>
    Time,
}

/// <summary>One finished (or abandoned) play of a saved game.</summary>
public sealed class PlayRecord
{
    public DateTimeOffset PlayedAt { get; set; }

    public string Player { get; set; } = "";

    public GameOutcome Outcome { get; set; }

    public int Score { get; set; }

    public TimeSpan Duration { get; set; }

    /// <summary>Time limit of the play, or null when untimed.</summary>
    public TimeSpan? TimeLimit { get; set; }

    public int RaysFired { get; set; }

    /// <summary>This play's own ID, sent to the online service so it is never counted twice.</summary>
    public Guid? ScoreId { get; set; }

    /// <summary>The online service's ID for this play, once it is known to be on the server.</summary>
    public long? OnlineId { get; set; }

    /// <summary>True for plays downloaded from the online service (played on another computer).</summary>
    public bool FromOnline { get; set; }

    [JsonIgnore]
    public bool IsSolved => Outcome == GameOutcome.Solved;

    public static PlayRecord From(GameResult result, string player, TimeSpan? timeLimit, DateTimeOffset playedAt) => new()
    {
        ScoreId = Guid.NewGuid(),
        PlayedAt = playedAt,
        Player = player,
        Outcome = result.Outcome,
        Score = result.Score,
        Duration = result.Duration,
        TimeLimit = timeLimit,
        RaysFired = result.RaysFired,
    };
}

/// <summary>A layout stored in the library, with its history of plays.</summary>
public sealed class SavedGame
{
    public Guid Id { get; set; } = Guid.NewGuid();

    public string Name { get; set; } = "";

    /// <summary>The layout's game code (see <see cref="Core.Layout.Code"/>).</summary>
    public string Code { get; set; } = "";

    public GameOrigin Origin { get; set; }

    public DateTimeOffset CreatedAt { get; set; }

    /// <summary>Player who created or first played the game.</summary>
    public string Author { get; set; } = "";

    public List<PlayRecord> Plays { get; set; } = new();

    /// <summary>True when the game is known to exist on the online service (seen at the last sync, or uploaded).</summary>
    public bool OnServer { get; set; }

    /// <summary>True for a game downloaded from the online service (made on another computer).</summary>
    [JsonIgnore]
    public bool FromServer => Origin == GameOrigin.Online;

    [JsonIgnore]
    public Layout Layout => Layout.Parse(Code);

    [JsonIgnore]
    public int AtomCount => Layout.Count;

    [JsonIgnore]
    public string DisplayCode => Layout.FormatCode(Code);

    [JsonIgnore]
    public int PlayCount => Plays.Count;

    [JsonIgnore]
    public int SolvedCount => Plays.Count(p => p.IsSolved);

    /// <summary>The best solved play: lowest score, then fastest.</summary>
    [JsonIgnore]
    public PlayRecord? Best => Plays.Where(p => p.IsSolved).OrderBy(p => p.Score).ThenBy(p => p.Duration).FirstOrDefault();

    /// <summary>One player's best solved play of this game.</summary>
    public PlayRecord? BestFor(string player) =>
        Plays.Where(p => p.IsSolved && string.Equals(p.Player, player, StringComparison.OrdinalIgnoreCase))
             .OrderBy(p => p.Score).ThenBy(p => p.Duration).FirstOrDefault();

    /// <summary>Whether this player has played the game (solved or not).</summary>
    public bool HasPlayed(string player) =>
        Plays.Any(p => string.Equals(p.Player, player, StringComparison.OrdinalIgnoreCase));

    /// <summary>Whether this player has solved the game.</summary>
    public bool HasSolved(string player) => BestFor(player) is not null;

    /// <summary>The best solved plays of this game (several can be by the same player), best first.</summary>
    public IReadOnlyList<PlayRecord> TopPlays(LeaderboardOrder order = LeaderboardOrder.Points, int count = 10)
    {
        var solved = Plays.Where(p => p.IsSolved);
        var sorted = order == LeaderboardOrder.Time
            ? solved.OrderBy(p => p.Duration).ThenBy(p => p.Score)
            : solved.OrderBy(p => p.Score).ThenBy(p => p.Duration);
        return sorted.ThenBy(p => p.PlayedAt).Take(count).ToList();
    }

    /// <summary>Each player's best solved play, best first.</summary>
    [JsonIgnore]
    public IReadOnlyList<PlayRecord> Leaderboard => Plays
        .Where(p => p.IsSolved)
        .GroupBy(p => p.Player, StringComparer.OrdinalIgnoreCase)
        .Select(g => g.OrderBy(p => p.Score).ThenBy(p => p.Duration).First())
        .OrderBy(p => p.Score).ThenBy(p => p.Duration)
        .ToList();

    [JsonIgnore]
    public TimeSpan? BestTime => Plays.Where(p => p.IsSolved).Select(p => (TimeSpan?)p.Duration).Min();

    [JsonIgnore]
    public DateTimeOffset? LastPlayed => Plays.Count == 0 ? null : Plays.Max(p => p.PlayedAt);

    /// <summary>When this game was last played on this computer (downloaded plays don't count).</summary>
    [JsonIgnore]
    public DateTimeOffset? LastPlayedHere => Plays.Where(p => !p.FromOnline).Select(p => (DateTimeOffset?)p.PlayedAt).Max();
}
