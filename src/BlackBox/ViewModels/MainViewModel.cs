using System.IO;
using BlackBox.Core;
using BlackBox.Core.Audio;
using BlackBox.Core.Library;
using BlackBox.Services;
using CommunityToolkit.Mvvm.ComponentModel;

namespace BlackBox.ViewModels;

/// <summary>Owns the library and switches between pages.</summary>
public sealed partial class MainViewModel : ObservableObject
{
    public MainViewModel(GameLibrary library, IDialogService dialogs, ISoundService? sounds = null, TimeProvider? time = null, OnlineService? online = null)
    {
        Library = library;
        Dialogs = dialogs;
        Sounds = sounds ?? new SilentSoundService();
        Online = online;
        if (online is not null)
        {
            online.LibraryUpdated += (_, _) => RefreshAfterDownload();
            online.Notice += (_, message) => ShowToast(message);
            online.BadgesUnlocked += (_, e) => OnBadgesUnlocked(e);
        }
        Time = time ?? TimeProvider.System;
        CurrentPage = new HomeViewModel(this);
    }

    public GameLibrary Library { get; }

    public IDialogService Dialogs { get; }

    public ISoundService Sounds { get; }

    /// <summary>The online scores service (null when not available, e.g. in tests).</summary>
    public OnlineService? Online { get; }

    public TimeProvider Time { get; }

    public AppSettings Settings => Library.Settings;

    [ObservableProperty]
    public partial PageViewModel CurrentPage { get; private set; }

    /// <summary>A short message shown at the top of the window, or null.</summary>
    [ObservableProperty]
    public partial string? Toast { get; private set; }

    private int _toastNumber;

    public static readonly TimeSpan ToastDuration = TimeSpan.FromSeconds(10);

    /// <summary>Shows a message at the top of the window for 10 seconds.</summary>
    public async void ShowToast(string message)
    {
        int number = ++_toastNumber;
        Toast = message;
        await Task.Delay(ToastDuration, Time);
        if (number == _toastNumber)
        {
            Toast = null;
        }
    }

    [CommunityToolkit.Mvvm.Input.RelayCommand]
    private void CloseToast()
    {
        _toastNumber++;
        Toast = null;
    }

    /// <summary>Raised when a page asks to quit the app.</summary>
    public event EventHandler? CloseRequested;

    public bool Navigate(PageViewModel page)
    {
        if (!CurrentPage.TryLeave())
        {
            return false;
        }
        var previous = CurrentPage;
        CurrentPage = page;
        previous.OnLeft();
        // Background music plays during games; it keeps going from one game to the next.
        Sounds.SetMusicWanted(page is GameViewModel);
        return true;
    }

    /// <summary>After online games were downloaded, rebuilds the page on screen if it shows the library's games.</summary>
    private void RefreshAfterDownload()
    {
        PageViewModel? fresh = CurrentPage switch
        {
            HomeViewModel => new HomeViewModel(this),
            LibraryViewModel library => new LibraryViewModel(this, library.SelectedRow?.Game),
            LeaderboardsViewModel { ShowOnline: false } => new LeaderboardsViewModel(this),
            _ => null, // games, the editor and settings are left alone
        };
        if (fresh is not null)
        {
            var previous = CurrentPage;
            CurrentPage = fresh;
            previous.OnLeft();
        }
    }

    public void ShowHome() => Navigate(new HomeViewModel(this));

    /// <summary>Opens the library and syncs it with the online service (at most once a minute).</summary>
    public void ShowLibrary(SavedGame? select = null)
    {
        if (!RequireAccount("The game library"))
        {
            return;
        }
        Navigate(new LibraryViewModel(this, select));
        _ = Online?.SyncIfDueAsync();
    }

    public void ShowSettings() => Navigate(new SettingsViewModel(this));

    public void ShowLeaderboards() => Navigate(new LeaderboardsViewModel(this));

    public void ShowEditor(SavedGame? edit = null)
    {
        if (RequireAccount("Creating games"))
        {
            Navigate(new EditorViewModel(this, edit));
        }
    }

    /// <summary>
    /// The current player is not signed in to an account. Guests only play random games (choosing the atoms and the
    /// time mode), replay them, look at the leaderboards and use the guide. Same as app.isGuest in the web game.
    /// </summary>
    public bool IsGuest => Online?.AccountFor(Library.CurrentPlayer) is null;

    /// <summary>True when the player may use <paramref name="what"/>; a guest is told it needs a free account instead.</summary>
    public bool RequireAccount(string what)
    {
        if (!IsGuest)
        {
            return true;
        }
        if (Dialogs.Confirm("Free account needed",
                $"{what} needs a free account.{Environment.NewLine}{Environment.NewLine}"
                + "As a guest you can play random games with the number of atoms and time mode you choose. A free account "
                + "also puts your scores on the leaderboards and lets you earn reward badges."
                + $"{Environment.NewLine}{Environment.NewLine}Open Settings → Online to sign in or create an account?"))
        {
            ShowSettings();
        }
        return false;
    }

    public void ShowGuide() => Navigate(new GuideViewModel(this));

    public void ShowRewards() => Navigate(new AchievementsViewModel(this));

    /// <summary>New reward badges: a sound and a toast; the page may show them too.</summary>
    private void OnBadgesUnlocked(BadgesUnlockedEventArgs e)
    {
        Sounds.Play(SoundEffect.Achievement);
        var badges = e.Badges;
        ShowToast(badges.Count == 1
            ? $"🏅 Reward unlocked: {badges[0].Title}. {badges[0].Description}"
            : $"🏅 {badges.Count} rewards unlocked: {string.Join(", ", badges.Select(b => b.Title))}");
        CurrentPage.OnBadgesUnlocked(e);
    }

    /// <summary>Starts a game. <paramref name="game"/> is null for a new random game (saved when finished).</summary>
    public void Play(Layout layout, SavedGame? game, TimeSpan? timeLimit) =>
        Navigate(new GameViewModel(this, layout, game, timeLimit));

    public void PlayRandom(int atomCount, TimeSpan? timeLimit) =>
        Play(Layout.Random(atomCount), null, timeLimit);

    /// <summary>Saves the library, reporting (not throwing) disk errors.</summary>
    public bool SaveLibrary()
    {
        try
        {
            Library.Save();
            return true;
        }
        catch (Exception ex) when (ex is IOException or UnauthorizedAccessException)
        {
            Dialogs.Error("Could not save", $"Your games could not be saved to\n{Library.FilePath}\n\n{ex.Message}");
            return false;
        }
    }

    /// <summary>Called when the window is closing. Returns false to cancel.</summary>
    public bool OnClosing()
    {
        if (!CurrentPage.TryLeave())
        {
            return false;
        }
        CurrentPage.OnLeft();
        Sounds.SetMusicWanted(false);
        SaveLibrary();
        return true;
    }

    public void RequestClose() => CloseRequested?.Invoke(this, EventArgs.Empty);
}
