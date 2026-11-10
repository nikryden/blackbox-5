using BlackBox.Core;
using BlackBox.Core.Library;
using System.Net.Http;
using BlackBox.Core.Online;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;

namespace BlackBox.ViewModels;

/// <summary>
/// The start page: the main play button, the big menu buttons, the newest games with their leaders, the player,
/// the rules and a folding "New random game". Same as the web game's views/home.js (which also has a demo board).
/// </summary>
public sealed partial class HomeViewModel : PageViewModel
{
    private readonly MainViewModel _main;

    public HomeViewModel(MainViewModel main)
    {
        _main = main;
        SelectedAtomCount = Math.Clamp(main.Settings.RandomAtomCount, AtomCounts[0], AtomCounts[^1]);
        SelectedTime = TimeOption.FromMinutes(main.Settings.TimeLimitMinutes);
        RandomOpen = main.Settings.HomeRandomOpen ?? !IsSignedIn;


        if (main.Library.LegacyImportCount > 0)
        {
            int count = main.Library.LegacyImportCount;
            Notice = $"Imported {count} {(count == 1 ? "game" : "games")} and their scores from the 2012 version of BlackBox.";
        }
        _ = LoadLatestAsync();
        _ = LoadRewardsAsync();
    }

    private static string Plural(int count, string word) => count == 1 ? $"1 {word}" : $"{count} {word}s";

    public int[] AtomCounts { get; } = [3, 4, 5, 6, 7, 8];

    public IReadOnlyList<TimeOption> TimeOptions => TimeOption.All;

    public string LibrarySubtitle
    {
        get
        {
            var games = _main.Library.Games;
            int solvedGames = _main.Library.PlayableGames.Count(g => g.SolvedCount > 0);
            return _main.IsGuest ? "🔒 Free account: every game you play, make or download"
                : games.Count == 0 ? "Every game you play, make or download"
                : $"{Plural(games.Count, "game")} · {solvedGames} solved";
        }
    }

    public string CreateSubtitle => _main.IsGuest
        ? "🔒 Free account: hide the atoms yourself and challenge everyone"
        : "Hide the atoms yourself and challenge everyone";

    public string PlayCodeText => _main.IsGuest ? "🔒 Play a code" : "Play a code";

    public string? Notice { get; }

    [ObservableProperty]
    public partial int SelectedAtomCount { get; set; }

    [ObservableProperty]
    public partial TimeOption SelectedTime { get; set; }

    partial void OnSelectedAtomCountChanged(int value) => _main.Settings.RandomAtomCount = value;

    partial void OnSelectedTimeChanged(TimeOption value) => _main.Settings.TimeLimitMinutes = value.Minutes;

    public override void OnLeft() => _main.SaveLibrary();

    // ----- the main button -----

    /// <summary>
    /// Signed in: a random library game not played yet (else not solved yet). Not signed in: a new random game
    /// with the atoms and time mode chosen under "New random game".
    /// </summary>
    public string PlayButtonText => IsSignedIn ? "Play a random game" : "Play now";

    private bool CanPlay() => !IsSignedIn || _main.Library.RandomToPlay(SelectedPlayer, Random.Shared) is not null;

    [RelayCommand(CanExecute = nameof(CanPlay))]
    private void Play()
    {
        if (!IsSignedIn)
        {
            PlayRandom();
            return;
        }
        if (_main.Library.RandomToPlay(SelectedPlayer, Random.Shared) is { } game)
        {
            _main.Play(game.Layout, game, SelectedTime.Limit);
        }
    }

    /// <summary>Under the main button when signed in.</summary>
    public string? PlayHint => !IsSignedIn ? null
        : _main.Library.RandomToPlay(SelectedPlayer, Random.Shared) is not null
            ? "A game from the library you have not played yet, or not solved yet."
            : _main.Library.PlayableGames.Count > 0
                ? "You have solved every game in your library. Try a new random game below, or create one."
                : "No games in your library yet: open the library to download the online games.";

    // ----- New random game (folds open) -----

    [ObservableProperty]
    public partial bool RandomOpen { get; set; }

    partial void OnRandomOpenChanged(bool value) => _main.Settings.HomeRandomOpen = value;

    [RelayCommand]
    private void ToggleRandom() => RandomOpen = !RandomOpen;

    [RelayCommand]
    private void PlayRandom() => _main.PlayRandom(SelectedAtomCount, SelectedTime.Limit);

    // ----- menu -----

    [RelayCommand]
    private void CreateGame() => _main.ShowEditor();

    [RelayCommand]
    private void OpenLibrary() => _main.ShowLibrary();

    [RelayCommand]
    private void OpenSettings() => _main.ShowSettings();

    [RelayCommand]
    private void OpenLeaderboards() => _main.ShowLeaderboards();

    [RelayCommand]
    private void OpenGuide() => _main.ShowGuide();

    // ----- newest games and their leaders -----

    [ObservableProperty]
    public partial IReadOnlyList<LatestGame> LatestGames { get; private set; } = [];

    /// <summary>"Loading…" or why the list is empty; null when games are shown.</summary>
    [ObservableProperty]
    public partial string? LatestStatus { get; private set; } = "Loading…";

    /// <summary>The newest online games with their leaders; without the online service, the newest library games.</summary>
    private async Task LoadLatestAsync()
    {
        List<LatestGame>? items = null;
        if (_main.Online?.Api is { } api)
        {
            try
            {
                var latest = await api.GetLatestLeadersAsync(5);
                items = latest.Items.Select(g => new LatestGame(g.Name, Format.Atoms(g.Atoms),
                    g.Leader?.PlayerName, g.Leader is { } l ? $"{l.Score} pts · {Format.Duration(TimeSpan.FromMilliseconds(l.GameTimeMs))}" : null,
                    new RelayCommand(() => PlayOnlineGame(g.Code, g.Name)))).ToList();
            }
            catch (Exception e) when (e is ApiException or HttpRequestException or TaskCanceledException)
            {
                // Offline: show this computer's games instead.
            }
        }
        items ??= _main.Library.PlayableGames.Reverse().Take(5).Select(g =>
        {
            var top = g.Leaderboard.FirstOrDefault();
            return new LatestGame(g.Name, Format.Atoms(g.AtomCount), top?.Player,
                top is null ? null : $"{top.Score} pts · {Format.Duration(top.Duration)}",
                new RelayCommand(() =>
                {
                    if (_main.RequireAccount("Playing the games in your library"))
                    {
                        _main.Play(g.Layout, g, SelectedTime.Limit);
                    }
                }));
        }).ToList();
        LatestGames = items;
        LatestStatus = items.Count == 0 ? "No games yet. Create one and be the first on its leaderboard!" : null;
    }

    private void PlayOnlineGame(string code, string name)
    {
        if (!_main.RequireAccount("Playing the games other players made"))
        {
            return;
        }
        if (!Layout.TryParse(code, out var layout))
        {
            return;
        }
        var game = _main.Library.FindByLayout(layout) ?? _main.Library.Import(layout, name);
        _main.SaveLibrary();
        _main.Play(layout, game, SelectedTime.Limit);
    }

    // ----- rewards -----

    [ObservableProperty]
    public partial string RewardsSummary { get; private set; } = "Loading…";

    /// <summary>The three latest badges ("🎯 Sharp eye").</summary>
    [ObservableProperty]
    public partial IReadOnlyList<string> RewardChips { get; private set; } = [];

    private async Task LoadRewardsAsync()
    {
        RewardChips = [];
        if (!IsSignedIn)
        {
            RewardsSummary = "Sign in to earn reward badges for your games, wins and records.";
            return;
        }
        RewardsSummary = "Loading…";
        var info = await _main.Online!.GetRewardsAsync(SelectedPlayer);
        if (info is null)
        {
            RewardsSummary = "The rewards could not be loaded.";
            return;
        }
        RewardsSummary = $"{info.Unlocked} of {info.Total} unlocked";
        RewardChips = info.Items.Where(i => i.Unlocked).OrderByDescending(i => i.UnlockedAt).Take(3)
            .Select(i => $"{Medals.For(i.Group)} {i.Title}").ToList();
    }

    [RelayCommand]
    private void OpenRewards() => _main.ShowRewards();

    // ----- players -----

    public IReadOnlyList<string> Players => _main.Library.Players.ToList();

    public string SelectedPlayer
    {
        get => _main.Library.CurrentPlayer;
        set
        {
            if (value is null || value == _main.Library.CurrentPlayer) return;
            _main.Library.SelectPlayer(value);
            _main.SaveLibrary();
            PlayerChanged();
        }
    }

    private void PlayerChanged()
    {
        OnPropertyChanged(nameof(SelectedPlayer));
        OnPropertyChanged(nameof(AccountText));
        OnPropertyChanged(nameof(IsSignedIn));
        OnPropertyChanged(nameof(PlayButtonText));
        OnPropertyChanged(nameof(PlayHint));
        OnPropertyChanged(nameof(LibrarySubtitle));
        OnPropertyChanged(nameof(CreateSubtitle));
        OnPropertyChanged(nameof(PlayCodeText));
        PlayCommand.NotifyCanExecuteChanged();
        _ = LoadRewardsAsync();
    }

    /// <summary>Whether the current player shares online (signed in), shown under "Playing as" when online is on.</summary>
    public string? AccountText => _main.Online is { IsEnabled: true, AccountsAvailable: true } online
        ? online.AccountFor(SelectedPlayer) is { } account
            ? $"Signed in as {account.Username}: scores are shared"
            : "Not signed in: scores stay on this computer"
        : null;

    public bool IsSignedIn => _main.Online?.AccountFor(SelectedPlayer) is not null;

    [RelayCommand]
    private void AddPlayer()
    {
        string? name = _main.Dialogs.Prompt("Add player", "Name of the new player:",
            validate: text => _main.Library.ValidatePlayerName(text));
        if (name is null)
        {
            return;
        }
        _main.Library.AddPlayer(name);
        _main.SaveLibrary();
        OnPropertyChanged(nameof(Players));
        PlayerChanged();
    }

    [RelayCommand]
    private void PlayCode()
    {
        if (!_main.RequireAccount("Playing a game code"))
        {
            return;
        }
        string? code = _main.Dialogs.Prompt(
            "Play a game code",
            "Enter a game code someone shared with you, for example K3M9-7TQ2-ZX4PA.",
            validate: text => Layout.TryParse(text, out _) ? null : "That is not a valid game code.");
        if (code is null)
        {
            return;
        }
        var game = _main.Library.Import(Layout.Parse(code));
        _main.SaveLibrary();
        _main.Play(game.Layout, game, SelectedTime.Limit);
    }

    [RelayCommand]
    private void Exit() => _main.RequestClose();
}

/// <summary>One of the newest games on the home page, with its leader (null when nobody has solved it).</summary>
public sealed record LatestGame(string Name, string Details, string? Leader, string? LeaderScore, IRelayCommand PlayCommand)
{
    public bool HasLeader => Leader is not null;
}
