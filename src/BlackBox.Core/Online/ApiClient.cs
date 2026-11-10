using System.Net;
using System.Net.Http.Headers;
using System.Security.Cryptography;
using System.Text;
using System.Text.Json;
using System.Text.Json.Serialization;

namespace BlackBox.Core.Online;

/// <summary>
/// Client for the BlackBox online API. Every request is signed with this app's ECDSA P-256 key:
/// <c>BLACKBOX-V1\n{METHOD}\n{path and query}\n{unix time}\n{nonce}\n{sha256 hex of body}</c>.
/// The private key never leaves this computer; the server only knows the public key.
/// Changes are made as a signed-in user: <see cref="WithToken"/> gives a client that also sends that user's
/// device token (which the server only accepts on requests signed by this app).
/// </summary>
public sealed class ApiClient : IDisposable
{
    private readonly HttpClient _http;
    private readonly bool _ownsHttp = true;
    private readonly Uri _apiBase;
    private readonly Guid _appId;
    private readonly ECDsa _key;
    private readonly TimeProvider _time;
    private readonly string? _token;
    private long _clockOffsetSeconds;

    public ApiClient(string serverUrl, Guid appId, ECDsa key, HttpMessageHandler? handler = null, TimeProvider? time = null)
    {
        if (!Uri.TryCreate(Library.OnlineSettings.Normalize(serverUrl) + "/api/v1/", UriKind.Absolute, out var apiBase)
            || (apiBase.Scheme != Uri.UriSchemeHttps && !apiBase.IsLoopback))
        {
            throw new ArgumentException("The server address must start with https://", nameof(serverUrl));
        }
        _apiBase = apiBase;
        _appId = appId;
        _key = key;
        _time = time ?? TimeProvider.System;
        _http = handler is null ? new HttpClient() : new HttpClient(handler, disposeHandler: false);
        _http.Timeout = TimeSpan.FromSeconds(20);
        _http.DefaultRequestHeaders.UserAgent.Add(new ProductInfoHeaderValue("BlackBox", "3.0"));
    }

    /// <summary>A client for the same app that also sends a user's device token (shares the connection and key).</summary>
    private ApiClient(ApiClient app, string token)
    {
        _http = app._http;
        _ownsHttp = false;
        _apiBase = app._apiBase;
        _appId = app._appId;
        _key = app._key;
        _time = app._time;
        _clockOffsetSeconds = app._clockOffsetSeconds;
        _token = token;
    }

    /// <summary>The same app, acting as the user who owns <paramref name="token"/>.</summary>
    public ApiClient WithToken(string token) => new(this, token);

    public Guid AppId => _appId;

    /// <summary>The public key the server stores (SubjectPublicKeyInfo, base64).</summary>
    public string PublicKey => Convert.ToBase64String(_key.ExportSubjectPublicKeyInfo());

    public void Dispose()
    {
        if (_ownsHttp)
        {
            _http.Dispose();
        }
    }

    // ----- endpoints -----

    public async Task<ServiceInfo> GetInfoAsync(CancellationToken ct = default)
    {
        using var response = await _http.GetAsync(new Uri(_apiBase, ""), ct).ConfigureAwait(false);
        var info = await ReadAsync(response, OnlineJson.Default.ServiceInfo, ct).ConfigureAwait(false);
        _clockOffsetSeconds = info.ServerTime - _time.GetUtcNow().ToUnixTimeSeconds();
        return info;
    }

    public Task<AppInfo> RegisterAsync(string name, string machine, string appVersion, CancellationToken ct = default) =>
        SendAsync(HttpMethod.Post, "apps/register",
            new RegisterRequest(_appId, PublicKey, name, machine, appVersion), OnlineJson.Default.RegisterRequest,
            OnlineJson.Default.AppInfo, ct);

    /// <summary>Signs a user in on this app. Returns the device token to send with their changes.</summary>
    /// <exception cref="ApiException">Wrong password (<see cref="ApiException.AuthError"/> "credentials"), a 2FA code is needed
    /// (<see cref="ApiException.TwoFactor"/> "required"/"invalid"/"setup_required"), or the account may not play (<see cref="ApiException.UserStatus"/>).</exception>
    public Task<LoginResult> LoginAsync(string login, string password, string? totpCode, string deviceName, CancellationToken ct = default) =>
        SendAsync(HttpMethod.Post, "auth/login", new LoginRequest(login, password, totpCode, deviceName),
            OnlineJson.Default.LoginRequest, OnlineJson.Default.LoginResult, ct);

    /// <summary>Signs this client's user out on this app (the token stops working).</summary>
    public Task LogoutAsync(CancellationToken ct = default) =>
        SendAsync<object, object>(HttpMethod.Post, "auth/logout", null, null, null, ct);

    /// <summary>The user this client's token belongs to.</summary>
    public Task<AccountInfo> GetAccountAsync(CancellationToken ct = default) =>
        SendAsync<object, AccountInfo>(HttpMethod.Get, "auth/me", null, null, OnlineJson.Default.AccountInfo, ct);

    public Task<AppInfo> GetMeAsync(CancellationToken ct = default) =>
        SendAsync<object, AppInfo>(HttpMethod.Get, "apps/me", null, null, OnlineJson.Default.AppInfo, ct);

    public Task<PlayerInfo> SavePlayerAsync(Guid playerId, string name, CancellationToken ct = default) =>
        SendAsync(HttpMethod.Post, "players", new PlayerRequest(playerId, name), OnlineJson.Default.PlayerRequest, OnlineJson.Default.PlayerInfo, ct);

    public Task<GameInfo> UploadGameAsync(string code, string name, string type, Guid playerId, CancellationToken ct = default) =>
        SendAsync(HttpMethod.Post, "games", new GameRequest(code, name, type, playerId), OnlineJson.Default.GameRequest, OnlineJson.Default.GameInfo, ct);

    public Task<GameInfo> GetGameAsync(string code, CancellationToken ct = default) =>
        SendAsync<object, GameInfo>(HttpMethod.Get, $"games/{Uri.EscapeDataString(code)}", null, null, OnlineJson.Default.GameInfo, ct);

    public Task<GameInfo> RenameGameAsync(string code, Guid playerId, string name, CancellationToken ct = default) =>
        SendAsync(HttpMethod.Patch, $"games/{Uri.EscapeDataString(code)}", new RenameGameRequest(playerId, name),
            OnlineJson.Default.RenameGameRequest, OnlineJson.Default.GameInfo, ct);

    public Task DeleteGameAsync(string code, Guid playerId, CancellationToken ct = default) =>
        SendAsync<object, object>(HttpMethod.Delete, $"games/{Uri.EscapeDataString(code)}?playerId={playerId}", null, null, null, ct);

    public Task<ScoreInfo> SubmitScoreAsync(string code, ScoreRequest score, CancellationToken ct = default) =>
        SendAsync(HttpMethod.Post, $"games/{Uri.EscapeDataString(code)}/scores", score, OnlineJson.Default.ScoreRequest, OnlineJson.Default.ScoreInfo, ct);

    public Task<LeaderboardInfo> GetLeaderboardAsync(string code, bool byTime, int limit = 10, CancellationToken ct = default) =>
        SendAsync<object, LeaderboardInfo>(HttpMethod.Get,
            $"games/{Uri.EscapeDataString(code)}/leaderboard?order={(byTime ? "time" : "points")}&limit={limit}", null, null, OnlineJson.Default.LeaderboardInfo, ct);

    public Task<StandingsInfo> GetStandingsAsync(int limit = 50, CancellationToken ct = default) =>
        SendAsync<object, StandingsInfo>(HttpMethod.Get, $"leaderboard/players?limit={limit}", null, null, OnlineJson.Default.StandingsInfo, ct);

    /// <summary>The newest games, each with its leader (best by points, or null when nobody has solved it).</summary>
    public Task<LatestLeadersInfo> GetLatestLeadersAsync(int limit = 5, CancellationToken ct = default) =>
        SendAsync<object, LatestLeadersInfo>(HttpMethod.Get, $"leaderboard/latest?limit={limit}", null, null, OnlineJson.Default.LatestLeadersInfo, ct);

    // ----- rewards (badges); only signed-in users earn them, so these need a client WithToken -----

    /// <summary>The signed-in user's badges, with the ones not shown yet in <see cref="AchievementsInfo.Unseen"/>.</summary>
    public Task<AchievementsInfo> GetMyAchievementsAsync(CancellationToken ct = default) =>
        SendAsync<object, AchievementsInfo>(HttpMethod.Get, "achievements", null, null, OnlineJson.Default.AchievementsInfo, ct);

    /// <summary>Every badge with nothing unlocked (for players who are not signed in).</summary>
    public Task<AchievementsInfo> GetAchievementCatalogAsync(CancellationToken ct = default) =>
        SendAsync<object, AchievementsInfo>(HttpMethod.Get, "achievements/catalog", null, null, OnlineJson.Default.AchievementsInfo, ct);

    /// <summary>The "Unlocked" message for these badges was shown.</summary>
    public Task<UnlockedInfo> MarkAchievementsSeenAsync(IEnumerable<string> ids, CancellationToken ct = default) =>
        SendAsync(HttpMethod.Post, "achievements/seen", new BadgeIdsRequest(ids.ToList()), OnlineJson.Default.BadgeIdsRequest, OnlineJson.Default.UnlockedInfo, ct);

    /// <summary>The player finished the how-to-play guide (the "Learner" badge).</summary>
    public Task<UnlockedInfo> GuideDoneAsync(CancellationToken ct = default) =>
        SendAsync(HttpMethod.Post, "achievements/guide", new BadgeIdsRequest([]), OnlineJson.Default.BadgeIdsRequest, OnlineJson.Default.UnlockedInfo, ct);

    /// <summary>Downloads every game with all its plays (all pages).</summary>
    public async Task<List<SyncGame>> DownloadAllAsync(CancellationToken ct = default)
    {
        var games = new List<SyncGame>();
        for (int page = 1; ; page++)
        {
            SyncPage result;
            try
            {
                result = await SendAsync<object, SyncPage>(HttpMethod.Get, $"sync?page={page}&pageSize=100", null, null, OnlineJson.Default.SyncPage, ct)
                    .ConfigureAwait(false);
            }
            catch (ApiException e) when (page == 1 && e.Status == HttpStatusCode.NotFound)
            {
                // An older server without /sync: use the game list and each game's leaderboard instead.
                return await DownloadFromListAsync(ct).ConfigureAwait(false);
            }
            games.AddRange(result.Items);
            if (result.Items.Count == 0 || games.Count >= result.Total || page >= 10_000)
            {
                return games;
            }
        }
    }

    /// <summary>Fallback for servers without <c>/sync</c>: every game with its best 50 solved plays.</summary>
    private async Task<List<SyncGame>> DownloadFromListAsync(CancellationToken ct)
    {
        var infos = new Dictionary<string, GameInfo>();
        for (int page = 1; page < 10_000; page++)
        {
            var result = await FindGamesAsync(sort: "new", page: page, pageSize: 100, ct: ct).ConfigureAwait(false);
            foreach (var info in result.Items)
            {
                infos.TryAdd(info.Code, info);
            }
            if (result.Items.Count == 0 || page * 100 >= result.Total)
            {
                break;
            }
        }

        var games = new List<SyncGame>();
        foreach (var info in infos.Values)
        {
            var scores = info.Plays == 0
                ? []
                : (await GetLeaderboardAsync(info.Code, byTime: false, limit: 50, ct).ConfigureAwait(false)).Items;
            games.Add(new SyncGame(info.Code, info.Name, info.Type, info.Atoms, info.CreatedBy, info.CreatedAt, scores));
        }
        return games;
    }

    public Task<GamePage> FindGamesAsync(string? search = null, string sort = "popular", int page = 1, int pageSize = 20, CancellationToken ct = default)
    {
        string query = $"games?sort={Uri.EscapeDataString(sort)}&page={page}&pageSize={pageSize}";
        if (!string.IsNullOrWhiteSpace(search))
        {
            query += "&q=" + Uri.EscapeDataString(search.Trim());
        }
        return SendAsync<object, GamePage>(HttpMethod.Get, query, null, null, OnlineJson.Default.GamePage, ct);
    }

    // ----- signing and transport -----

    /// <summary>The text that is signed for a request (public so tests can check it against the server).</summary>
    public static string Canonical(string method, string pathAndQuery, long timestamp, string nonce, byte[] body) =>
        $"BLACKBOX-V1\n{method.ToUpperInvariant()}\n{pathAndQuery}\n{timestamp}\n{nonce}\n{Convert.ToHexStringLower(SHA256.HashData(body))}";

    private async Task<TResponse> SendAsync<TRequest, TResponse>(
        HttpMethod method, string path, TRequest? body,
        System.Text.Json.Serialization.Metadata.JsonTypeInfo<TRequest>? requestType,
        System.Text.Json.Serialization.Metadata.JsonTypeInfo<TResponse>? responseType,
        CancellationToken ct)
    {
        byte[] bytes = body is null || requestType is null ? [] : JsonSerializer.SerializeToUtf8Bytes(body, requestType);
        for (int attempt = 0; ; attempt++)
        {
            using var request = BuildRequest(method, new Uri(_apiBase, path), bytes);
            using var response = await _http.SendAsync(request, ct).ConfigureAwait(false);
            if (response.StatusCode == HttpStatusCode.Unauthorized && attempt == 0)
            {
                // The computer clock may be off: learn the server time once and retry.
                var problem = await ReadProblemAsync(response, ct).ConfigureAwait(false);
                if (problem.Errors?.TryGetValue("serverTime", out var serverTime) == true && long.TryParse(serverTime, out long seconds))
                {
                    _clockOffsetSeconds = seconds - _time.GetUtcNow().ToUnixTimeSeconds();
                    continue;
                }
                throw new ApiException(response.StatusCode, problem);
            }
            if (responseType is null)
            {
                if (!response.IsSuccessStatusCode)
                {
                    throw new ApiException(response.StatusCode, await ReadProblemAsync(response, ct).ConfigureAwait(false));
                }
                return default!;
            }
            return await ReadAsync(response, responseType, ct).ConfigureAwait(false);
        }
    }

    private HttpRequestMessage BuildRequest(HttpMethod method, Uri uri, byte[] body)
    {
        long timestamp = _time.GetUtcNow().ToUnixTimeSeconds() + _clockOffsetSeconds;
        string nonce = Base64Url(RandomNumberGenerator.GetBytes(18));
        string canonical = Canonical(method.Method, uri.PathAndQuery, timestamp, nonce, body);
        byte[] signature = _key.SignData(Encoding.UTF8.GetBytes(canonical), HashAlgorithmName.SHA256, DSASignatureFormat.Rfc3279DerSequence);

        var request = new HttpRequestMessage(method, uri);
        if (body.Length > 0)
        {
            request.Content = new ByteArrayContent(body);
            request.Content.Headers.ContentType = new MediaTypeHeaderValue("application/json");
        }
        request.Headers.Add("X-BB-App", _appId.ToString());
        request.Headers.Add("X-BB-Timestamp", timestamp.ToString(System.Globalization.CultureInfo.InvariantCulture));
        request.Headers.Add("X-BB-Nonce", nonce);
        request.Headers.Add("X-BB-Signature", Convert.ToBase64String(signature));
        if (_token is not null)
        {
            request.Headers.Add("X-BB-Token", _token);
        }
        request.Headers.Accept.Add(new MediaTypeWithQualityHeaderValue("application/json"));
        return request;
    }

    private static async Task<T> ReadAsync<T>(HttpResponseMessage response, System.Text.Json.Serialization.Metadata.JsonTypeInfo<T> type, CancellationToken ct)
    {
        if (!response.IsSuccessStatusCode)
        {
            throw new ApiException(response.StatusCode, await ReadProblemAsync(response, ct).ConfigureAwait(false));
        }
        if (response.Content.Headers.ContentType?.MediaType?.Contains("json", StringComparison.OrdinalIgnoreCase) != true)
        {
            throw new ApiException(response.StatusCode, await ReadProblemAsync(response, ct).ConfigureAwait(false));
        }
        await using var stream = await response.Content.ReadAsStreamAsync(ct).ConfigureAwait(false);
        return await JsonSerializer.DeserializeAsync(stream, type, ct).ConfigureAwait(false)
               ?? throw new ApiException(response.StatusCode, new Problem { Title = "Empty response" });
    }

    private static async Task<Problem> ReadProblemAsync(HttpResponseMessage response, CancellationToken ct)
    {
        string? mediaType = response.Content.Headers.ContentType?.MediaType;
        if (mediaType is null || !mediaType.Contains("json", StringComparison.OrdinalIgnoreCase))
        {
            // Not an answer from the BlackBox service (e.g. the web host's own 404 page).
            return new Problem
            {
                Title = "No BlackBox service at this address",
                Detail = $"The server answered {(int)response.StatusCode} {response.ReasonPhrase}. Check the server address, and that the files are in the folder this address serves.",
            };
        }
        try
        {
            string text = await response.Content.ReadAsStringAsync(ct).ConfigureAwait(false);
            return JsonSerializer.Deserialize(text, OnlineJson.Default.Problem) ?? new Problem { Title = response.ReasonPhrase ?? "" };
        }
        catch (JsonException)
        {
            return new Problem { Title = response.ReasonPhrase ?? "Error" };
        }
    }

    private static string Base64Url(byte[] bytes) => Convert.ToBase64String(bytes).TrimEnd('=').Replace('+', '-').Replace('/', '_');
}

/// <summary>An error answer from the server (RFC 9457 problem details).</summary>
public sealed class ApiException(HttpStatusCode status, Problem problem)
    : Exception(string.IsNullOrEmpty(problem.Detail) ? problem.Title : $"{problem.Title}: {problem.Detail}")
{
    public HttpStatusCode Status { get; } = status;

    public Problem Problem { get; } = problem;

    /// <summary>"pending", "rejected" or "revoked" when the app may not use the API.</summary>
    public string? AppStatus => Problem.Errors?.GetValueOrDefault("appStatus");

    /// <summary>"unverified", "paused" or "banned" when the user may not upload.</summary>
    public string? UserStatus => Problem.Errors?.GetValueOrDefault("userStatus");

    /// <summary>"required" or "invalid" (sign-in needs a code), or "setup_required" (the site requires 2FA; set it up on the web).</summary>
    public string? TwoFactor => Problem.Errors?.GetValueOrDefault("twoFactor");

    /// <summary>"login_required", "credentials" or "token" (the device token is unknown or signed out).</summary>
    public string? AuthError => Problem.Errors?.GetValueOrDefault("auth");
}

// ----- data -----

public sealed class Problem
{
    public string Title { get; set; } = "";
    public string? Detail { get; set; }
    public Dictionary<string, string>? Errors { get; set; }
}

/// <summary>From <c>GET /</c>. Older servers (API 1.0) only send the first three values.</summary>
public sealed record ServiceInfo(
    string Service, string ApiVersion, long ServerTime,
    bool Accounts = false, bool AppApprovalRequired = true, bool RegistrationOpen = false,
    string? WebUrl = null, string? RegisterUrl = null, string? AccountUrl = null, string? ForgotUrl = null);

public sealed record LoginRequest(string Login, string Password, string? TotpCode, string? DeviceName);

public sealed record UserInfo(Guid UserId, string Username, Guid PlayerId, bool TwoFactor);

public sealed record LoginResult(string Token, UserInfo User);

public sealed record AccountInfo(UserInfo? User);

public sealed record RegisterRequest(Guid AppId, string PublicKey, string Name, string Machine, string AppVersion);

public sealed record AppInfo(Guid AppId, string Name, string Status, string KeyFingerprint, DateTimeOffset CreatedAt, DateTimeOffset? DecidedAt);

public sealed record PlayerRequest(Guid PlayerId, string Name);

public sealed record PlayerInfo(Guid PlayerId, string Name);

public sealed record GameRequest(string Code, string Name, string Type, Guid PlayerId);

public sealed record RenameGameRequest(Guid PlayerId, string Name);

public sealed record CreatorInfo(Guid PlayerId, string Name);

/// <param name="Unlocked">After an upload by a signed-in user: their badges not shown yet.</param>
public sealed record GameInfo(
    string Code, string DisplayCode, string Name, string Type, int Atoms, CreatorInfo? CreatedBy,
    DateTimeOffset CreatedAt, int Plays, int Solved, int? BestScore, int? BestTimeMs, List<AchievementInfo>? Unlocked = null);

public sealed record GamePage(List<GameInfo> Items, int Page, int PageSize, int Total);

/// <param name="Checks">The guesses of every check that had wrong atoms; the server adds 5 points per wrong atom.</param>
public sealed record ScoreRequest(
    Guid ScoreId, Guid PlayerId, string Outcome, IReadOnlyList<int> Rays, IReadOnlyList<string> Guesses,
    int GameTimeMs, int? TimeLimitSeconds, DateTimeOffset PlayedAt, int? Score,
    IReadOnlyList<IReadOnlyList<string>>? Checks = null);

/// <param name="Unlocked">After a score by a signed-in user: their badges not shown yet.</param>
public sealed record ScoreInfo(
    long Id, Guid ScoreId, int? Rank, string GameCode, Guid PlayerId, string? PlayerName, string Outcome, int Score,
    int GameTimeMs, int? TimeLimitSeconds, int RaysFired, DateTimeOffset AddedAt, DateTimeOffset? PlayedAt = null,
    List<AchievementInfo>? Unlocked = null);

/// <summary>A game with all its plays (from <c>GET /sync</c>).</summary>
public sealed record SyncGame(
    string Code, string Name, string Type, int Atoms, CreatorInfo? CreatedBy, DateTimeOffset CreatedAt, List<ScoreInfo> Scores);

public sealed record SyncPage(List<SyncGame> Items, int Page, int PageSize, int Total);

public sealed record LeaderboardInfo(GameInfo Game, string Order, List<ScoreInfo> Items);

public sealed record StandingInfo(int Rank, Guid PlayerId, string PlayerName, int FirstPlaces, int GamesSolved, int Plays, int? Rewards = null);

public sealed record StandingsInfo(List<StandingInfo> Items);

public sealed record LatestLeaderInfo(
    string Code, string DisplayCode, string Name, string Type, int Atoms, CreatorInfo? CreatedBy,
    DateTimeOffset CreatedAt, int Plays, int Solved, ScoreInfo? Leader);

public sealed record LatestLeadersInfo(List<LatestLeaderInfo> Items);

/// <summary>A reward badge. The server decides who has it (server/private/src/Game/Achievements.php) and sends the texts.</summary>
public sealed record AchievementInfo(
    string Id, string Group, string Title, string Description,
    bool Unlocked = false, DateTimeOffset? UnlockedAt = null, int? Progress = null, int? Goal = null, bool? Seen = null);

/// <param name="Eligible">False for players without an account: they can't earn badges.</param>
public sealed record AchievementsInfo(bool Eligible, int Unlocked, int Total, List<AchievementInfo> Items, List<AchievementInfo>? Unseen = null);

public sealed record BadgeIdsRequest(List<string> Ids);

public sealed record UnlockedInfo(List<AchievementInfo>? Unlocked = null, List<AchievementInfo>? Unseen = null);

[JsonSourceGenerationOptions(PropertyNamingPolicy = JsonKnownNamingPolicy.CamelCase, DefaultIgnoreCondition = JsonIgnoreCondition.WhenWritingNull)]
[JsonSerializable(typeof(ServiceInfo))]
[JsonSerializable(typeof(RegisterRequest))]
[JsonSerializable(typeof(AppInfo))]
[JsonSerializable(typeof(PlayerRequest))]
[JsonSerializable(typeof(PlayerInfo))]
[JsonSerializable(typeof(GameRequest))]
[JsonSerializable(typeof(RenameGameRequest))]
[JsonSerializable(typeof(GameInfo))]
[JsonSerializable(typeof(GamePage))]
[JsonSerializable(typeof(ScoreRequest))]
[JsonSerializable(typeof(ScoreInfo))]
[JsonSerializable(typeof(LeaderboardInfo))]
[JsonSerializable(typeof(StandingsInfo))]
[JsonSerializable(typeof(LatestLeadersInfo))]
[JsonSerializable(typeof(AchievementsInfo))]
[JsonSerializable(typeof(BadgeIdsRequest))]
[JsonSerializable(typeof(UnlockedInfo))]
[JsonSerializable(typeof(SyncPage))]
[JsonSerializable(typeof(Problem))]
[JsonSerializable(typeof(LoginRequest))]
[JsonSerializable(typeof(LoginResult))]
[JsonSerializable(typeof(AccountInfo))]
[JsonSerializable(typeof(object))]
public sealed partial class OnlineJson : JsonSerializerContext;
