using System.IO;
using System.Net;
using System.Net.Http;
using System.Security.Cryptography;
using System.Windows.Threading;
using BlackBox.Core.Library;
using BlackBox.Core.Online;

namespace BlackBox.Services;

/// <summary>Where this app stands with the online service.</summary>
public enum OnlineState
{
    Off,
    NotRegistered,
    Pending,
    Approved,
    Rejected,
    Revoked,
}

/// <summary>
/// Connects the app to the online scores service: the app's key (protected with Windows DPAPI),
/// registration, and an outbox that sends finished games and scores in the background.
/// Nothing is sent until the user turns online on.
/// </summary>
public sealed class OnlineService : IDisposable
{
    private static readonly TimeSpan RetryInterval = TimeSpan.FromMinutes(2);

    private readonly GameLibrary _library;
    private readonly string _keyFile;
    private readonly OnlineOutbox _outbox;
    private readonly DispatcherTimer _retry;
    private ApiClient? _api;
    private ECDsa? _key;

    public OnlineService(GameLibrary library)
    {
        _library = library;
        string folder = Path.GetDirectoryName(Path.GetFullPath(library.FilePath))!;
        _keyFile = Path.Combine(folder, "online-key.dat");
        _outbox = new OnlineOutbox(Path.Combine(folder, "online-outbox.json"));
        // Random games are not shared: drop anything about them that an older version queued.
        _outbox.RemoveWhere(i => i.Kind is OutboxKind.UploadGame or OutboxKind.SubmitScore
                                 && _library.Games.FirstOrDefault(g => g.Code == i.Code) is { Origin: GameOrigin.Random, OnServer: false });
        _retry = new DispatcherTimer { Interval = RetryInterval };
        _retry.Tick += async (_, _) => await SyncAsync();
        if (Settings.Enabled)
        {
            _retry.Start();
        }
    }

    /// <summary>A short message for the user (shown as a toast), e.g. that a new game already exists online.</summary>
    public event EventHandler<string>? Notice;

    /// <summary>Raised (on the UI thread) when the state, the queue or the last message changes.</summary>
    public event EventHandler? Changed;

    private OnlineSettings Settings => _library.Settings.Online;

    public bool IsEnabled => Settings.Enabled;

    public OnlineState State => !Settings.Enabled ? OnlineState.Off : Settings.Status switch
    {
        "pending" => OnlineState.Pending,
        "approved" => OnlineState.Approved,
        "rejected" => OnlineState.Rejected,
        "revoked" => OnlineState.Revoked,
        _ => OnlineState.NotRegistered,
    };

    public bool IsApproved => State == OnlineState.Approved;

    public int Waiting => _outbox.Count;

    /// <summary>Last problem talking to the server, or null.</summary>
    public string? LastError { get; private set; }

    public DateTimeOffset? LastSync { get; private set; }

    public Guid? AppId => Settings.AppId;

    public string ServerUrl => Settings.ServerUrl;

    // ----- turning it on -----

    public void SetEnabled(bool enabled)
    {
        Settings.Enabled = enabled;
        if (enabled)
        {
            Settings.AppId ??= Guid.NewGuid();
            _retry.Start();
        }
        else
        {
            _retry.Stop();
        }
        Save();
        RaiseChanged();
    }

    public void SetServerUrl(string url)
    {
        url = OnlineSettings.Normalize(url);
        if (url == Settings.ServerUrl)
        {
            return;
        }
        Settings.ServerUrl = url;
        Settings.Status = "";
        ResetClient();
        Save();
        RaiseChanged();
    }

    /// <summary>Sends this app's public key to the server. The administrator must then approve it.</summary>
    public async Task RegisterAsync()
    {
        await RunAsync(async api =>
        {
            await api.GetInfoAsync();
            var info = await api.RegisterAsync($"BlackBox on {Environment.MachineName}", Environment.MachineName, AppVersion);
            Settings.Status = info.Status;
        });
        if (IsApproved)
        {
            await SyncAllAsync();
        }
    }

    /// <summary>Asks the server whether this app has been approved (and downloads everything once it is).</summary>
    public async Task RefreshStatusAsync()
    {
        if (!Settings.Enabled)
        {
            return;
        }
        await RunAsync(async api =>
        {
            try
            {
                Settings.Status = (await api.GetMeAsync()).Status;
            }
            catch (ApiException e) when (e.Status == HttpStatusCode.Unauthorized && e.Message.Contains("Unknown app", StringComparison.OrdinalIgnoreCase))
            {
                Settings.Status = ""; // not registered (or the administrator deleted it / allowed a new key)
            }
        });
    }

    /// <summary>Makes a new key. Needed if the administrator chose "Allow new key"; the app must then be approved again.</summary>
    public void ResetKey()
    {
        ResetClient();
        try
        {
            File.Delete(_keyFile);
        }
        catch (IOException)
        {
        }
        Settings.Status = "";
        Save();
        RaiseChanged();
    }

    // ----- sending -----

    /// <summary>Queues a finished play (and its game) and tries to send it.</summary>
    public void ScoreFinished(SavedGame game, PlayRecord play, IReadOnlyList<int> rays, IEnumerable<string> guesses)
    {
        if (!Settings.Enabled || !IsShared(game))
        {
            return;
        }
        Guid playerId = _library.PlayerId(play.Player);
        _outbox.Add(new OutboxItem
        {
            Kind = OutboxKind.SubmitScore,
            PlayerId = playerId,
            PlayerName = play.Player,
            Code = game.Code,
            Name = game.Name,
            GameType = TypeOf(game),
            AddedAt = DateTimeOffset.UtcNow,
            Score = new ScoreRequest(
                play.ScoreId ??= Guid.NewGuid(), playerId, play.Outcome.ToString(), rays.ToList(), guesses.ToList(),
                Math.Max(1, (int)Math.Round(play.Duration.TotalMilliseconds)),
                play.TimeLimit is { } limit ? (int)limit.TotalSeconds : null,
                play.PlayedAt, play.Score),
        });
        _ = SyncAsync();
    }

    /// <summary>
    /// Shares a game made in the editor (the current player becomes its creator online).
    /// If the same atoms are already online, nothing is uploaded and the user is told so.
    /// </summary>
    public async void GameCreated(SavedGame game)
    {
        if (!Settings.Enabled || game.Origin == GameOrigin.Random)
        {
            return;
        }
        if (IsApproved)
        {
            GameInfo? existing = null;
            await RunAsync(async api =>
            {
                try
                {
                    existing = await api.GetGameAsync(game.Code);
                }
                catch (ApiException e) when (e.Status == HttpStatusCode.NotFound)
                {
                    // Not online yet: upload it below.
                }
            });
            if (existing is not null)
            {
                game.OnServer = true;
                Save();
                string by = existing.CreatedBy?.Name is { Length: > 0 } name ? $" by {name}" : "";
                Notice?.Invoke(this, $"This game already exists online as “{existing.Name}”{by}. It was saved here but not uploaded.");
                LibraryUpdated?.Invoke(this, EventArgs.Empty);
                return;
            }
        }
        // Queued (also when offline); the server never makes a second copy of the same atoms.
        string player = _library.CurrentPlayer;
        _outbox.Add(new OutboxItem
        {
            Kind = OutboxKind.UploadGame, PlayerId = _library.PlayerId(player), PlayerName = player,
            Code = game.Code, Name = game.Name, GameType = TypeOf(game), AddedAt = DateTimeOffset.UtcNow,
        });
        await SyncAsync();
    }

    /// <summary>Random games stay on this computer unless the same game is already online.</summary>
    private static bool IsShared(SavedGame game) => game.Origin != GameOrigin.Random || game.OnServer;

    /// <summary>True if the game was made by one of this computer's players, who may rename or delete it online.</summary>
    public bool IsLocalCreator(SavedGame game) =>
        Settings.Enabled && _library.Players.Contains(game.Author, StringComparer.OrdinalIgnoreCase);

    public void GameRenamed(SavedGame game)
    {
        if (IsLocalCreator(game))
        {
            _outbox.Add(new OutboxItem
            {
                Kind = OutboxKind.RenameGame, PlayerId = _library.PlayerId(game.Author), PlayerName = game.Author,
                Code = game.Code, Name = game.Name, AddedAt = DateTimeOffset.UtcNow,
            });
            _ = SyncAsync();
        }
    }

    public void GameDeletedOnline(SavedGame game)
    {
        if (IsLocalCreator(game))
        {
            _outbox.Add(new OutboxItem
            {
                Kind = OutboxKind.DeleteGame, PlayerId = _library.PlayerId(game.Author), PlayerName = game.Author,
                Code = game.Code, AddedAt = DateTimeOffset.UtcNow,
            });
            _ = SyncAsync();
        }
    }

    public void PlayerRenamed(string newName)
    {
        if (Settings.Enabled)
        {
            _outbox.Add(new OutboxItem
            {
                Kind = OutboxKind.SavePlayer, PlayerId = _library.PlayerId(newName), PlayerName = newName, AddedAt = DateTimeOffset.UtcNow,
            });
            _ = SyncAsync();
        }
    }

    /// <summary>Sends what is waiting (only once the app is approved).</summary>
    public async Task SyncAsync()
    {
        if (!Settings.Enabled || Settings.AppId is null)
        {
            return;
        }
        if (!IsApproved)
        {
            await RefreshStatusAsync();
            if (!IsApproved)
            {
                return;
            }
        }
        if (_outbox.Count == 0)
        {
            return;
        }
        var sending = _outbox.Items.Where(i => i.Kind is OutboxKind.UploadGame or OutboxKind.SubmitScore).Select(i => i.Code).ToHashSet();
        await RunAsync(async api =>
        {
            var result = await _outbox.FlushAsync(api);
            var stillWaiting = _outbox.Items.Select(i => i.Code).ToHashSet();
            bool marked = false;
            foreach (var game in _library.Games.Where(g => !g.OnServer && sending.Contains(g.Code) && !stillWaiting.Contains(g.Code)))
            {
                game.OnServer = true;
                marked = true;
            }
            if (marked)
            {
                LibraryUpdated?.Invoke(this, EventArgs.Empty);
            }
            if (result.AppStatus is not null)
            {
                Settings.Status = result.AppStatus;
            }
            LastError = result.Error;
            if (result.Error is null)
            {
                LastSync = DateTimeOffset.Now;
            }
        });
    }

    /// <summary>True while a sync (send + download) is running.</summary>
    public bool IsSyncing { get; private set; }

    /// <summary>A short summary of the last download, e.g. "12 online games · 3 new".</summary>
    public string? LastDownload { get; private set; }

    /// <summary>Raised (on the UI thread) after games and plays were downloaded into the library.</summary>
    public event EventHandler? LibraryUpdated;

    /// <summary>
    /// Sends what is waiting, then downloads every online game with all its plays into the library,
    /// so they appear in the library and on the leaderboards and can be played.
    /// </summary>
    public async Task SyncAllAsync()
    {
        if (IsSyncing || !Settings.Enabled)
        {
            return;
        }
        IsSyncing = true;
        RaiseChanged();
        try
        {
            await SyncAsync();
            if (!IsApproved)
            {
                return;
            }
            OnlineMergeResult? merged = null;
            await RunAsync(async api =>
            {
                var games = await api.DownloadAllAsync();
                merged = _library.MergeOnline(games);
                LastSync = DateTimeOffset.Now;
            });
            if (merged is { } m)
            {
                LastDownload = $"{m.GamesOnServer} online {(m.GamesOnServer == 1 ? "game" : "games")}"
                    + (m.GamesAdded > 0 ? $" · {m.GamesAdded} new" : "")
                    + (m.PlaysAdded > 0 ? $" · {m.PlaysAdded} new {(m.PlaysAdded == 1 ? "result" : "results")}" : "");
                Save();
                LibraryUpdated?.Invoke(this, EventArgs.Empty);
            }
        }
        finally
        {
            IsSyncing = false;
            RaiseChanged();
        }
    }

    // ----- reading -----

    /// <summary>The API client, once approved (for leaderboards and finding games). Null otherwise.</summary>
    public ApiClient? Api => IsApproved ? GetClient() : null;

    // ----- helpers -----

    private static string TypeOf(SavedGame game) => game.Origin == GameOrigin.Random ? "Random" : "Created";

    private static string AppVersion =>
        typeof(OnlineService).Assembly.GetName().Version is { } v ? $"{v.Major}.{v.Minor}.{v.Build}" : "3.0.0";

    private async Task RunAsync(Func<ApiClient, Task> work)
    {
        try
        {
            await work(GetClient());
            LastError = null;
        }
        catch (ApiException e)
        {
            if (e.AppStatus is { } status)
            {
                Settings.Status = status;
                LastError = null;
            }
            else
            {
                LastError = e.Status == HttpStatusCode.Conflict
                    ? "This app's key does not match the server. Ask the administrator to allow a new key, then press \"New key\"."
                    : e.Message;
            }
        }
        catch (Exception e) when (e is HttpRequestException or TaskCanceledException or IOException)
        {
            LastError = "The server could not be reached.";
        }
        catch (Exception e) when (e is ArgumentException or CryptographicException)
        {
            LastError = e.Message;
        }
        Save();
        RaiseChanged();
    }

    private ApiClient GetClient()
    {
        Settings.AppId ??= Guid.NewGuid();
        _key ??= LoadOrCreateKey();
        return _api ??= new ApiClient(Settings.ServerUrl, Settings.AppId.Value, _key);
    }

    private void ResetClient()
    {
        _api?.Dispose();
        _api = null;
        _key?.Dispose();
        _key = null;
    }

    /// <summary>The app's private key, stored encrypted for this Windows user (DPAPI).</summary>
    private ECDsa LoadOrCreateKey()
    {
        var key = ECDsa.Create(ECCurve.NamedCurves.nistP256);
        if (File.Exists(_keyFile))
        {
            try
            {
                byte[] pkcs8 = ProtectedData.Unprotect(File.ReadAllBytes(_keyFile), null, DataProtectionScope.CurrentUser);
                key.ImportPkcs8PrivateKey(pkcs8, out _);
                CryptographicOperations.ZeroMemory(pkcs8);
                return key;
            }
            catch (CryptographicException)
            {
                // Unreadable (e.g. copied from another computer): make a new one; the admin must allow it.
            }
        }
        byte[] fresh = key.ExportPkcs8PrivateKey();
        File.WriteAllBytes(_keyFile, ProtectedData.Protect(fresh, null, DataProtectionScope.CurrentUser));
        CryptographicOperations.ZeroMemory(fresh);
        return key;
    }

    private void Save()
    {
        try
        {
            _library.Save();
        }
        catch (Exception e) when (e is IOException or UnauthorizedAccessException)
        {
            System.Diagnostics.Debug.WriteLine($"BlackBox online: could not save settings: {e.Message}");
        }
    }

    private void RaiseChanged() => Changed?.Invoke(this, EventArgs.Empty);

    public void Dispose()
    {
        _retry.Stop();
        ResetClient();
    }
}
