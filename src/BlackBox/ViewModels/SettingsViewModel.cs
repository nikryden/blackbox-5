using System.Collections.ObjectModel;
using BlackBox.Core.Audio;
using BlackBox.Core.Library;
using BlackBox.Services;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;

namespace BlackBox.ViewModels;

/// <summary>Player name and sound settings, including which sound each game event makes.</summary>
public sealed partial class SettingsViewModel : PageViewModel
{
    private readonly MainViewModel _main;

    public SettingsViewModel(MainViewModel main)
    {
        _main = main;
        RefreshPlayers();
        SoundEnabled = main.Settings.SoundEnabled;
        MasterVolume = Math.Round(main.Settings.SoundVolume * 100);
        MusicEnabled = main.Settings.MusicEnabled;
        MusicVolume = Math.Round(main.Settings.MusicVolume * 100);
        Effects = Enum.GetValues<SoundEffect>().Select(e => new EffectSoundRow(e, main)).ToList();
        if (main.Online is { } online)
        {
            ServerUrl = online.ServerUrl;
            online.Changed += OnOnlineChanged;
        }
        RefreshAccounts();
    }

    public IReadOnlyList<EffectSoundRow> Effects { get; }

    // ----- online -----

    public bool OnlineAvailable => _main.Online is not null;

    public bool OnlineEnabled
    {
        get => _main.Online?.IsEnabled == true;
        set
        {
            if (_main.Online is null || value == OnlineEnabled) return;
            _main.Online.SetEnabled(value);
            if (value && _main.Online.State == OnlineState.NotRegistered)
            {
                _ = RunOnline(() => _main.Online.RefreshStatusAsync());
            }
        }
    }

    [ObservableProperty]
    public partial string ServerUrl { get; set; } = "";

    partial void OnServerUrlChanged(string value)
    {
        if (_main.Online is not null && Uri.TryCreate(value.Trim(), UriKind.Absolute, out _))
        {
            _main.Online.SetServerUrl(value);
        }
    }

    [ObservableProperty]
    [NotifyCanExecuteChangedFor(nameof(RegisterCommand), nameof(CheckStatusCommand), nameof(SyncNowCommand))]
    public partial bool IsOnlineBusy { get; private set; }

    public OnlineState OnlineState => _main.Online?.State ?? OnlineState.Off;

    public string OnlineStatusTitle => OnlineState switch
    {
        OnlineState.Off => "Online is off",
        OnlineState.NotRegistered => "Not registered yet",
        OnlineState.Pending => "Waiting for approval",
        OnlineState.Approved => "Connected",
        OnlineState.Rejected => "Not approved",
        _ => "Access revoked",
    };

    public string OnlineStatusText
    {
        get
        {
            var online = _main.Online;
            if (online is null) return "";
            bool accounts = !online.ApprovalRequired;
            string text = OnlineState switch
            {
                OnlineState.Off => "Turn it on to share your scores and games and to see online leaderboards. Nothing is sent before that.",
                OnlineState.NotRegistered when accounts => "Connecting to the server…",
                OnlineState.NotRegistered => "Press Register. The administrator then approves this computer.",
                OnlineState.Pending => "The administrator has been asked to approve this computer. Scores are kept and sent once approved.",
                OnlineState.Approved when accounts && !_main.Library.Players.Any(p => online.AccountFor(p) is not null) =>
                    "Sign in a player below to share their scores and games. Players who are not signed in play only on this computer.",
                OnlineState.Approved => online.Waiting == 0
                    ? (accounts ? "Signed-in players' scores and games are shared." : "Your scores and games are shared.")
                      + (online.LastSync is { } t ? $" Last sent {t:HH:mm}." : "")
                    : $"{online.Waiting} waiting to be sent.",
                OnlineState.Rejected => "The administrator did not approve this computer.",
                _ => "The administrator has turned off access for this computer.",
            };
            if (online.State is OnlineState.Pending or OnlineState.NotRegistered && online.Waiting > 0)
            {
                text += $" {online.Waiting} waiting to be sent.";
            }
            return online.LastError is { } error ? $"{text}\n⚠ {error}" : text;
        }
    }

    public string AppIdText => _main.Online?.AppId is { } id ? $"App ID: {id}" : "";

    public bool CanRegister => OnlineState is OnlineState.NotRegistered && ShowApprovalControls;

    /// <summary>Register / Check status / New key: only when the server works the old way (the administrator approves computers).</summary>
    public bool ShowApprovalControls => _main.Online?.ApprovalRequired == true;

    /// <summary>Players sign in with web accounts (the server has accounts).</summary>
    public bool ShowAccounts => OnlineEnabled && _main.Online is { AccountsAvailable: true };

    // ----- accounts: one per local player -----

    public ObservableCollection<AccountRow> Accounts { get; } = new();

    private void RefreshAccounts()
    {
        Accounts.Clear();
        if (_main.Online is not { } online) return;
        foreach (string player in _main.Library.Players)
        {
            Accounts.Add(new AccountRow(player, online.AccountFor(player)?.Username, this));
        }
    }

    internal void SignIn(AccountRow row)
    {
        if (_main.Online is not { } online) return;
        bool signedIn = _main.Dialogs.SignIn(row.Player,
            (login, password, code) => online.SignInAsync(row.Player, login, password, code),
            online.RegisterUrl, online.ForgotUrl);
        if (!signedIn || online.AccountFor(row.Player) is not { } account) return;
        RefreshAccounts();
        // Scores online show the username; offer to use it here too so both match.
        if (!string.Equals(account.Username, row.Player, StringComparison.Ordinal)
            && _main.Library.ValidatePlayerName(account.Username, row.Player) is null
            && _main.Dialogs.Confirm("Use your username?", $"{row.Player} is signed in as {account.Username}. Rename the player to {account.Username} here too, so the name is the same everywhere?"))
        {
            _main.Library.RenamePlayer(row.Player, account.Username);
            _main.SaveLibrary();
            RefreshPlayers();
            RefreshAccounts();
        }
        _main.ShowToast($"{account.Username} is signed in. Scores are shared from now on.");
    }

    internal async void SignOut(AccountRow row)
    {
        if (_main.Online is not { } online) return;
        if (!_main.Dialogs.Confirm("Sign out", $"Sign {row.Player} out? Their scores are no longer shared from this computer (they stay online).")) return;
        await online.SignOutAsync(row.Player);
        RefreshAccounts();
    }

    [RelayCommand]
    private void CreateAccount()
    {
        if (_main.Online is { } online) _main.Dialogs.OpenWebPage(online.RegisterUrl);
    }

    [RelayCommand]
    private void OpenAccountPage()
    {
        if (_main.Online is { } online) _main.Dialogs.OpenWebPage(online.AccountUrl);
    }

    private bool CanUseOnline() => OnlineEnabled && !IsOnlineBusy;

    [RelayCommand(CanExecute = nameof(CanUseOnline))]
    private Task Register() => RunOnline(() => _main.Online!.RegisterAsync());

    [RelayCommand(CanExecute = nameof(CanUseOnline))]
    private Task CheckStatus() => RunOnline(async () =>
    {
        await _main.Online!.RefreshStatusAsync();
        await _main.Online.SyncAllAsync();
    });

    [RelayCommand(CanExecute = nameof(CanUseOnline))]
    private Task SyncNow() => RunOnline(() => _main.Online!.SyncAllAsync());

    [RelayCommand]
    private void NewKey()
    {
        if (_main.Online is null) return;
        if (_main.Dialogs.Confirm("New key", "Make a new key for this computer? Do this only if the administrator chose \"Allow new key\". You must then register and be approved again."))
        {
            _main.Online.ResetKey();
        }
    }

    private async Task RunOnline(Func<Task> work)
    {
        IsOnlineBusy = true;
        try
        {
            await work();
        }
        finally
        {
            IsOnlineBusy = false;
        }
    }

    private void OnOnlineChanged(object? sender, EventArgs e)
    {
        OnPropertyChanged(nameof(OnlineEnabled));
        OnPropertyChanged(nameof(OnlineState));
        OnPropertyChanged(nameof(OnlineStatusTitle));
        OnPropertyChanged(nameof(OnlineStatusText));
        OnPropertyChanged(nameof(AppIdText));
        OnPropertyChanged(nameof(CanRegister));
        OnPropertyChanged(nameof(ShowApprovalControls));
        OnPropertyChanged(nameof(ShowAccounts));
        RefreshAccounts();
        RegisterCommand.NotifyCanExecuteChanged();
        CheckStatusCommand.NotifyCanExecuteChanged();
        SyncNowCommand.NotifyCanExecuteChanged();
    }

    // ----- players -----

    public ObservableCollection<PlayerRow> Players { get; } = new();

    private void RefreshPlayers()
    {
        RefreshAccounts();
        Players.Clear();
        foreach (string name in _main.Library.Players)
        {
            Players.Add(new PlayerRow(name, name == _main.Library.CurrentPlayer, this));
        }
    }

    [RelayCommand]
    private void AddPlayer()
    {
        string? name = _main.Dialogs.Prompt("Add player", "Name of the new player:",
            validate: text => _main.Library.ValidatePlayerName(text));
        if (name is null) return;
        _main.Library.AddPlayer(name);
        _main.SaveLibrary();
        RefreshPlayers();
    }

    internal void SelectPlayer(PlayerRow row)
    {
        _main.Library.SelectPlayer(row.Name);
        _main.SaveLibrary();
        RefreshPlayers();
    }

    internal void RenamePlayer(PlayerRow row)
    {
        string? name = _main.Dialogs.Prompt("Rename player", $"New name for {row.Name}. Their scores keep their new name.",
            row.Name, text => _main.Library.ValidatePlayerName(text, row.Name));
        if (name is null || name.Trim() == row.Name) return;
        _main.Library.RenamePlayer(row.Name, name);
        _main.SaveLibrary();
        _main.Online?.PlayerRenamed(name.Trim());
        RefreshPlayers();
    }

    internal bool CanRemovePlayer => _main.Library.Players.Count > 1;

    internal void RemovePlayer(PlayerRow row)
    {
        if (!_main.Dialogs.Confirm("Remove player", $"Remove {row.Name} from the player list? Their scores stay in the game history."))
        {
            return;
        }
        _main.Library.RemovePlayer(row.Name);
        _main.SaveLibrary();
        RefreshPlayers();
    }

    [ObservableProperty]
    public partial bool SoundEnabled { get; set; }

    /// <summary>Master volume in percent.</summary>
    [ObservableProperty]
    public partial double MasterVolume { get; set; }

    partial void OnSoundEnabledChanged(bool value) => _main.Settings.SoundEnabled = value;

    partial void OnMasterVolumeChanged(double value) => _main.Settings.SoundVolume = Math.Clamp(value / 100, 0, 1);

    // ----- music -----

    public bool HasMusic => _main.Sounds.MusicTrackCount > 0;

    public string MusicInfo => _main.Sounds.MusicTrackCount switch
    {
        0 => "No music found. Put MP3 files in the Sounds\\musik folder next to the program.",
        1 => "1 track. It plays while you play a game.",
        int n => $"{n} tracks, played in random order while you play a game.",
    };

    [ObservableProperty]
    public partial bool MusicEnabled { get; set; }

    /// <summary>Music volume in percent.</summary>
    [ObservableProperty]
    public partial double MusicVolume { get; set; }

    /// <summary>Plays the music here so the volume can be set by ear.</summary>
    [ObservableProperty]
    public partial bool IsListening { get; set; }

    partial void OnMusicEnabledChanged(bool value)
    {
        _main.Settings.MusicEnabled = value;
        _main.Sounds.UpdateMusic();
        if (!value) IsListening = false;
    }

    partial void OnMusicVolumeChanged(double value) => _main.Settings.MusicVolume = Math.Clamp(value / 100, 0, 1);

    partial void OnIsListeningChanged(bool value) => _main.Sounds.SetMusicWanted(value);

    [RelayCommand]
    private void ResetAllSounds()
    {
        if (!_main.Dialogs.Confirm("Reset sounds", "Use the standard sound for every effect?"))
        {
            return;
        }
        foreach (var row in Effects)
        {
            row.Reset();
        }
    }

    [RelayCommand]
    private void Back() => _main.ShowHome();

    public override void OnLeft()
    {
        if (_main.Online is { } online)
        {
            online.Changed -= OnOnlineChanged;
        }
        _main.SaveLibrary();
        _main.Sounds.DeleteUnusedFiles();
    }
}

/// <summary>A local player's sign-in on the settings page.</summary>
public sealed partial class AccountRow(string player, string? username, SettingsViewModel owner)
{
    public string Player { get; } = player;
    public bool IsSignedIn => username is not null;
    public bool IsSignedOut => username is null;
    public string Status => username is null ? "Not signed in: plays stay on this computer" : $"Signed in as {username}";

    [RelayCommand]
    private void SignIn() => owner.SignIn(this);

    [RelayCommand]
    private void SignOut() => owner.SignOut(this);
}

/// <summary>One player on the settings page.</summary>
public sealed partial class PlayerRow(string name, bool isCurrent, SettingsViewModel owner)
{
    public string Name { get; } = name;

    public bool IsCurrent { get; } = isCurrent;

    public bool CanRemove => owner.CanRemovePlayer;

    [RelayCommand]
    private void Select() => owner.SelectPlayer(this);

    [RelayCommand]
    private void Rename() => owner.RenamePlayer(this);

    [RelayCommand]
    private void Remove() => owner.RemovePlayer(this);
}

public sealed record SoundOption(string Label, SoundSource Source)
{
    public override string ToString() => Label;
}

/// <summary>One game event on the settings page: which sound it makes and how loud.</summary>
public sealed partial class EffectSoundRow : ObservableObject
{
    private readonly MainViewModel _main;
    private bool _loading;

    public EffectSoundRow(SoundEffect effect, MainViewModel main)
    {
        _main = main;
        Effect = effect;
        _loading = true;
        Volume = Math.Round(main.Settings.GetSoundVolume(effect) * 100);
        BuildOptions(main.Settings.GetSoundSource(effect));
        _loading = false;
    }

    public SoundEffect Effect { get; }

    public string Title => SoundCatalog.Title(Effect);

    public string Description => SoundCatalog.Description(Effect);

    public ObservableCollection<SoundOption> Options { get; } = new();

    [ObservableProperty]
    [NotifyPropertyChangedFor(nameof(IsCustomised))]
    public partial SoundOption? SelectedOption { get; set; }

    /// <summary>Volume of this effect in percent of the master volume.</summary>
    [ObservableProperty]
    [NotifyPropertyChangedFor(nameof(IsCustomised))]
    public partial double Volume { get; set; }

    public bool IsCustomised =>
        SelectedOption?.Source != SoundSource.Of(SoundCatalog.DefaultFor(Effect)) || Math.Abs(Volume - 100) > 0.5;

    partial void OnSelectedOptionChanged(SoundOption? value)
    {
        if (_loading || value is null) return;
        Apply(reload: true);
        Preview();
    }

    partial void OnVolumeChanged(double value)
    {
        if (_loading) return;
        Apply(reload: false); // volume is applied when a sound plays, no reload needed
    }

    private void Apply(bool reload)
    {
        var source = SelectedOption?.Source ?? SoundSource.Of(SoundCatalog.DefaultFor(Effect));
        if (source == SoundSource.Of(SoundCatalog.DefaultFor(Effect)) && Math.Abs(Volume - 100) < 0.5)
        {
            _main.Settings.ResetSound(Effect);
        }
        else
        {
            _main.Settings.SetSound(Effect, source, Volume / 100);
        }
        if (reload)
        {
            _main.Sounds.Reload(Effect);
        }
        ResetCommand.NotifyCanExecuteChanged();
    }

    private void BuildOptions(SoundSource current)
    {
        Options.Clear();
        BuiltInSound standard = SoundCatalog.DefaultFor(Effect);
        Options.Add(new SoundOption($"{SoundCatalog.Name(standard)} (standard)", SoundSource.Of(standard)));
        foreach (BuiltInSound sound in Enum.GetValues<BuiltInSound>().Where(s => s != standard))
        {
            Options.Add(new SoundOption(SoundCatalog.Name(sound), SoundSource.Of(sound)));
        }
        if (current.Kind == SoundSourceKind.File)
        {
            Options.Add(new SoundOption($"Your file: {_main.Sounds.DisplayName(current)}", current));
        }
        Options.Add(new SoundOption("No sound", SoundSource.Silent));
        SelectedOption = Options.FirstOrDefault(o => o.Source == current) ?? Options[0];
    }

    [RelayCommand]
    private void Preview()
    {
        if (SelectedOption is { } option)
        {
            _main.Sounds.Preview(option.Source, _main.Settings.SoundVolume * Volume / 100);
        }
    }

    [RelayCommand]
    private void ChooseFile()
    {
        string extensions = string.Join(";", SoundCatalog.SupportedExtensions.Select(e => "*" + e));
        string? path = _main.Dialogs.OpenFile($"Choose a sound for \"{Title}\"", $"Sound files|{extensions}|All files|*.*");
        if (path is null)
        {
            return;
        }
        try
        {
            SoundSource source = _main.Sounds.ImportFile(Effect, path);
            _loading = true;
            BuildOptions(source);
            _loading = false;
            Apply(reload: true);
            Preview();
        }
        catch (InvalidOperationException ex)
        {
            _loading = false;
            _main.Dialogs.Error("Can't use this file", ex.Message);
        }
    }

    private bool CanReset() => IsCustomised;

    [RelayCommand(CanExecute = nameof(CanReset))]
    public void Reset()
    {
        _loading = true;
        Volume = 100;
        BuildOptions(SoundSource.Of(SoundCatalog.DefaultFor(Effect)));
        _loading = false;
        Apply(reload: true);
    }
}
