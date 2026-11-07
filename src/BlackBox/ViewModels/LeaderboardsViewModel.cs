using BlackBox.Core.Library;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;

namespace BlackBox.ViewModels;

/// <summary>Every game's leaderboard, plus an overall ranking of the players.</summary>
public sealed partial class LeaderboardsViewModel : PageViewModel
{
    private readonly MainViewModel _main;
    private IReadOnlyList<GameBoard> _allBoards = [];

    public LeaderboardsViewModel(MainViewModel main)
    {
        _main = main;
        string me = main.Library.CurrentPlayer;

        Standings = main.Library.Standings()
            .Select((s, i) => new StandingRow(i + 1, s, string.Equals(s.Player, me, StringComparison.OrdinalIgnoreCase)))
            .ToList();

        Boards = [];
        BuildBoards();

        int unsolved = main.Library.Games.Count(g => g.SolvedCount == 0);
        Summary = _allBoards.Count == 0
            ? "No game has been solved yet. Solve a game to get on its leaderboard."
            : $"{Plural(_allBoards.Count, "game")} with results · {Plural(Standings.Count, "player")}"
              + (unsolved > 0 ? $" · {unsolved} not solved by anyone yet" : "");
    }

    private void BuildBoards()
    {
        string me = _main.Library.CurrentPlayer;
        var order = _main.Settings.LeaderboardOrder;
        _allBoards = _main.Library.Games
            .Where(g => g.SolvedCount > 0)
            .OrderByDescending(g => g.SolvedCount)
            .ThenByDescending(g => g.LastPlayed)
            .Select(g => new GameBoard(g, LeaderRow.For(g, me, order),
                game => _main.Play(game.Layout, game, TimeOption.FromMinutes(_main.Settings.TimeLimitMinutes).Limit)))
            .ToList();
        Filter();
    }

    /// <summary>Leaderboards sorted by time instead of points.</summary>
    public bool LeaderboardByTime
    {
        get => _main.Settings.LeaderboardOrder == LeaderboardOrder.Time;
        set
        {
            _main.Settings.LeaderboardOrder = value ? LeaderboardOrder.Time : LeaderboardOrder.Points;
            OnPropertyChanged();
            OnPropertyChanged(nameof(LeaderboardByPoints));
            BuildBoards();
        }
    }

    public bool LeaderboardByPoints
    {
        get => !LeaderboardByTime;
        set => LeaderboardByTime = !value;
    }

    public override void OnLeft() => _main.SaveLibrary();

    private static string Plural(int n, string word) => n == 1 ? $"1 {word}" : $"{n} {word}s";

    public string Summary { get; }

    public IReadOnlyList<StandingRow> Standings { get; }

    public bool HasStandings => Standings.Count > 0;

    [ObservableProperty]
    [NotifyPropertyChangedFor(nameof(IsEmptySearch))]
    public partial IReadOnlyList<GameBoard> Boards { get; private set; }

    public bool IsEmptySearch => Boards.Count == 0 && _allBoards.Count > 0;

    [ObservableProperty]
    public partial string SearchText { get; set; } = "";

    /// <summary>Only games where the current player is not first (yet).</summary>
    [ObservableProperty]
    public partial bool OnlyToBeat { get; set; }

    public string CurrentPlayer => _main.Library.CurrentPlayer;

    partial void OnSearchTextChanged(string value) => Filter();

    partial void OnOnlyToBeatChanged(bool value) => Filter();

    private void Filter()
    {
        string search = SearchText.Trim();
        Boards = _allBoards
            .Where(b => search.Length == 0
                        || b.Name.Contains(search, StringComparison.OrdinalIgnoreCase)
                        || b.Rows.Any(r => r.Player.Contains(search, StringComparison.OrdinalIgnoreCase)))
            .Where(b => !OnlyToBeat || !b.Rows[0].IsCurrentPlayer)
            .ToList();
    }

    [RelayCommand]
    private void Back() => _main.ShowHome();

    [RelayCommand]
    private void OpenLibrary() => _main.ShowLibrary();
}

/// <summary>A player's line in the overall ranking.</summary>
public sealed class StandingRow(int rank, PlayerStanding standing, bool isCurrentPlayer)
{
    public int Rank => rank;

    public string Player => standing.Player;

    public int FirstPlaces => standing.FirstPlaces;

    public int GamesSolved => standing.GamesSolved;

    public int Plays => standing.Plays;

    public bool IsCurrentPlayer => isCurrentPlayer;
}

/// <summary>One game's leaderboard on the leaderboards page.</summary>
public sealed class GameBoard(SavedGame game, IReadOnlyList<LeaderRow> rows, Action<SavedGame> play)
{
    public string Name => game.Name;

    public string Details => $"{Format.Atoms(game.AtomCount)} · {Format.Origin(game.Origin)} · {game.PlayCount} {(game.PlayCount == 1 ? "play" : "plays")}";

    public IReadOnlyList<LeaderRow> Rows => rows;

    public IRelayCommand PlayCommand { get; } = new RelayCommand(() => play(game));
}
