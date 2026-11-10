using System.Net;
using System.Text.Json;
using System.Text.Json.Serialization;

namespace BlackBox.Core.Online;

/// <summary>Something to send to the server. Kept on disk until it was sent (or the server refused it for good).</summary>
public sealed class OutboxItem
{
    public Guid Id { get; set; } = Guid.NewGuid();

    public OutboxKind Kind { get; set; }

    /// <summary>The player online: an account's player, or (the old way) a player this app created.</summary>
    public Guid PlayerId { get; set; }

    public string PlayerName { get; set; } = "";

    /// <summary>The signed-in user who made this change; sent with that user's device token. Null: the old way (no user).</summary>
    public Guid? UserId { get; set; }

    public string Code { get; set; } = "";

    /// <summary>Game name (upload, rename).</summary>
    public string Name { get; set; } = "";

    /// <summary>"Random" or "Created".</summary>
    public string GameType { get; set; } = "Created";

    public ScoreRequest? Score { get; set; }

    public DateTimeOffset AddedAt { get; set; }
}

public enum OutboxKind
{
    UploadGame,
    RenameGame,
    DeleteGame,
    SubmitScore,
    SavePlayer,
}

/// <summary>
/// Result of sending the outbox. <paramref name="SignedOut"/>: users whose device token no longer works (sign them out).
/// <paramref name="UserProblem"/>: why a user's changes are waiting (e.g. the account is paused), to tell the player.
/// </summary>
/// <paramref name="Unlocked"/>: reward badges the server says a signed-in user has not been shown yet.
public sealed record SyncResult(int Sent, int Refused, int Waiting, string? AppStatus, string? Error,
    IReadOnlyList<Guid>? SignedOut = null, string? UserProblem = null, IReadOnlyList<UnlockedBadge>? Unlocked = null);

/// <summary>A badge a signed-in user unlocked (from a score or game upload).</summary>
public sealed record UnlockedBadge(Guid UserId, AchievementInfo Badge);

/// <summary>
/// The queue of changes for the online service, saved next to the library (online-outbox.json).
/// Scores need their player and game on the server first; <see cref="FlushAsync"/> takes care of that.
/// </summary>
public sealed class OnlineOutbox
{
    private readonly string _path;
    private readonly object _gate = new();
    private readonly SemaphoreSlim _flushing = new(1, 1);
    private List<OutboxItem> _items;

    public OnlineOutbox(string path)
    {
        _path = path;
        _items = Load(path);
    }

    public int Count
    {
        get
        {
            lock (_gate)
            {
                return _items.Count;
            }
        }
    }

    /// <summary>A copy of what is waiting.</summary>
    public IReadOnlyList<OutboxItem> Items
    {
        get
        {
            lock (_gate)
            {
                return _items.ToList();
            }
        }
    }

    /// <summary>Drops waiting items that should no longer be sent. Returns how many were dropped.</summary>
    public int RemoveWhere(Func<OutboxItem, bool> drop)
    {
        lock (_gate)
        {
            int removed = _items.RemoveAll(i => drop(i));
            if (removed > 0)
            {
                Save();
            }
            return removed;
        }
    }

    public void Add(OutboxItem item)
    {
        lock (_gate)
        {
            // A newer rename or player name replaces an older one that was not sent yet.
            if (item.Kind is OutboxKind.RenameGame or OutboxKind.SavePlayer)
            {
                _items.RemoveAll(i => i.Kind == item.Kind && i.Code == item.Code && i.PlayerId == item.PlayerId);
            }
            if (item.Kind == OutboxKind.SavePlayer)
            {
                // Waiting items must not send the old name (sending a player also renames it on the server).
                foreach (var waiting in _items.Where(i => i.PlayerId == item.PlayerId))
                {
                    waiting.PlayerName = item.PlayerName;
                }
            }
            _items.Add(item);
            Save();
        }
    }

    /// <summary>
    /// Sends everything that is waiting, in order. Stops at the first network problem (and keeps the rest).
    /// <paramref name="clientFor"/> gives the client for a signed-in user's changes (with their token), or null when that
    /// user is not signed in here any more: their changes then wait.
    /// </summary>
    public async Task<SyncResult> FlushAsync(ApiClient api, Func<Guid, ApiClient?>? clientFor = null, CancellationToken ct = default)
    {
        if (!await _flushing.WaitAsync(0, ct).ConfigureAwait(false))
        {
            return new SyncResult(0, 0, Count, null, null); // already sending
        }
        try
        {
            int sent = 0, refused = 0;
            var playersOnServer = new HashSet<Guid>();
            var gamesOnServer = new HashSet<string>();
            var waitingUsers = new HashSet<Guid>(); // users whose changes can't go now: keep them, in order
            var signedOut = new List<Guid>();
            string? userProblem = null;
            var unlocked = new List<UnlockedBadge>();
            SyncResult Result(string? appStatus = null, string? error = null) =>
                new(sent, refused, Count, appStatus, error, signedOut, userProblem, unlocked);

            foreach (var item in Items)
            {
                ApiClient? client = api;
                if (item.UserId is { } user)
                {
                    client = waitingUsers.Contains(user) ? null : clientFor?.Invoke(user);
                    if (client is null)
                    {
                        waitingUsers.Add(user);
                        continue;
                    }
                }
                try
                {
                    var badges = await SendAsync(client, item, playersOnServer, gamesOnServer, ct).ConfigureAwait(false);
                    if (item.UserId is { } badgeUser)
                    {
                        unlocked.AddRange(badges.Select(b => new UnlockedBadge(badgeUser, b)));
                    }
                    sent++;
                }
                catch (ApiException e) when (e.AppStatus is not null)
                {
                    return Result(e.AppStatus, e.Message);
                }
                catch (ApiException e) when (item.UserId is { } outUser && e.AuthError == "token")
                {
                    signedOut.Add(outUser); // the token was signed out (on the web, new password, ...)
                    waitingUsers.Add(outUser);
                    continue;
                }
                catch (ApiException e) when (item.UserId is { } heldUser
                                             && (e.UserStatus is "paused" || e.TwoFactor == "setup_required"))
                {
                    userProblem = e.Problem.Detail ?? e.Message; // can go later
                    waitingUsers.Add(heldUser);
                    continue;
                }
                catch (ApiException e) when (e.Status is HttpStatusCode.TooManyRequests || (int)e.Status >= 500 || e.Status == HttpStatusCode.Unauthorized)
                {
                    return Result(error: e.Message); // try again later
                }
                catch (ApiException e)
                {
                    // Refused for good (e.g. not the creator, impossible play, banned account): drop it.
                    System.Diagnostics.Debug.WriteLine($"BlackBox online: {item.Kind} refused: {e.Message}");
                    if (e.UserStatus is not null)
                    {
                        userProblem = e.Problem.Detail ?? e.Message;
                    }
                    refused++;
                }
                catch (Exception e) when (e is HttpRequestException or TaskCanceledException or IOException)
                {
                    return Result(error: "The server could not be reached.");
                }
                lock (_gate)
                {
                    _items.Remove(item);
                    Save();
                }
            }
            return Result();
        }
        finally
        {
            _flushing.Release();
        }
    }

    /// <returns>The badges the server says are new for the user (empty for most changes).</returns>
    private static async Task<IReadOnlyList<AchievementInfo>> SendAsync(ApiClient api, OutboxItem item, HashSet<Guid> players, HashSet<string> games, CancellationToken ct)
    {
        switch (item.Kind)
        {
            case OutboxKind.SavePlayer:
                await api.SavePlayerAsync(item.PlayerId, item.PlayerName, ct).ConfigureAwait(false);
                players.Add(item.PlayerId);
                break;
            case OutboxKind.UploadGame:
            {
                await EnsurePlayer(api, item, players, ct).ConfigureAwait(false);
                var game = await api.UploadGameAsync(item.Code, item.Name, item.GameType, item.PlayerId, ct).ConfigureAwait(false);
                games.Add(item.Code);
                return game.Unlocked ?? [];
            }
            case OutboxKind.RenameGame:
                await api.RenameGameAsync(item.Code, item.PlayerId, item.Name, ct).ConfigureAwait(false);
                break;
            case OutboxKind.DeleteGame:
                await api.DeleteGameAsync(item.Code, item.PlayerId, ct).ConfigureAwait(false);
                games.Remove(item.Code);
                break;
            case OutboxKind.SubmitScore when item.Score is not null:
                await EnsurePlayer(api, item, players, ct).ConfigureAwait(false);
                if (games.Add(item.Code))
                {
                    await api.UploadGameAsync(item.Code, item.Name, item.GameType, item.PlayerId, ct).ConfigureAwait(false);
                }
                var score = await api.SubmitScoreAsync(item.Code, item.Score, ct).ConfigureAwait(false);
                return score.Unlocked ?? [];
        }
        return [];
    }

    /// <summary>The old way only: an app creates its own players. An account's player exists already.</summary>
    private static async Task EnsurePlayer(ApiClient api, OutboxItem item, HashSet<Guid> players, CancellationToken ct)
    {
        if (item.UserId is null && players.Add(item.PlayerId))
        {
            await api.SavePlayerAsync(item.PlayerId, item.PlayerName, ct).ConfigureAwait(false);
        }
    }

    private static List<OutboxItem> Load(string path)
    {
        try
        {
            return File.Exists(path)
                ? JsonSerializer.Deserialize(File.ReadAllText(path), OutboxJson.Default.ListOutboxItem) ?? new()
                : new();
        }
        catch (Exception e) when (e is JsonException or IOException or UnauthorizedAccessException)
        {
            return new();
        }
    }

    private void Save()
    {
        try
        {
            Directory.CreateDirectory(Path.GetDirectoryName(Path.GetFullPath(_path))!);
            string temp = _path + ".tmp";
            File.WriteAllText(temp, JsonSerializer.Serialize(_items, OutboxJson.Default.ListOutboxItem));
            File.Move(temp, _path, overwrite: true);
        }
        catch (Exception e) when (e is IOException or UnauthorizedAccessException)
        {
            System.Diagnostics.Debug.WriteLine($"BlackBox online: could not save the outbox: {e.Message}");
        }
    }
}

[JsonSourceGenerationOptions(WriteIndented = true, UseStringEnumConverter = true, PropertyNamingPolicy = JsonKnownNamingPolicy.CamelCase)]
[JsonSerializable(typeof(List<OutboxItem>))]
internal sealed partial class OutboxJson : JsonSerializerContext;
