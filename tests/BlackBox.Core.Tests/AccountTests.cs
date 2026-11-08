using System.Net;
using System.Security.Cryptography;
using BlackBox.Core.Library;
using BlackBox.Core.Online;

namespace BlackBox.Core.Tests;

/// <summary>Signing in from the app: device tokens, the outbox per user, and sign-ins kept in the library.</summary>
public sealed class AccountTests
{
    private const string Server = "https://blackbox5.nrc-gbg.se";

    [Fact]
    public async Task A_token_client_sends_the_token_and_the_app_client_does_not()
    {
        using var key = ECDsa.Create(ECCurve.NamedCurves.nistP256);
        var handler = new RecordingHandler(_ => (HttpStatusCode.OK, """{"user":{"userId":"6f9619ff-8b86-d011-b42d-00cf4fc964ff","username":"ada","playerId":"7f9619ff-8b86-d011-b42d-00cf4fc964ff","twoFactor":true}}"""));
        using var app = new ApiClient(Server, Guid.NewGuid(), key, handler);
        using var ada = app.WithToken("token-1234567890-abcdefghijklmnop");

        var me = await ada.GetAccountAsync();
        Assert.Equal("ada", me.User!.Username);
        Assert.True(me.User.TwoFactor);
        Assert.Equal("token-1234567890-abcdefghijklmnop", handler.Requests[0].Headers.GetValues("X-BB-Token").Single());
        Assert.True(handler.Requests[0].Headers.Contains("X-BB-Signature"), "still signed by the app");

        await app.GetAccountAsync();
        Assert.False(handler.Requests[1].Headers.Contains("X-BB-Token"));

        ada.Dispose(); // must not close the app's connection
        await app.GetAccountAsync();
        Assert.Equal(3, handler.Requests.Count);
    }

    [Fact]
    public async Task Sign_in_errors_say_what_is_needed()
    {
        using var key = ECDsa.Create(ECCurve.NamedCurves.nistP256);
        var handler = new RecordingHandler(_ => (HttpStatusCode.Unauthorized,
            """{"type":"about:blank","title":"Unauthorized","status":401,"detail":"Enter the code from your authenticator app.","errors":{"twoFactor":"required"}}"""));
        using var app = new ApiClient(Server, Guid.NewGuid(), key, handler);
        var error = await Assert.ThrowsAsync<ApiException>(() => app.LoginAsync("ada", "secret password", null, "PC"));
        Assert.Equal("required", error.TwoFactor);
        Assert.Contains("\"login\":\"ada\"", handler.Bodies[0]);
        Assert.Contains("\"deviceName\":\"PC\"", handler.Bodies[0]);
        Assert.DoesNotContain("totpCode", handler.Bodies[0]); // null is left out

        var paused = new ApiException(HttpStatusCode.Forbidden, new Problem { Title = "Forbidden", Errors = new() { ["userStatus"] = "paused" } });
        Assert.Equal("paused", paused.UserStatus);
        var token = new ApiException(HttpStatusCode.Unauthorized, new Problem { Title = "Unauthorized", Errors = new() { ["auth"] = "token" } });
        Assert.Equal("token", token.AuthError);
    }

    [Fact]
    public async Task An_old_server_without_accounts_is_read_as_the_old_way()
    {
        using var key = ECDsa.Create(ECCurve.NamedCurves.nistP256);
        var handler = new RecordingHandler(_ => (HttpStatusCode.OK, """{"service":"BlackBox","apiVersion":"1.0","serverTime":1700000000}"""));
        using var app = new ApiClient(Server, Guid.NewGuid(), key, handler);
        var info = await app.GetInfoAsync();
        Assert.False(info.Accounts);
        Assert.True(info.AppApprovalRequired);

        var handler2 = new RecordingHandler(_ => (HttpStatusCode.OK,
            """{"service":"BlackBox","apiVersion":"1.1","serverTime":1700000000,"accounts":true,"appApprovalRequired":false,"registerUrl":"https://x/register"}"""));
        using var app2 = new ApiClient(Server, Guid.NewGuid(), key, handler2);
        var info2 = await app2.GetInfoAsync();
        Assert.True(info2.Accounts);
        Assert.False(info2.AppApprovalRequired);
        Assert.Equal("https://x/register", info2.RegisterUrl);
    }

    [Fact]
    public async Task The_outbox_sends_a_users_changes_with_their_token_and_keeps_them_while_nobody_is_signed_in()
    {
        string path = Path.Combine(Path.GetTempPath(), $"bb-outbox-{Guid.NewGuid():N}.json");
        try
        {
            using var key = ECDsa.Create(ECCurve.NamedCurves.nistP256);
            var handler = new RecordingHandler(request => request.RequestUri!.AbsolutePath switch
            {
                var p when p.EndsWith("/games") => (HttpStatusCode.Created, Game("CODE")),
                var p when p.EndsWith("/scores") => (HttpStatusCode.Created, Score()),
                _ => (HttpStatusCode.NotFound, """{"title":"Not found","status":404}"""),
            });
            using var app = new ApiClient(Server, Guid.NewGuid(), key, handler);
            Guid ada = Guid.NewGuid(), bob = Guid.NewGuid(), adaPlayer = Guid.NewGuid();
            var outbox = new OnlineOutbox(path);
            outbox.Add(new OutboxItem { Kind = OutboxKind.UploadGame, UserId = ada, PlayerId = adaPlayer, PlayerName = "ada", Code = "CODE", Name = "Ada's" });
            outbox.Add(new OutboxItem { Kind = OutboxKind.UploadGame, UserId = bob, PlayerId = Guid.NewGuid(), PlayerName = "bob", Code = "CODE2", Name = "Bob's" });

            using var adaClient = app.WithToken("ada-token-abcdefghijklmnopqrstuvwxyz");
            var result = await outbox.FlushAsync(app, user => user == ada ? adaClient : null);

            Assert.Equal(1, result.Sent);
            Assert.Equal(1, outbox.Count); // bob's change waits until bob signs in again
            Assert.Equal(bob, outbox.Items.Single().UserId);
            Assert.Single(handler.Requests);
            Assert.Equal("ada-token-abcdefghijklmnopqrstuvwxyz", handler.Requests[0].Headers.GetValues("X-BB-Token").Single());
            Assert.DoesNotContain(handler.Requests, r => r.RequestUri!.AbsolutePath.EndsWith("/players")); // accounts have their player
        }
        finally
        {
            File.Delete(path);
        }
    }

    [Fact]
    public async Task A_signed_out_token_is_reported_and_its_changes_wait()
    {
        string path = Path.Combine(Path.GetTempPath(), $"bb-outbox-{Guid.NewGuid():N}.json");
        try
        {
            using var key = ECDsa.Create(ECCurve.NamedCurves.nistP256);
            var handler = new RecordingHandler(_ => (HttpStatusCode.Unauthorized,
                """{"title":"Unauthorized","status":401,"detail":"You were signed out.","errors":{"auth":"token"}}"""));
            using var app = new ApiClient(Server, Guid.NewGuid(), key, handler);
            var ada = Guid.NewGuid();
            var outbox = new OnlineOutbox(path);
            outbox.Add(new OutboxItem { Kind = OutboxKind.UploadGame, UserId = ada, PlayerId = Guid.NewGuid(), PlayerName = "ada", Code = "A" });
            outbox.Add(new OutboxItem { Kind = OutboxKind.UploadGame, UserId = ada, PlayerId = Guid.NewGuid(), PlayerName = "ada", Code = "B" });

            using var adaClient = app.WithToken("old-token-abcdefghijklmnopqrstuvwxyz");
            var result = await outbox.FlushAsync(app, _ => adaClient);

            Assert.Equal([ada], result.SignedOut);
            Assert.Equal(2, outbox.Count);
            Assert.Single(handler.Requests); // the second change is not tried with a dead token
        }
        finally
        {
            File.Delete(path);
        }
    }

    [Fact]
    public void Sign_ins_follow_renamed_players_and_go_with_removed_ones()
    {
        string path = Path.Combine(Path.GetTempPath(), $"bb-lib-{Guid.NewGuid():N}.json");
        try
        {
            var library = new GameLibrary(path);
            library.Load(Path.Combine(Path.GetTempPath(), "no-legacy-here"));
            library.AddPlayer("Ada");
            library.AddPlayer("Bob");
            var account = new PlayerAccount { UserId = Guid.NewGuid(), Username = "ada_l", PlayerId = Guid.NewGuid(), ProtectedToken = "protected" };
            library.Settings.Online.Accounts["Ada"] = account;

            Assert.Same(account, library.AccountFor("ada")); // ignores case
            library.RenamePlayer("Ada", "Ada L");
            Assert.Same(account, library.AccountFor("Ada L"));
            Assert.Null(library.AccountFor("Ada"));
            Assert.Equal("Ada L", library.PlayerFor(account.UserId));

            library.Save();
            var reloaded = new GameLibrary(path);
            reloaded.Load();
            Assert.Equal(account.UserId, reloaded.AccountFor("ADA L")!.UserId);

            reloaded.RemovePlayer("Ada L");
            Assert.Empty(reloaded.Settings.Online.Accounts);
        }
        finally
        {
            File.Delete(path);
        }
    }

    /// <summary>
    /// Against a real server when BLACKBOX_TEST_SERVER (e.g. http://127.0.0.1:8088) and BLACKBOX_TEST_LOGIN / BLACKBOX_TEST_PASSWORD
    /// (a confirmed account without 2FA) are set, on a server that does not require approving computers. Otherwise it does nothing.
    /// </summary>
    [Fact]
    public async Task Sign_in_and_share_end_to_end_against_a_local_server()
    {
        string? server = Environment.GetEnvironmentVariable("BLACKBOX_TEST_SERVER");
        string? login = Environment.GetEnvironmentVariable("BLACKBOX_TEST_LOGIN");
        string? password = Environment.GetEnvironmentVariable("BLACKBOX_TEST_PASSWORD");
        if (string.IsNullOrEmpty(server) || string.IsNullOrEmpty(login) || string.IsNullOrEmpty(password))
        {
            return;
        }

        using var key = ECDsa.Create(ECCurve.NamedCurves.nistP256);
        using var app = new ApiClient(server, Guid.NewGuid(), key);
        var info = await app.GetInfoAsync();
        Assert.True(info.Accounts);
        Assert.False(info.AppApprovalRequired);
        Assert.Equal("approved", (await app.RegisterAsync("C# account test", Environment.MachineName, "3.1.0")).Status);

        var wrong = await Assert.ThrowsAsync<ApiException>(() => app.LoginAsync(login, password + "x", null, "test"));
        Assert.Equal("credentials", wrong.AuthError);
        var signedIn = await app.LoginAsync(login, password, null, "C# test PC");
        using var user = app.WithToken(signedIn.Token);
        Assert.Equal(signedIn.User.UserId, (await user.GetAccountAsync()).User!.UserId);

        // Without a sign-in nothing can be shared.
        var layout = Layout.Random(4, new Random(11));
        var anonymous = await Assert.ThrowsAsync<ApiException>(() => app.UploadGameAsync(layout.Code, "x", "Created", Guid.NewGuid()));
        Assert.Equal("login_required", anonymous.AuthError);

        // A real play, sent through the outbox as the user.
        var session = new GameSession(layout);
        foreach (var port in Port.All.Take(5))
        {
            session.Fire(port);
        }
        foreach (var atom in layout.Atoms)
        {
            session.ToggleGuess(atom);
        }
        var result = session.Check().Result!;
        var player = signedIn.User.PlayerId;
        var outbox = new OnlineOutbox(Path.Combine(Path.GetTempPath(), $"bb-outbox-{Guid.NewGuid():N}.json"));
        outbox.Add(new OutboxItem
        {
            Kind = OutboxKind.SubmitScore, UserId = signedIn.User.UserId, PlayerId = player, PlayerName = signedIn.User.Username,
            Code = layout.Code, Name = "C# account game", GameType = "Created",
            Score = new ScoreRequest(Guid.NewGuid(), player, result.Outcome.ToString(), session.FiredPorts,
                session.Guesses.Select(g => g.ToString()).ToList(), 25_000, null, DateTimeOffset.UtcNow, result.Score),
        });
        var sync = await outbox.FlushAsync(app, id => id == signedIn.User.UserId ? user : null);
        Assert.Equal((1, 0, (string?)null), (sync.Sent, sync.Waiting, sync.Error));

        var board = await app.GetLeaderboardAsync(layout.Code, byTime: false);
        Assert.Equal(signedIn.User.Username, Assert.Single(board.Items).PlayerName);
        Assert.Equal(signedIn.User.Username, board.Game.CreatedBy!.Name);

        await user.DeleteGameAsync(layout.Code, player);
        await user.LogoutAsync();
        var gone = await Assert.ThrowsAsync<ApiException>(() => user.GetAccountAsync());
        Assert.Equal("token", gone.AuthError);
    }

    private static string Game(string code) =>
        $$"""{"code":"{{code}}","displayCode":"{{code}}","name":"x","type":"Created","atoms":3,"createdAt":"2026-11-01T10:00:00Z","plays":0,"solved":0}""";

    private static string Score() =>
        $$"""{"id":1,"scoreId":"{{Guid.NewGuid()}}","gameCode":"CODE","playerId":"{{Guid.NewGuid()}}","outcome":"Solved","score":9,"gameTimeMs":30000,"raysFired":3,"addedAt":"2026-11-01T10:00:00Z"}""";

    /// <summary>Answers every request with <paramref name="route"/> and keeps the requests (and bodies) for checks.</summary>
    private sealed class RecordingHandler(Func<HttpRequestMessage, (HttpStatusCode Status, string Body)> route) : HttpMessageHandler
    {
        public List<HttpRequestMessage> Requests { get; } = [];

        public List<string> Bodies { get; } = [];

        protected override async Task<HttpResponseMessage> SendAsync(HttpRequestMessage request, CancellationToken cancellationToken)
        {
            Requests.Add(request);
            Bodies.Add(request.Content is null ? "" : await request.Content.ReadAsStringAsync(cancellationToken));
            var (status, body) = route(request);
            string type = (int)status < 400 ? "application/json" : "application/problem+json";
            return new HttpResponseMessage(status) { Content = new StringContent(body, System.Text.Encoding.UTF8, type) };
        }
    }
}
