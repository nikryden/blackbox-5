using System.Collections.ObjectModel;
using System.ComponentModel;
using System.Windows.Data;
using BlackBox.Core;
using BlackBox.Core.Library;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;

namespace BlackBox.ViewModels;

public sealed record FilterOption<T>(string Label, T Value)
{
    public override string ToString() => Label;
}

public enum PlayedFilter
{
    All,
    NeverPlayed,
    NotSolved,
    Solved,
}

/// <summary>Overview of every saved game, with filters, statistics and play history.</summary>
public sealed partial class LibraryViewModel : PageViewModel
{
    private readonly MainViewModel _main;

    public LibraryViewModel(MainViewModel main, SavedGame? select)
    {
        _main = main;
        SelectedTime = TimeOption.FromMinutes(main.Settings.TimeLimitMinutes);
        var now = main.Time.GetLocalNow();
        Rows = new ObservableCollection<GameRow>(main.Library.Games.Select(g => new GameRow(g, now)));
        GamesView = CollectionViewSource.GetDefaultView(Rows);
        GamesView.Filter = Matches;
        GamesView.SortDescriptions.Add(new SortDescription(nameof(GameRow.SortDate), ListSortDirection.Descending));

        OriginOptions =
        [
            new("All types", null),
            .. Enum.GetValues<GameOrigin>()
                .Where(o => Rows.Any(r => r.Game.Origin == o))
                .Select(o => new FilterOption<GameOrigin?>(Format.Origin(o), o)),
        ];
        AtomOptions =
        [
            new("Any number of atoms", null),
            .. Rows.Select(r => r.Atoms).Distinct().Order().Select(n => new FilterOption<int?>(Format.Atoms(n), n)),
        ];
        PlayedOptions =
        [
            new("Played or not", PlayedFilter.All),
            new("Never played", PlayedFilter.NeverPlayed),
            new("Not solved yet", PlayedFilter.NotSolved),
            new("Solved", PlayedFilter.Solved),
        ];
        SelectedOrigin = OriginOptions[0];
        SelectedAtoms = AtomOptions[0];
        SelectedPlayed = PlayedOptions[0];
        SelectedRow = Rows.FirstOrDefault(r => r.Game == select) ?? GamesView.Cast<GameRow>().FirstOrDefault();
        UpdateSummary();
    }

    public ObservableCollection<GameRow> Rows { get; }

    public ICollectionView GamesView { get; }

    public IReadOnlyList<FilterOption<GameOrigin?>> OriginOptions { get; }

    public IReadOnlyList<FilterOption<int?>> AtomOptions { get; }

    public IReadOnlyList<FilterOption<PlayedFilter>> PlayedOptions { get; }

    public IReadOnlyList<TimeOption> TimeOptions => TimeOption.All;

    public bool IsEmpty => Rows.Count == 0;

    [ObservableProperty]
    public partial string SearchText { get; set; } = "";

    [ObservableProperty]
    public partial FilterOption<GameOrigin?> SelectedOrigin { get; set; }

    [ObservableProperty]
    public partial FilterOption<int?> SelectedAtoms { get; set; }

    [ObservableProperty]
    public partial FilterOption<PlayedFilter> SelectedPlayed { get; set; }

    [ObservableProperty]
    public partial TimeOption SelectedTime { get; set; }

    [ObservableProperty]
    [NotifyPropertyChangedFor(nameof(HasSelection), nameof(History), nameof(Leaderboard), nameof(HasLeaderboard))]
    [NotifyCanExecuteChangedFor(nameof(PlayCommand), nameof(EditCommand), nameof(RenameCommand), nameof(DeleteCommand), nameof(CopyCodeCommand))]
    public partial GameRow? SelectedRow { get; set; }

    [ObservableProperty]
    public partial string Summary { get; private set; } = "";

    [ObservableProperty]
    public partial string ShownText { get; private set; } = "";

    public bool HasSelection => SelectedRow is not null;

    public IReadOnlyList<PlayRow> History => SelectedRow is null
        ? []
        : SelectedRow.Game.Plays.OrderByDescending(p => p.PlayedAt).Select(p => new PlayRow(p)).ToList();

    /// <summary>Each player's best result on the selected game.</summary>
    public IReadOnlyList<LeaderRow> Leaderboard => SelectedRow is null
        ? []
        : LeaderRow.For(SelectedRow.Game, _main.Library.CurrentPlayer, _main.Settings.LeaderboardOrder);

    /// <summary>Leaderboard sorted by time instead of points.</summary>
    public bool LeaderboardByTime
    {
        get => _main.Settings.LeaderboardOrder == LeaderboardOrder.Time;
        set
        {
            _main.Settings.LeaderboardOrder = value ? LeaderboardOrder.Time : LeaderboardOrder.Points;
            OnPropertyChanged();
            OnPropertyChanged(nameof(LeaderboardByPoints));
            OnPropertyChanged(nameof(Leaderboard));
        }
    }

    public bool LeaderboardByPoints
    {
        get => !LeaderboardByTime;
        set => LeaderboardByTime = !value;
    }

    public bool HasLeaderboard => Leaderboard.Count > 0;

    partial void OnSearchTextChanged(string value) => ApplyFilter();

    partial void OnSelectedOriginChanged(FilterOption<GameOrigin?> value) => ApplyFilter();

    partial void OnSelectedAtomsChanged(FilterOption<int?> value) => ApplyFilter();

    partial void OnSelectedPlayedChanged(FilterOption<PlayedFilter> value) => ApplyFilter();

    partial void OnSelectedTimeChanged(TimeOption value) => _main.Settings.TimeLimitMinutes = value.Minutes;

    private void ApplyFilter()
    {
        if (GamesView is null)
        {
            return; // still constructing
        }
        GamesView.Refresh();
        UpdateSummary();
    }

    private bool Matches(object item)
    {
        var row = (GameRow)item;
        var game = row.Game;
        string search = SearchText.Trim();
        if (search.Length > 0 &&
            !game.Name.Contains(search, StringComparison.OrdinalIgnoreCase) &&
            !game.Author.Contains(search, StringComparison.OrdinalIgnoreCase) &&
            !game.DisplayCode.Contains(search, StringComparison.OrdinalIgnoreCase) &&
            !game.Code.Contains(search, StringComparison.OrdinalIgnoreCase) &&
            !game.Plays.Any(p => p.Player.Contains(search, StringComparison.OrdinalIgnoreCase)))
        {
            return false;
        }
        if (SelectedOrigin?.Value is { } origin && game.Origin != origin) return false;
        if (SelectedAtoms?.Value is { } atoms && row.Atoms != atoms) return false;
        return SelectedPlayed?.Value switch
        {
            PlayedFilter.NeverPlayed => game.PlayCount == 0,
            PlayedFilter.NotSolved => game.SolvedCount == 0,
            PlayedFilter.Solved => game.SolvedCount > 0,
            _ => true,
        };
    }

    private void UpdateSummary()
    {
        var games = _main.Library.Games;
        int plays = games.Sum(g => g.PlayCount);
        int solved = games.Sum(g => g.SolvedCount);
        int solvedGames = games.Count(g => g.SolvedCount > 0);
        Summary = games.Count == 0
            ? "No games yet"
            : $"{games.Count} games · {solvedGames} solved at least once · {plays} plays · {(plays == 0 ? 0 : 100 * solved / plays)}% success rate";
        int shown = GamesView.Cast<object>().Count();
        ShownText = shown == Rows.Count ? $"Showing all {shown}" : $"Showing {shown} of {Rows.Count}";
        OnPropertyChanged(nameof(IsEmpty));
    }

    [RelayCommand]
    private void ClearFilters()
    {
        SearchText = "";
        SelectedOrigin = OriginOptions[0];
        SelectedAtoms = AtomOptions[0];
        SelectedPlayed = PlayedOptions[0];
    }

    private bool HasRow() => SelectedRow is not null;

    [RelayCommand(CanExecute = nameof(HasRow))]
    private void Play() => _main.Play(SelectedRow!.Game.Layout, SelectedRow.Game, SelectedTime.Limit);

    [RelayCommand(CanExecute = nameof(HasRow))]
    private void Edit() => _main.ShowEditor(SelectedRow!.Game);

    [RelayCommand(CanExecute = nameof(HasRow))]
    private void Rename()
    {
        var row = SelectedRow!;
        string? name = _main.Dialogs.Prompt("Rename game", "New name for this game:", row.Game.Name,
            text => _main.Library.ValidateName(text, row.Game));
        if (name is null)
        {
            return;
        }
        _main.Library.Rename(row.Game, name);
        _main.SaveLibrary();
        _main.Online?.GameRenamed(row.Game);
        row.Refresh();
        GamesView.Refresh();
    }

    [RelayCommand(CanExecute = nameof(HasRow))]
    private void Delete()
    {
        var row = SelectedRow!;
        string plays = row.Game.PlayCount > 0 ? $" and its {row.Game.PlayCount} recorded plays" : "";
        if (!_main.Dialogs.Confirm("Delete game", $"Delete \"{row.Game.Name}\"{plays}? This can't be undone."))
        {
            return;
        }
        // The creator may also remove the game (and everyone's scores for it) from the online service.
        bool online = _main.Online?.IsLocalCreator(row.Game) == true &&
                      _main.Dialogs.Confirm("Delete online too?", $"\"{row.Game.Name}\" was made by {row.Game.Author}. Also delete it from the online service, with everyone's scores for it?");
        _main.Library.Delete(row.Game);
        _main.SaveLibrary();
        if (online)
        {
            _main.Online!.GameDeletedOnline(row.Game);
        }
        Rows.Remove(row);
        SelectedRow = GamesView.Cast<GameRow>().FirstOrDefault();
        UpdateSummary();
    }

    [RelayCommand(CanExecute = nameof(HasRow))]
    private void CopyCode() => _main.Dialogs.CopyToClipboard(SelectedRow!.Game.DisplayCode);

    [RelayCommand]
    private void ImportCode()
    {
        string? code = _main.Dialogs.Prompt("Add a game code", "Enter a game code someone shared with you:",
            validate: text => Layout.TryParse(text, out _) ? null : "That is not a valid game code.");
        if (code is null)
        {
            return;
        }
        var layout = Layout.Parse(code);
        if (_main.Library.FindByLayout(layout) is { } existing)
        {
            _main.Dialogs.Info("Already saved", $"This game is already in your library as \"{existing.Name}\".");
            SelectedRow = Rows.FirstOrDefault(r => r.Game == existing);
            return;
        }
        string? name = _main.Dialogs.Prompt("Name the game", "Name for the imported game:",
            _main.Library.UniqueName("Imported game"), text => _main.Library.ValidateName(text));
        if (name is null)
        {
            return;
        }
        var game = _main.Library.Import(layout, name);
        _main.SaveLibrary();
        var row = new GameRow(game, _main.Time.GetLocalNow());
        Rows.Add(row);
        ClearFilters();
        SelectedRow = row;
        UpdateSummary();
    }

    [RelayCommand]
    private void NewGame() => _main.ShowEditor();

    [RelayCommand]
    private void OpenLeaderboards() => _main.ShowLeaderboards();

    [RelayCommand]
    private void Back() => _main.ShowHome();

    public SyncBarViewModel Sync => _sync ??= new SyncBarViewModel(_main.Online);

    private SyncBarViewModel? _sync;

    public override void OnLeft()
    {
        _sync?.Dispose();
        _main.SaveLibrary();
    }
}

/// <summary>A game as shown in the library table.</summary>
public sealed class GameRow(SavedGame game, DateTimeOffset now) : ObservableObject
{
    public SavedGame Game { get; } = game;

    public string Name => Game.Name;

    public string Origin => Format.Origin(Game.Origin);

    public int Atoms => Game.AtomCount;

    public int Plays => Game.PlayCount;

    public int Solved => Game.SolvedCount;

    public int? BestScore => Game.Best?.Score;

    public TimeSpan? BestTimeValue => Game.BestTime;

    public string BestTime => Format.Duration(Game.BestTime);

    public string LastPlayed => Format.Relative(Game.LastPlayed, now);

    /// <summary>Most recent activity, used for the default sort.</summary>
    public DateTimeOffset SortDate => Game.LastPlayed ?? Game.CreatedAt;

    public DateTimeOffset LastPlayedValue => Game.LastPlayed ?? DateTimeOffset.MinValue;

    public string Created => Game.CreatedAt.ToString("yyyy-MM-dd");

    public string Code => Game.DisplayCode;

    public string Author => string.IsNullOrEmpty(Game.Author) ? "-" : Game.Author;

    public bool IsSolved => Game.SolvedCount > 0;

    /// <summary>Downloaded from the web (made on another computer).</summary>
    public bool FromWeb => Game.FromServer;

    /// <summary>Exists on the web.</summary>
    public bool OnWeb => Game.OnServer || Game.FromServer;

    public string WebStatus => (FromWeb, OnWeb) switch
    {
        (true, _) => "Downloaded from the web",
        (false, true) => "Made here · on the web",
        _ => "Only on this computer",
    };

    public void Refresh() => OnPropertyChanged(string.Empty);
}

/// <summary>One line of a game's leaderboard: one of its best plays.</summary>
public sealed class LeaderRow(int rank, PlayRecord play, bool isCurrentPlayer, bool isLatest, LeaderboardOrder order)
{
    public const int Size = 10;

    /// <summary>The game's top <see cref="Size"/> plays in the given order, best first.</summary>
    public static IReadOnlyList<LeaderRow> For(SavedGame game, string currentPlayer, LeaderboardOrder order, PlayRecord? latest = null) =>
        game.TopPlays(order, Size)
            .Select((p, i) => new LeaderRow(i + 1, p, string.Equals(p.Player, currentPlayer, StringComparison.OrdinalIgnoreCase), p == latest, order))
            .ToList();

    /// <summary>True when sorted by time (the time column is then the highlighted one).</summary>
    public bool ByTime => order == LeaderboardOrder.Time;

    public string When => play.PlayedAt.ToString("yyyy-MM-dd HH:mm");

    public string PlayedText => $"Played {When} · {Format.TimeLimit(play.TimeLimit)} · {play.RaysFired} rays";

    public int Rank => rank;

    /// <summary>The play that was just finished (shown as new).</summary>
    public bool IsLatest => isLatest;

    public string Player => string.IsNullOrEmpty(play.Player) ? "-" : play.Player;

    public bool IsCurrentPlayer => isCurrentPlayer;

    public int Score => play.Score;

    public string Time => Format.Duration(play.Duration);
}

public sealed class PlayRow(PlayRecord play)
{
    public string When => play.PlayedAt.ToString("yyyy-MM-dd HH:mm");

    public string Player => string.IsNullOrEmpty(play.Player) ? "-" : play.Player;

    public string Outcome => Format.Outcome(play.Outcome);

    public bool IsSolved => play.IsSolved;

    public int Score => play.Score;

    public string Time => Format.Duration(play.Duration);

    public string Mode => Format.TimeLimit(play.TimeLimit);

    public int Rays => play.RaysFired;
}
