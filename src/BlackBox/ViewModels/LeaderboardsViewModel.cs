using System.Net.Http;
using System.Windows.Threading;
using BlackBox.Core;
using BlackBox.Core.Library;
using BlackBox.Core.Online;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;

namespace BlackBox.ViewModels;

/// <summary>
/// Every game's leaderboard and an overall ranking of the players, either from this computer's library
/// or from the online service (where games shared by others can also be found and played).
/// </summary>
public sealed partial class LeaderboardsViewModel : PageViewModel
{
    private const int OnlinePageSize = 12;

    private readonly MainViewModel _main;
    private readonly DispatcherTimer _searchDelay;
    private IReadOnlyList<GameBoard> _allBoards = [];
    private int _loadVersion;

    public LeaderboardsViewModel(MainViewModel main)
    {
        _main = main;
        _searchDelay = new DispatcherTimer { Interval = TimeSpan.FromMilliseconds(450) };
        _searchDelay.Tick += async (_, _) =>
        {
            _searchDelay.Stop();
            await LoadOnlineAsync();
        };
        Boards = [];
        Standings = [];
        LoadLocal();
    }

    // ----- mode -----

    /// <summary>True: online leaderboards. False: this computer's library.</summary>
    [ObservableProperty]
    [NotifyPropertyChangedFor(nameof(ShowLocal))]
    public partial bool ShowOnline { get; set; }

    public bool ShowLocal
    {
        get => !ShowOnline;
        set => ShowOnline = !value;
    }

    public bool OnlineAvailable => _main.Online is not null;

    async partial void OnShowOnlineChanged(bool value)
    {
        SearchText = "";
        if (value)
        {
            await LoadOnlineAsync();
        }
        else
        {
            _loadVersion++;
            IsLoading = false;
            LoadLocal();
        }
    }

    [ObservableProperty]
    public partial bool IsLoading { get; private set; }

    [ObservableProperty]
    public partial string Summary { get; private set; } = "";

    [ObservableProperty]
    [NotifyPropertyChangedFor(nameof(HasStandings))]
    public partial IReadOnlyList<StandingRow> Standings { get; private set; }

    public bool HasStandings => Standings.Count > 0;

    [ObservableProperty]
    [NotifyPropertyChangedFor(nameof(IsEmptySearch))]
    public partial IReadOnlyList<GameBoard> Boards { get; private set; }

    public bool IsEmptySearch => Boards.Count == 0 && (_allBoards.Count > 0 || (ShowOnline && SearchText.Trim().Length > 0)) && !IsLoading;

    [ObservableProperty]
    public partial string SearchText { get; set; } = "";

    /// <summary>Only games where the current player is not first (yet).</summary>
    [ObservableProperty]
    public partial bool OnlyToBeat { get; set; }

    public string CurrentPlayer => _main.Library.CurrentPlayer;

    partial void OnSearchTextChanged(string value)
    {
        if (ShowOnline)
        {
            _searchDelay.Stop();
            _searchDelay.Start();
        }
        else
        {
            Filter();
        }
    }

    partial void OnOnlyToBeatChanged(bool value) => Filter();

    /// <summary>Leaderboards sorted by time instead of points.</summary>
    public bool LeaderboardByTime
    {
        get => _main.Settings.LeaderboardOrder == LeaderboardOrder.Time;
        set
        {
            _main.Settings.LeaderboardOrder = value ? LeaderboardOrder.Time : LeaderboardOrder.Points;
            OnPropertyChanged();
            OnPropertyChanged(nameof(LeaderboardByPoints));
            if (ShowOnline)
            {
                _ = LoadOnlineAsync();
            }
            else
            {
                BuildLocalBoards();
            }
        }
    }

    public bool LeaderboardByPoints
    {
        get => !LeaderboardByTime;
        set => LeaderboardByTime = !value;
    }

    // ----- this computer -----

    private void LoadLocal()
    {
        string me = _main.Library.CurrentPlayer;
        Standings = _main.Library.Standings()
            .Select((s, i) => new StandingRow(i + 1, s, string.Equals(s.Player, me, StringComparison.OrdinalIgnoreCase)))
            .ToList();
        BuildLocalBoards();
        int unsolved = _main.Library.Games.Count(g => g.SolvedCount == 0);
        Summary = _allBoards.Count == 0
            ? "No game has been solved yet. Solve a game to get on its leaderboard."
            : $"{Plural(_allBoards.Count, "game")} with results · {Plural(Standings.Count, "player")}"
              + (unsolved > 0 ? $" · {unsolved} not solved by anyone yet" : "");
    }

    private void BuildLocalBoards()
    {
        string me = _main.Library.CurrentPlayer;
        var order = _main.Settings.LeaderboardOrder;
        _allBoards = _main.Library.Games
            .Where(g => g.SolvedCount > 0)
            .OrderByDescending(g => g.SolvedCount)
            .ThenByDescending(g => g.LastPlayed)
            .Select(g => new GameBoard(
                g.Name,
                $"{Format.Atoms(g.AtomCount)} · {Format.Origin(g.Origin)} · {Plural(g.PlayCount, "play")}",
                LeaderRow.For(g, me, order),
                () =>
                {
                    if (_main.RequireAccount("Playing games from the leaderboards"))
                    {
                        _main.Play(g.Layout, g, CurrentTimeLimit);
                    }
                }))
            .ToList();
        Filter();
    }

    // ----- online -----

    private async Task LoadOnlineAsync()
    {
        int version = ++_loadVersion;
        var api = _main.Online?.Api;
        if (api is null)
        {
            Standings = [];
            _allBoards = [];
            Boards = [];
            Summary = _main.Online?.IsEnabled == true
                ? "This computer is not approved for the online service yet. See Settings → Online."
                : "Turn on Online in Settings to see leaderboards from everyone.";
            return;
        }

        IsLoading = true;
        Summary = "Loading…";
        try
        {
            bool byTime = LeaderboardByTime;
            Guid me = _main.Online!.OnlinePlayerId(_main.Library.CurrentPlayer);
            var standingsTask = api.GetStandingsAsync(50);
            var page = await api.FindGamesAsync(SearchText, sort: "popular", pageSize: OnlinePageSize);
            var boards = await Task.WhenAll(page.Items.Select(async game =>
            {
                var top = game.Solved > 0 ? (await api.GetLeaderboardAsync(game.Code, byTime)).Items : [];
                var order = byTime ? LeaderboardOrder.Time : LeaderboardOrder.Points;
                var rows = top.Select(s => new LeaderRow(s.Rank ?? 0, ToPlayRecord(s), s.PlayerId == me, false, order)).ToList();
                string creator = game.CreatedBy?.Name is { } name ? $" · by {name}" : "";
                return new GameBoard(game.Name, $"{Format.Atoms(game.Atoms)} · {game.Type}{creator} · {Plural(game.Plays, "play")}",
                    rows, () => PlayOnlineGame(game));
            }));
            var standings = (await standingsTask).Items
                .Select(s => new StandingRow(s.Rank, new PlayerStanding(s.PlayerName, s.FirstPlaces, s.GamesSolved, s.Plays), s.PlayerId == me, s.Rewards))
                .ToList();
            if (version != _loadVersion)
            {
                return; // a newer search started meanwhile
            }
            Standings = standings;
            _allBoards = boards;
            Filter();
            Summary = page.Total == 0
                ? (SearchText.Trim().Length > 0 ? "No online games match." : "No games online yet.")
                : $"{Plural(page.Total, "game")} online" + (page.Total > page.Items.Count ? $" · showing the {page.Items.Count} most played" : "")
                  + $" · {Plural(standings.Count, "player")}";
        }
        catch (Exception e) when (e is ApiException or HttpRequestException or TaskCanceledException)
        {
            if (version == _loadVersion)
            {
                Summary = e is ApiException api2 ? $"The server said: {api2.Message}" : "The server could not be reached.";
                _allBoards = [];
                Boards = [];
            }
        }
        finally
        {
            if (version == _loadVersion)
            {
                IsLoading = false;
                OnPropertyChanged(nameof(IsEmptySearch));
            }
        }
    }

    /// <summary>Adds an online game to the library (if needed) and plays it.</summary>
    private void PlayOnlineGame(GameInfo info)
    {
        if (!_main.RequireAccount("Playing games from the leaderboards"))
        {
            return;
        }
        if (!Layout.TryParse(info.Code, out var layout))
        {
            return;
        }
        var game = _main.Library.FindByLayout(layout) ?? _main.Library.Import(layout, info.Name);
        _main.SaveLibrary();
        _main.Play(layout, game, CurrentTimeLimit);
    }

    private static PlayRecord ToPlayRecord(ScoreInfo s) => new()
    {
        Player = s.PlayerName ?? "",
        Outcome = GameOutcome.Solved,
        Score = s.Score,
        Duration = TimeSpan.FromMilliseconds(s.GameTimeMs),
        TimeLimit = s.TimeLimitSeconds is { } seconds ? TimeSpan.FromSeconds(seconds) : null,
        RaysFired = s.RaysFired,
        PlayedAt = s.AddedAt.ToLocalTime(),
    };

    [RelayCommand]
    private async Task Refresh()
    {
        if (ShowOnline)
        {
            await LoadOnlineAsync();
        }
        else
        {
            LoadLocal();
        }
    }

    // ----- shared -----

    private TimeSpan? CurrentTimeLimit => TimeOption.FromMinutes(_main.Settings.TimeLimitMinutes).Limit;

    private void Filter()
    {
        string search = ShowOnline ? "" : SearchText.Trim(); // online searches on the server
        Boards = _allBoards
            .Where(b => search.Length == 0
                        || b.Name.Contains(search, StringComparison.OrdinalIgnoreCase)
                        || b.Rows.Any(r => r.Player.Contains(search, StringComparison.OrdinalIgnoreCase)))
            .Where(b => !OnlyToBeat || b.Rows.Count == 0 || !b.Rows[0].IsCurrentPlayer)
            .ToList();
    }

    private static string Plural(int n, string word) => n == 1 ? $"1 {word}" : $"{n} {word}s";

    public SyncBarViewModel Sync => _sync ??= new SyncBarViewModel(_main.Online);

    private SyncBarViewModel? _sync;

    public override void OnLeft()
    {
        _sync?.Dispose();
        _searchDelay.Stop();
        _loadVersion++;
        _main.SaveLibrary();
    }

    [RelayCommand]
    private void Back() => _main.ShowHome();

    [RelayCommand]
    private void OpenLibrary() => _main.ShowLibrary();
}

/// <summary>A player's line in the overall ranking.</summary>
/// <param name="rewards">Reward badges (online only; null for this computer's ranking).</param>
public sealed class StandingRow(int rank, PlayerStanding standing, bool isCurrentPlayer, int? rewards = null)
{
    public string RewardsText => rewards?.ToString() ?? "";

    public int Rank => rank;

    public string Player => standing.Player;

    public int FirstPlaces => standing.FirstPlaces;

    public int GamesSolved => standing.GamesSolved;

    public int Plays => standing.Plays;

    public bool IsCurrentPlayer => isCurrentPlayer;
}

/// <summary>One game's leaderboard on the leaderboards page.</summary>
public sealed class GameBoard(string name, string details, IReadOnlyList<LeaderRow> rows, Action play)
{
    public string Name => name;

    public string Details => details;

    public IReadOnlyList<LeaderRow> Rows => rows;

    public bool HasRows => rows.Count > 0;

    public IRelayCommand PlayCommand { get; } = new RelayCommand(play);
}
