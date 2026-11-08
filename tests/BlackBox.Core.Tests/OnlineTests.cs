using System.Diagnostics;
using System.Net;
using System.Security.Cryptography;
using BlackBox.Core.Online;

namespace BlackBox.Core.Tests;

public sealed class OnlineTests
{
    [Fact]
    public void Canonical_request_text_matches_the_server_format()
    {
        string text = ApiClient.Canonical("post", "/blackbox/api/v1/games?x=1", 1700000000, "nonce-1234567890ab", "{}"u8.ToArray());
        Assert.Equal(
            "BLACKBOX-V1\nPOST\n/blackbox/api/v1/games?x=1\n1700000000\nnonce-1234567890ab\n" +
            "44136fa355b3678a1146ad16f7e8649e94fb4fc21fe77e8310c060f61caaff8a",
            text);
    }

    [Fact]
    public void Only_https_servers_are_accepted_except_on_this_computer()
    {
        using var key = ECDsa.Create(ECCurve.NamedCurves.nistP256);
        Assert.Throws<ArgumentException>(() => new ApiClient("http://example.com/blackbox", Guid.NewGuid(), key));
        using var local = new ApiClient("http://127.0.0.1:8088/blackbox", Guid.NewGuid(), key);
        using var remote = new ApiClient("https://blackbox5.nrc-gbg.se", Guid.NewGuid(), key);
    }

    [Fact]
    public async Task A_web_host_page_instead_of_the_service_gives_a_clear_error()
    {
        using var key = ECDsa.Create(ECCurve.NamedCurves.nistP256);
        using var handler = new StubHandler(HttpStatusCode.NotFound, "<html>404 Not Found</html>", "text/html");
        using var api = new ApiClient("https://blackbox5.nrc-gbg.se", Guid.NewGuid(), key, handler);
        var error = await Assert.ThrowsAsync<ApiException>(() => api.GetInfoAsync());
        Assert.Contains("No BlackBox service at this address", error.Message);
        Assert.Contains("404", error.Message);

        using var placeholder = new StubHandler(HttpStatusCode.OK, "<html>Hosted By One.com</html>", "text/html");
        using var api2 = new ApiClient("https://blackbox5.nrc-gbg.se", Guid.NewGuid(), key, placeholder);
        error = await Assert.ThrowsAsync<ApiException>(() => api2.GetInfoAsync());
        Assert.Contains("No BlackBox service at this address", error.Message);
    }

    [Fact]
    public async Task Download_works_with_a_server_that_has_no_sync_endpoint()
    {
        using var key = ECDsa.Create(ECCurve.NamedCurves.nistP256);
        var creator = Guid.NewGuid();
        using var handler = new RoutedHandler(path => path switch
        {
            _ when path.Contains("/sync") => (HttpStatusCode.NotFound, """{"type":"about:blank","title":"Not found","status":404}"""),
            _ when path.Contains("/leaderboard") => (HttpStatusCode.OK, $$"""
                {"game":{"code":"ABC","displayCode":"ABC","name":"Public test","type":"Created","atoms":4,"createdAt":"2026-11-01T10:00:00Z","plays":1,"solved":1},
                 "order":"points","items":[{"id":5,"scoreId":"{{Guid.NewGuid()}}","rank":1,"gameCode":"ABC","playerId":"{{creator}}","playerName":"Ada",
                 "outcome":"Solved","score":28,"gameTimeMs":30000,"raysFired":6,"addedAt":"2026-11-01T10:05:00Z"}]}
                """),
            _ when path.Contains("/games") => (HttpStatusCode.OK, $$"""
                {"items":[{"code":"ABC","displayCode":"ABC","name":"Public test","type":"Created","atoms":4,
                 "createdBy":{"playerId":"{{creator}}","name":"Ada"},"createdAt":"2026-11-01T10:00:00Z","plays":1,"solved":1,"bestScore":28}],
                 "page":1,"pageSize":100,"total":1}
                """),
            _ => (HttpStatusCode.NotFound, """{"title":"Not found","status":404}"""),
        });
        using var api = new ApiClient("https://blackbox5.nrc-gbg.se/public", Guid.NewGuid(), key, handler);

        var game = Assert.Single(await api.DownloadAllAsync());
        Assert.Equal("Public test", game.Name);
        Assert.Equal("Ada", game.CreatedBy!.Name);
        Assert.Equal(28, Assert.Single(game.Scores).Score);
    }

    private sealed class RoutedHandler(Func<string, (HttpStatusCode Status, string Body)> route) : HttpMessageHandler
    {
        protected override Task<HttpResponseMessage> SendAsync(HttpRequestMessage request, CancellationToken cancellationToken)
        {
            var (status, body) = route(request.RequestUri!.AbsolutePath);
            string type = status == HttpStatusCode.OK ? "application/json" : "application/problem+json";
            return Task.FromResult(new HttpResponseMessage(status) { Content = new StringContent(body, System.Text.Encoding.UTF8, type) });
        }
    }

    private sealed class StubHandler(HttpStatusCode status, string body, string mediaType) : HttpMessageHandler
    {
        protected override Task<HttpResponseMessage> SendAsync(HttpRequestMessage request, CancellationToken cancellationToken) =>
            Task.FromResult(new HttpResponseMessage(status) { Content = new StringContent(body, System.Text.Encoding.UTF8, mediaType) });
    }

    [Fact]
    public void Outbox_survives_a_restart_and_keeps_the_latest_player_name()
    {
        string path = Path.Combine(Path.GetTempPath(), $"bb-outbox-{Guid.NewGuid():N}.json");
        try
        {
            var player = Guid.NewGuid();
            var outbox = new OnlineOutbox(path);
            outbox.Add(new OutboxItem { Kind = OutboxKind.UploadGame, PlayerId = player, PlayerName = "Ada", Code = "X" });
            outbox.Add(new OutboxItem { Kind = OutboxKind.SavePlayer, PlayerId = player, PlayerName = "Ada L" });
            outbox.Add(new OutboxItem { Kind = OutboxKind.SavePlayer, PlayerId = player, PlayerName = "Ada Lovelace" });

            var reloaded = new OnlineOutbox(path);
            Assert.Equal(2, reloaded.Count); // the two renames collapse into the newest
            string json = File.ReadAllText(path);
            Assert.DoesNotContain("\"Ada\"", json);
            Assert.Contains("Ada Lovelace", json);
        }
        finally
        {
            File.Delete(path);
        }
    }

    /// <summary>
    /// Runs against a real server when BLACKBOX_TEST_SERVER (e.g. http://127.0.0.1:8088) and
    /// BLACKBOX_TEST_PHP (php.exe, to approve the app with server/dev/approve.php) are set. Otherwise it does nothing.
    /// </summary>
    [Fact]
    public async Task End_to_end_against_a_local_server()
    {
        string? server = Environment.GetEnvironmentVariable("BLACKBOX_TEST_SERVER");
        string? php = Environment.GetEnvironmentVariable("BLACKBOX_TEST_PHP");
        if (string.IsNullOrEmpty(server) || string.IsNullOrEmpty(php))
        {
            return;
        }

        using var key = ECDsa.Create(ECCurve.NamedCurves.nistP256);
        var appId = Guid.NewGuid();
        using var api = new ApiClient(server, appId, key);

        var info = await api.GetInfoAsync();
        Assert.Equal("BlackBox", info.Service);

        var registered = await api.RegisterAsync("C# test", Environment.MachineName, "3.0.0");
        Assert.Equal("pending", registered.Status);
        var pending = await Assert.ThrowsAsync<ApiException>(() => api.FindGamesAsync());
        Assert.Equal("pending", pending.AppStatus);

        Approve(php, appId);
        Assert.Equal("approved", (await api.GetMeAsync()).Status);

        // Play a real game with the C# rules, then let the server check it.
        var random = new Random(7);
        var layout = Layout.Random(4, random);
        var session = new GameSession(layout);
        foreach (var port in Port.All.OrderBy(_ => random.Next()).Take(6))
        {
            session.Fire(port);
        }
        // One wrong check first: the first atom guessed one cell off (5 points), then the right answer.
        var atoms = layout.Atoms.ToList();
        var wrongCell = Board.AllCells().First(c => !layout.Contains(c));
        foreach (var cell in atoms.Skip(1).Append(wrongCell))
        {
            session.ToggleGuess(cell);
        }
        Assert.Equal(1, session.Check().WrongCount);
        session.ToggleGuess(wrongCell);
        session.ToggleGuess(atoms[0]);
        var result = session.Check().Result!;
        var checks = session.WrongChecks.Select(c => (IReadOnlyList<string>)c.Select(g => g.ToString()).ToList()).ToList();

        var player = Guid.NewGuid();
        var outbox = new OnlineOutbox(Path.Combine(Path.GetTempPath(), $"bb-outbox-{Guid.NewGuid():N}.json"));
        outbox.Add(new OutboxItem
        {
            Kind = OutboxKind.SubmitScore, PlayerId = player, PlayerName = "Åsa C#", Code = layout.Code, Name = "C# test game", GameType = "Random",
            Score = new ScoreRequest(Guid.NewGuid(), player, result.Outcome.ToString(), session.FiredPorts,
                session.Guesses.Select(g => g.ToString()).ToList(), 25_000, null, DateTimeOffset.UtcNow, result.Score, checks),
        });
        var sync = await outbox.FlushAsync(api);
        Assert.Equal((1, 0, 0, (string?)null), (sync.Sent, sync.Refused, sync.Waiting, sync.Error));

        var board = await api.GetLeaderboardAsync(layout.Code, byTime: false);
        var entry = Assert.Single(board.Items);
        Assert.Equal(result.Score, entry.Score);
        Assert.Equal("Åsa C#", entry.PlayerName);
        Assert.Equal("C# test game", board.Game.Name);

        // Only the creator may rename; another player of the same app may not.
        var renamed = await api.RenameGameAsync(layout.Code, player, "Renamed from C#");
        Assert.Equal("Renamed from C#", renamed.Name);
        var notOwner = await Assert.ThrowsAsync<ApiException>(() => api.RenameGameAsync(layout.Code, Guid.NewGuid(), "x"));
        Assert.Equal(HttpStatusCode.Forbidden, notOwner.Status);

        var found = await api.FindGamesAsync("Renamed from");
        Assert.Contains(found.Items, g => g.Code == layout.Code);
        Assert.Contains((await api.GetStandingsAsync()).Items, s => s.PlayerId == player);

        // Download everything into a fresh library: the game and its result arrive.
        var all = await api.DownloadAllAsync();
        var downloaded = Assert.Single(all, g => g.Code == layout.Code);
        Assert.Equal("Renamed from C#", downloaded.Name);
        var library = new Library.GameLibrary(Path.Combine(Path.GetTempPath(), $"bb-lib-{Guid.NewGuid():N}.json"));
        library.Load(Path.Combine(Path.GetTempPath(), "no-legacy-here"));
        library.MergeOnline(all);
        var local = library.FindByLayout(layout)!;
        Assert.Equal(Library.GameOrigin.Online, local.Origin);
        Assert.Equal(result.Score, Assert.Single(local.Plays).Score);

        await api.DeleteGameAsync(layout.Code, player);
        var gone = await Assert.ThrowsAsync<ApiException>(() => api.GetGameAsync(layout.Code));
        Assert.Equal(HttpStatusCode.NotFound, gone.Status);
    }

    private static void Approve(string php, Guid appId)
    {
        string script = Path.GetFullPath(Path.Combine(AppContext.BaseDirectory, "..", "..", "..", "..", "..", "server", "dev", "approve.php"));
        using var process = Process.Start(new ProcessStartInfo(php, [script, appId.ToString()]) { RedirectStandardOutput = true })!;
        string output = process.StandardOutput.ReadToEnd();
        process.WaitForExit();
        Assert.Contains("approved", output);
    }
}
