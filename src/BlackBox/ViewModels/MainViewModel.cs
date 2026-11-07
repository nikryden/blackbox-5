using System.IO;
using BlackBox.Core;
using BlackBox.Core.Library;
using BlackBox.Services;
using CommunityToolkit.Mvvm.ComponentModel;

namespace BlackBox.ViewModels;

/// <summary>Owns the library and switches between pages.</summary>
public sealed partial class MainViewModel : ObservableObject
{
    public MainViewModel(GameLibrary library, IDialogService dialogs, ISoundService? sounds = null, TimeProvider? time = null)
    {
        Library = library;
        Dialogs = dialogs;
        Sounds = sounds ?? new SilentSoundService();
        Time = time ?? TimeProvider.System;
        CurrentPage = new HomeViewModel(this);
    }

    public GameLibrary Library { get; }

    public IDialogService Dialogs { get; }

    public ISoundService Sounds { get; }

    public TimeProvider Time { get; }

    public AppSettings Settings => Library.Settings;

    [ObservableProperty]
    public partial PageViewModel CurrentPage { get; private set; }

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

    public void ShowHome() => Navigate(new HomeViewModel(this));

    public void ShowLibrary(SavedGame? select = null) => Navigate(new LibraryViewModel(this, select));

    public void ShowSettings() => Navigate(new SettingsViewModel(this));

    public void ShowLeaderboards() => Navigate(new LeaderboardsViewModel(this));

    public void ShowEditor(SavedGame? edit = null) => Navigate(new EditorViewModel(this, edit));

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
