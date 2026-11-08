using BlackBox.Core;
using BlackBox.Core.Library;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;

namespace BlackBox.ViewModels;

public sealed partial class HomeViewModel : PageViewModel
{
    private readonly MainViewModel _main;

    public HomeViewModel(MainViewModel main)
    {
        _main = main;
        SelectedAtomCount = Math.Clamp(main.Settings.RandomAtomCount, AtomCounts[0], AtomCounts[^1]);
        SelectedTime = TimeOption.FromMinutes(main.Settings.TimeLimitMinutes);

        var now = main.Time.GetLocalNow();
        var games = main.Library.Games;
        RecentGames = games
            .Where(g => g.LastPlayedHere is not null)
            .OrderByDescending(g => g.LastPlayedHere)
            .Take(5)
            .Select(g => new RecentGame(g, now, game => _main.Play(game.Layout, game, SelectedTime.Limit)))
            .ToList();

        int plays = games.Sum(g => g.PlayCount);
        int solved = games.Sum(g => g.SolvedCount);
        LibrarySummary = games.Count == 0
            ? "No saved games yet. Finished random games and games you create are saved here."
            : $"{Plural(games.Count, "game")} · {Plural(plays, "play")} · {solved} solved";

        if (main.Library.LegacyImportCount > 0)
        {
            int count = main.Library.LegacyImportCount;
            Notice = $"Imported {count} {(count == 1 ? "game" : "games")} and their scores from the 2012 version of BlackBox.";
        }
    }

    private static string Plural(int count, string word) => count == 1 ? $"1 {word}" : $"{count} {word}s";

    public int[] AtomCounts { get; } = [3, 4, 5, 6, 7, 8];

    public IReadOnlyList<TimeOption> TimeOptions => TimeOption.All;

    public IReadOnlyList<RecentGame> RecentGames { get; }

    public bool HasRecentGames => RecentGames.Count > 0;

    public string LibrarySummary { get; }

    public string? Notice { get; }

    [ObservableProperty]
    public partial int SelectedAtomCount { get; set; }

    [ObservableProperty]
    public partial TimeOption SelectedTime { get; set; }

    partial void OnSelectedAtomCountChanged(int value) => _main.Settings.RandomAtomCount = value;

    partial void OnSelectedTimeChanged(TimeOption value) => _main.Settings.TimeLimitMinutes = value.Minutes;

    public override void OnLeft() => _main.SaveLibrary();

    [RelayCommand]
    private void PlayRandom() => _main.PlayRandom(SelectedAtomCount, SelectedTime.Limit);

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
            OnPropertyChanged();
            OnPropertyChanged(nameof(AccountText));
            OnPropertyChanged(nameof(IsSignedIn));
        }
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
        OnPropertyChanged(nameof(SelectedPlayer));
        OnPropertyChanged(nameof(AccountText));
        OnPropertyChanged(nameof(IsSignedIn));
    }

    [RelayCommand]
    private void PlayCode()
    {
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

public sealed class RecentGame(SavedGame game, DateTimeOffset now, Action<SavedGame> play)
{
    public string Name => game.Name;

    public string Details => $"{Format.Atoms(game.AtomCount)} · {Format.Origin(game.Origin)} · {Format.Relative(game.LastPlayedHere, now)}";

    public string Best => game.Best is { } best
        ? $"Best {best.Score} pts · {Format.Duration(best.Duration)}{(string.IsNullOrWhiteSpace(best.Player) ? "" : $" · {best.Player}")}"
        : "Not solved yet";

    public IRelayCommand PlayCommand { get; } = new RelayCommand(() => play(game));
}
