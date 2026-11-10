using System.IO;
using System.Net;
using System.Net.Http;
using System.Security.Cryptography;
using System.Text;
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

/// <summary>What happened when a player tried to sign in.</summary>
public enum SignInOutcome
{
    SignedIn,
    /// <summary>The account has two-factor authentication: ask for the code and try again.</summary>
    NeedsCode,
    /// <summary>The site requires 2FA and the account has none yet: it must be set up on the web.</summary>
    NeedsTwoFactorSetup,
    Failed,
}

public sealed record SignInResult(SignInOutcome Outcome, string? Message = null, string? Url = null);

/// <summary>
/// Connects the app to the online scores service: the app's key (protected with Windows DPAPI), registration,
/// sign-in of local players with their accounts, and an outbox that sends finished games and scores in the
/// background. Nothing is sent until the user turns online on, and only plays of signed-in players are shared
/// (unless the server still works the old way, where the administrator approves each computer).
/// </summary>
/// <summary>Reward badges a signed-in player has just unlocked (see <see cref="OnlineService.BadgesUnlocked"/>).</summary>
public sealed class BadgesUnlockedEventArgs(string player, IReadOnlyList<AchievementInfo> badges) : EventArgs
{
    public string Player { get; } = player;

    public IReadOnlyList<AchievementInfo> Badges { get; } = badges;
}

public sealed class OnlineService : IDisposable
{
    private static readonly TimeSpan RetryInterval = TimeSpan.FromMinutes(2);
    private static readonly byte[] TokenEntropy = "BlackBox account token"u8.ToArray();

    private readonly GameLibrary _library;
    private readonly string _keyFile;
    private readonly OnlineOutbox _outbox;
    private readonly DispatcherTimer _retry;
    private readonly Dictionary<Guid, ApiClient> _userClients = new();
    private readonly HashSet<(Guid User, string Badge)> _shownBadges = new();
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

    /// <summary>Raised (on the UI thread) once per badge when a signed-in player unlocked reward badges.</summary>
    public event EventHandler<BadgesUnlockedEventArgs>? BadgesUnlocked;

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

    /// <summary>What the server said about itself (accounts, approval, links), once known.</summary>
    public ServiceInfo? Server { get; private set; }

    /// <summary>
    /// True when the server works the old way: the administrator approves each computer, and approved computers
    /// share plays of all their players (also for servers without accounts, API 1.0). False until the server has
    /// answered, so nothing is shared without a sign-in by mistake.
    /// </summary>
    public bool ApprovalRequired => Server is not null && (Server.AppApprovalRequired || !Server.Accounts);

    /// <summary>True when the server has user accounts (players sign in to share).</summary>
    public bool AccountsAvailable => Server?.Accounts == true;

    /// <summary>Web pages for accounts (create, forgot password, settings), from the server or built from its address.</summary>
    public string RegisterUrl => Server?.RegisterUrl ?? Settings.ServerUrl + "/register";

    public string ForgotUrl => Server?.ForgotUrl ?? Settings.ServerUrl + "/forgot";

    public string AccountUrl => Server?.AccountUrl ?? Settings.ServerUrl + "/account";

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
        Settings.Accounts.Clear(); // accounts belong to a server
        Server = null;
        ResetClient();
        Save();
        RaiseChanged();
    }

    /// <summary>Sends this app's public key to the server (approved at once unless the administrator approves computers).</summary>
    public async Task RegisterAsync()
    {
        await RunAsync(async api =>
        {
            Server = await api.GetInfoAsync();
            var info = await api.RegisterAsync($"BlackBox on {Environment.MachineName}", Environment.MachineName, AppVersion);
            Settings.Status = info.Status;
        });
        if (IsApproved)
        {
            await SyncAllAsync();
        }
    }

    /// <summary>
    /// Asks the server how it works and whether this app is approved. Registers this computer the first time
    /// (on servers with accounts that is all it takes; the old way the administrator must then approve it).
    /// </summary>
    public async Task RefreshStatusAsync()
    {
        if (!Settings.Enabled)
        {
            return;
        }
        await RunAsync(async api =>
        {
            Server = await api.GetInfoAsync();
            try
            {
                Settings.Status = (await api.GetMeAsync()).Status;
            }
            catch (ApiException e) when (e.Status == HttpStatusCode.Unauthorized && e.Message.Contains("Unknown app", StringComparison.OrdinalIgnoreCase))
            {
                Settings.Status = ""; // not registered (or the administrator deleted it / allowed a new key)
            }
            if (Settings.Status == "" && Server.Accounts)
            {
                Settings.Status = (await api.RegisterAsync($"BlackBox on {Environment.MachineName}", Environment.MachineName, AppVersion)).Status;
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
        Settings.Accounts.Clear(); // sign-ins are tied to the key
        Save();
        RaiseChanged();
    }

    // ----- accounts -----

    /// <summary>The account a local player is signed in with, or null.</summary>
    public PlayerAccount? AccountFor(string player) => _library.AccountFor(player);

    /// <summary>Signs a local player in. On success their plays are shared from now on.</summary>
    public async Task<SignInResult> SignInAsync(string player, string login, string password, string? code)
    {
        if (!Settings.Enabled)
        {
            return new SignInResult(SignInOutcome.Failed, "Turn on online first.");
        }
        if (State is OnlineState.NotRegistered || Server is null)
        {
            await RefreshStatusAsync();
        }
        if (State is OnlineState.Rejected or OnlineState.Revoked)
        {
            return new SignInResult(SignInOutcome.Failed, "The administrator has turned off access for this computer.");
        }
        if (Server is { Accounts: false })
        {
            return new SignInResult(SignInOutcome.Failed, "This server has no user accounts yet.");
        }
        try
        {
            var result = await GetClient().LoginAsync(login.Trim(), password, string.IsNullOrWhiteSpace(code) ? null : code.Trim(),
                $"{Environment.MachineName} ({player})");
            Settings.Accounts[player] = new PlayerAccount
            {
                UserId = result.User.UserId,
                Username = result.User.Username,
                PlayerId = result.User.PlayerId,
                ProtectedToken = Protect(result.Token),
                SignedInAt = DateTimeOffset.UtcNow,
            };
            _userClients.Remove(result.User.UserId);
            LastError = null;
            Save();
            RaiseChanged();
            _ = SyncAsync();
            return new SignInResult(SignInOutcome.SignedIn);
        }
        catch (ApiException e) when (e.TwoFactor is "required")
        {
            return new SignInResult(SignInOutcome.NeedsCode);
        }
        catch (ApiException e) when (e.TwoFactor is "invalid")
        {
            return new SignInResult(SignInOutcome.NeedsCode, "That code is not valid. Use the current code from your authenticator app, or a recovery code.");
        }
        catch (ApiException e) when (e.TwoFactor is "setup_required")
        {
            return new SignInResult(SignInOutcome.NeedsTwoFactorSetup, e.Problem.Detail, e.Problem.Errors?.GetValueOrDefault("url") ?? AccountUrl);
        }
        catch (ApiException e) when (e.AppStatus is { } status)
        {
            Settings.Status = status;
            Save();
            RaiseChanged();
            return new SignInResult(SignInOutcome.Failed, status == "pending"
                ? "This computer is waiting for the administrator's approval."
                : "The administrator has turned off access for this computer.");
        }
        catch (ApiException e)
        {
            return new SignInResult(SignInOutcome.Failed, e.Problem.Detail ?? e.Message);
        }
        catch (Exception e) when (e is HttpRequestException or TaskCanceledException or IOException)
        {
            return new SignInResult(SignInOutcome.Failed, "The server could not be reached.");
        }
        catch (Exception e) when (e is ArgumentException or CryptographicException)
        {
            return new SignInResult(SignInOutcome.Failed, e.Message);
        }
    }

    /// <summary>Signs a local player out (here and on the server). Their changes that were not sent are dropped.</summary>
    public async Task SignOutAsync(string player)
    {
        if (AccountFor(player) is not { } account)
        {
            return;
        }
        var client = ClientFor(account.UserId);
        Settings.Accounts.Remove(player);
        _userClients.Remove(account.UserId);
        _outbox.RemoveWhere(i => i.UserId == account.UserId);
        Save();
        RaiseChanged();
        if (client is not null)
        {
            try
            {
                await client.LogoutAsync();
            }
            catch (Exception e) when (e is ApiException or HttpRequestException or TaskCanceledException or IOException)
            {
                // Signed out here anyway; the account page on the web lists apps that are still signed in.
            }
        }
    }

    // ----- sending -----

    /// <summary>Who an online change is made as: the player's account, or (the old way) the app's own player. Null: not shared.</summary>
    private (Guid PlayerId, string Name, Guid? UserId)? OnlineIdentity(string player)
    {
        if (AccountFor(player) is { } account)
        {
            return (account.PlayerId, account.Username, account.UserId);
        }
        return ApprovalRequired ? (_library.PlayerId(player), player, null) : null;
    }

    /// <summary>Queues a finished play (and its game) and tries to send it. Only signed-in players are shared.</summary>
    public void ScoreFinished(SavedGame game, PlayRecord play, IReadOnlyList<int> rays, IEnumerable<string> guesses,
        IReadOnlyList<IReadOnlyList<string>> wrongChecks)
    {
        if (!Settings.Enabled || !IsShared(game) || OnlineIdentity(play.Player) is not { } who)
        {
            return;
        }
        _outbox.Add(new OutboxItem
        {
            Kind = OutboxKind.SubmitScore,
            PlayerId = who.PlayerId,
            PlayerName = who.Name,
            UserId = who.UserId,
            Code = game.Code,
            Name = game.Name,
            GameType = TypeOf(game),
            AddedAt = DateTimeOffset.UtcNow,
            Score = new ScoreRequest(
                play.ScoreId ??= Guid.NewGuid(), who.PlayerId, play.Outcome.ToString(), rays.ToList(), guesses.ToList(),
                Math.Max(1, (int)Math.Round(play.Duration.TotalMilliseconds)),
                play.TimeLimit is { } limit ? (int)limit.TotalSeconds : null,
                play.PlayedAt, play.Score, wrongChecks),
        });
        _ = SyncAsync();
    }

    /// <summary>
    /// Shares a game made in the editor (the current player becomes its creator online).
    /// If the same atoms are already online, nothing is uploaded and the user is told so.
    /// </summary>
    public async void GameCreated(SavedGame game)
    {
        string player = _library.CurrentPlayer;
        if (!Settings.Enabled || game.Origin == GameOrigin.Random || OnlineIdentity(player) is not { } who)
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
        _outbox.Add(new OutboxItem
        {
            Kind = OutboxKind.UploadGame, PlayerId = who.PlayerId, PlayerName = who.Name, UserId = who.UserId,
            Code = game.Code, Name = game.Name, GameType = TypeOf(game), AddedAt = DateTimeOffset.UtcNow,
        });
        await SyncAsync();
    }

    /// <summary>Random games stay on this computer unless the same game is already online.</summary>
    private static bool IsShared(SavedGame game) => game.Origin != GameOrigin.Random || game.OnServer;

    /// <summary>True if the game was made by one of this computer's players who can change it online (signed in, or the old way).</summary>
    public bool IsLocalCreator(SavedGame game) =>
        Settings.Enabled && _library.Players.Contains(game.Author, StringComparer.OrdinalIgnoreCase) && OnlineIdentity(game.Author) is not null;

    public void GameRenamed(SavedGame game)
    {
        if (IsLocalCreator(game) && OnlineIdentity(game.Author) is { } who)
        {
            _outbox.Add(new OutboxItem
            {
                Kind = OutboxKind.RenameGame, PlayerId = who.PlayerId, PlayerName = who.Name, UserId = who.UserId,
                Code = game.Code, Name = game.Name, AddedAt = DateTimeOffset.UtcNow,
            });
            _ = SyncAsync();
        }
    }

    public void GameDeletedOnline(SavedGame game)
    {
        if (IsLocalCreator(game) && OnlineIdentity(game.Author) is { } who)
        {
            _outbox.Add(new OutboxItem
            {
                Kind = OutboxKind.DeleteGame, PlayerId = who.PlayerId, PlayerName = who.Name, UserId = who.UserId,
                Code = game.Code, AddedAt = DateTimeOffset.UtcNow,
            });
            _ = SyncAsync();
        }
    }

    /// <summary>The old way only: a renamed player keeps their online player, with the new name. Accounts keep the username.</summary>
    public void PlayerRenamed(string newName)
    {
        if (Settings.Enabled && AccountFor(newName) is null && ApprovalRequired)
        {
            _outbox.Add(new OutboxItem
            {
                Kind = OutboxKind.SavePlayer, PlayerId = _library.PlayerId(newName), PlayerName = newName, AddedAt = DateTimeOffset.UtcNow,
            });
            _ = SyncAsync();
        }
    }

    /// <summary>Sends what is waiting (once the app is approved).</summary>
    public async Task SyncAsync()
    {
        if (!Settings.Enabled || Settings.AppId is null)
        {
            return;
        }
        if (!IsApproved || Server is null)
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
            var result = await _outbox.FlushAsync(api, ClientFor);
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
            foreach (Guid user in result.SignedOut ?? [])
            {
                if (_library.PlayerFor(user) is { } player)
                {
                    Settings.Accounts.Remove(player);
                    _userClients.Remove(user);
                    Notice?.Invoke(this, $"{player} was signed out of the online service. Sign in again in Settings → Online to share scores.");
                }
            }
            if (result.UserProblem is { } problem)
            {
                Notice?.Invoke(this, problem);
            }
            foreach (var group in (result.Unlocked ?? []).GroupBy(u => u.UserId))
            {
                Announce(group.Key, group.Select(u => u.Badge));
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

    private DateTimeOffset? _lastAutoSync;

    /// <summary>
    /// Syncs when the library is opened, unless one was started less than a minute ago,
    /// so going back and forth between pages doesn't ask the server every time.
    /// </summary>
    public Task SyncIfDueAsync()
    {
        var now = DateTimeOffset.Now;
        var last = new[] { _lastAutoSync, LastSync }.Max();
        if (!Settings.Enabled || IsSyncing || (last is { } t && now - t < TimeSpan.FromMinutes(1)))
        {
            return Task.CompletedTask;
        }
        _lastAutoSync = now;
        return SyncAllAsync();
    }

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

    /// <summary>A local player's ID online: their account's player when signed in, else the app's own player ID.</summary>
    public Guid OnlinePlayerId(string player) => AccountFor(player)?.PlayerId ?? _library.PlayerId(player);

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

    // ----- rewards (badges): only signed-in players earn them; the server decides -----

    /// <summary>The player's badges (null when not signed in or offline). Badges not shown yet are announced.</summary>
    public async Task<AchievementsInfo?> GetRewardsAsync(string player)
    {
        if (!Settings.Enabled || AccountFor(player) is not { } account || ClientFor(account.UserId) is not { } client)
        {
            return null;
        }
        try
        {
            var info = await client.GetMyAchievementsAsync();
            Announce(account.UserId, info.Unseen ?? []);
            return info;
        }
        catch (Exception e) when (e is ApiException or HttpRequestException or TaskCanceledException or IOException)
        {
            return null;
        }
    }

    /// <summary>Every badge with nothing unlocked, for players who are not signed in (null when offline).</summary>
    public async Task<AchievementsInfo?> GetRewardCatalogAsync()
    {
        if (Api is not { } api)
        {
            return null;
        }
        try
        {
            return await api.GetAchievementCatalogAsync();
        }
        catch (Exception e) when (e is ApiException or HttpRequestException or TaskCanceledException or IOException)
        {
            return null;
        }
    }

    /// <summary>The player finished the how-to-play guide: the "Learner" badge, when signed in.</summary>
    public async void GuideFinished(string player)
    {
        if (!Settings.Enabled || AccountFor(player) is not { } account || ClientFor(account.UserId) is not { } client)
        {
            return;
        }
        try
        {
            Announce(account.UserId, (await client.GuideDoneAsync()).Unlocked ?? []);
        }
        catch (Exception e) when (e is ApiException or HttpRequestException or TaskCanceledException or IOException)
        {
            // Offline: it is earned the next time.
        }
    }

    /// <summary>Raises <see cref="BadgesUnlocked"/> for badges not shown yet in this session and tells the server they were shown.</summary>
    private async void Announce(Guid userId, IEnumerable<AchievementInfo> badges)
    {
        var fresh = badges.Where(b => _shownBadges.Add((userId, b.Id))).ToList();
        if (fresh.Count == 0 || _library.PlayerFor(userId) is not { } player)
        {
            return;
        }
        BadgesUnlocked?.Invoke(this, new BadgesUnlockedEventArgs(player, fresh));
        try
        {
            if (ClientFor(userId) is { } client)
            {
                await client.MarkAchievementsSeenAsync(fresh.Select(b => b.Id));
            }
        }
        catch (Exception e) when (e is ApiException or HttpRequestException or TaskCanceledException or IOException)
        {
            // Shown again next time; harmless.
        }
    }

    private ApiClient GetClient()
    {
        Settings.AppId ??= Guid.NewGuid();
        _key ??= LoadOrCreateKey();
        return _api ??= new ApiClient(Settings.ServerUrl, Settings.AppId.Value, _key);
    }

    /// <summary>The client for a signed-in user's changes (with their token), or null when nobody here is signed in as them.</summary>
    private ApiClient? ClientFor(Guid userId)
    {
        if (_userClients.TryGetValue(userId, out var client))
        {
            return client;
        }
        var account = Settings.Accounts.Values.FirstOrDefault(a => a.UserId == userId);
        string? token = account is null ? null : Unprotect(account.ProtectedToken);
        if (token is null)
        {
            return null;
        }
        client = GetClient().WithToken(token);
        _userClients[userId] = client;
        return client;
    }

    private void ResetClient()
    {
        foreach (var client in _userClients.Values)
        {
            client.Dispose();
        }
        _userClients.Clear();
        _api?.Dispose();
        _api = null;
        _key?.Dispose();
        _key = null;
    }

    /// <summary>Device tokens are stored encrypted for this Windows user (DPAPI), like the app's key.</summary>
    private static string Protect(string token) =>
        Convert.ToBase64String(ProtectedData.Protect(Encoding.UTF8.GetBytes(token), TokenEntropy, DataProtectionScope.CurrentUser));

    private static string? Unprotect(string protectedToken)
    {
        try
        {
            return Encoding.UTF8.GetString(ProtectedData.Unprotect(Convert.FromBase64String(protectedToken), TokenEntropy, DataProtectionScope.CurrentUser));
        }
        catch (Exception e) when (e is CryptographicException or FormatException)
        {
            return null; // e.g. the library was copied from another Windows user: sign in again
        }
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
