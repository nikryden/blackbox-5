using BlackBox.Core;
using BlackBox.Core.Audio;
using BlackBox.Core.Legacy;
using BlackBox.Core.Library;

namespace BlackBox.Core.Tests;

public sealed class GameLibraryTests : IDisposable
{
    private readonly string _folder = Path.Combine(Path.GetTempPath(), "BlackBoxTests", Guid.NewGuid().ToString("N"));
    private readonly string _noLegacy;

    public GameLibraryTests()
    {
        Directory.CreateDirectory(_folder);
        _noLegacy = Path.Combine(_folder, "no-legacy");
    }

    public void Dispose() => Directory.Delete(_folder, recursive: true);

    private string LibraryPath => Path.Combine(_folder, "library.json");

    private GameLibrary NewLibrary()
    {
        var library = new GameLibrary(LibraryPath);
        library.Load(_noLegacy);
        return library;
    }

    private static Layout L(params (int Col, int Row)[] cells) => Layout.From(cells.Select(c => new Cell(c.Col, c.Row)));

    [Fact]
    public void Games_plays_and_settings_survive_save_and_load()
    {
        var library = NewLibrary();
        library.Settings.PlayerName = "Ada";
        library.Settings.TimeLimitMinutes = 5;
        var game = library.AddCreated("Corner trap", L((0, 0), (7, 7)));
        library.RecordPlay(game, new PlayRecord
        {
            PlayedAt = DateTimeOffset.Now, Player = "Ada", Outcome = GameOutcome.Solved,
            Score = 9, Duration = TimeSpan.FromSeconds(83), TimeLimit = TimeSpan.FromMinutes(5), RaysFired = 6,
        });
        library.Save();

        var reloaded = NewLibrary();
        var loaded = Assert.Single(reloaded.Games);
        Assert.Equal("Ada", reloaded.Settings.PlayerName);
        Assert.Equal(5, reloaded.Settings.TimeLimitMinutes);
        Assert.Equal("Corner trap", loaded.Name);
        Assert.Equal(GameOrigin.Created, loaded.Origin);
        Assert.Equal(L((0, 0), (7, 7)), loaded.Layout);
        Assert.Equal(9, loaded.Best!.Score);
        Assert.Equal(TimeSpan.FromSeconds(83), loaded.BestTime);
        Assert.Equal(TimeSpan.FromMinutes(5), loaded.Plays[0].TimeLimit);
    }

    private static PlayRecord Solved(string player, int score, int seconds) => new()
    {
        PlayedAt = DateTimeOffset.Now, Player = player, Outcome = GameOutcome.Solved,
        Score = score, Duration = TimeSpan.FromSeconds(seconds), RaysFired = 3,
    };

    [Fact]
    public void Players_can_be_added_selected_and_survive_reload()
    {
        var library = NewLibrary();
        Assert.Single(library.Players);
        library.AddPlayer("  Ada ");
        library.AddPlayer("Bob");
        Assert.Equal("Bob", library.CurrentPlayer);
        library.SelectPlayer("ada");
        Assert.Equal("Ada", library.CurrentPlayer);
        library.Save();

        var reloaded = NewLibrary();
        Assert.Equal(3, reloaded.Players.Count);
        Assert.Equal(["Ada", "Bob"], reloaded.Players.Skip(1));
        Assert.Equal("Ada", reloaded.CurrentPlayer);
    }

    [Fact]
    public void Every_player_has_a_stable_online_id_that_survives_rename_and_reload()
    {
        var library = NewLibrary();
        library.AddPlayer("Ada");
        Guid id = library.PlayerId("Ada");
        Assert.NotEqual(Guid.Empty, id);
        Assert.Equal(id, library.PlayerId("ada"));
        library.RenamePlayer("Ada", "Ada L");
        Assert.Equal(id, library.PlayerId("Ada L"));
        Assert.Equal("Ada L", library.PlayerName(id));
        library.Settings.Online.Enabled = true;
        library.Settings.Online.AppId = Guid.NewGuid();
        library.Save();

        var reloaded = NewLibrary();
        Assert.Equal(id, reloaded.PlayerId("Ada L"));
        Assert.True(reloaded.Settings.Online.Enabled);
        Assert.Equal(library.Settings.Online.AppId, reloaded.Settings.Online.AppId);
        Assert.All(reloaded.Players, p => Assert.NotEqual(Guid.Empty, reloaded.PlayerId(p)));
        Assert.Equal(reloaded.Players.Count, reloaded.Players.Select(reloaded.PlayerId).Distinct().Count());

        reloaded.RemovePlayer("Ada L");
        Assert.Null(reloaded.PlayerName(id));
    }

    [Fact]
    public void Online_server_defaults_to_the_blackbox5_domain_and_old_addresses_are_moved()
    {
        const string expected = "https://blackbox5.nrc-gbg.se/public";
        var library = NewLibrary();
        Assert.Equal(expected, library.Settings.Online.ServerUrl);
        foreach (string old in new[] { "https://nrc-gbg.se/blackbox/", "https://blackbox5.nrc-gbg.se", "https://blackbox5.nrc-gbg.se/public/api/v1" })
        {
            library.Settings.Online.ServerUrl = old;
            library.Save();
            Assert.Equal(expected, NewLibrary().Settings.Online.ServerUrl);
        }

        library.Settings.Online.ServerUrl = "http://127.0.0.1:8088";
        library.Save();
        Assert.Equal("http://127.0.0.1:8088", NewLibrary().Settings.Online.ServerUrl); // a chosen address is kept
    }

    private static Online.ScoreInfo Remote(long id, string player, int score, int ms, Guid? scoreId = null, string outcome = "Solved") =>
        new(id, scoreId ?? Guid.NewGuid(), null, "", Guid.NewGuid(), player, outcome, score, ms, null, 3, DateTimeOffset.UtcNow);

    private static Online.SyncGame RemoteGame(Layout layout, string name, string creator, params Online.ScoreInfo[] scores) =>
        new(layout.Code, name, "Created", layout.Count, new Online.CreatorInfo(Guid.NewGuid(), creator), DateTimeOffset.UtcNow, scores.ToList());

    [Fact]
    public void Sync_marks_which_games_are_on_the_web_and_the_mark_is_saved()
    {
        var library = NewLibrary();
        var mine = library.AddCreated("Mine", L((1, 1)));
        var onlyHere = library.AddCreated("Only here", L((3, 3)));
        library.MergeOnline([RemoteGame(L((1, 1)), "Mine", "Nik"), RemoteGame(L((2, 2), (5, 5)), "Bob's", "Bob")]);

        Assert.True(mine.OnServer);
        Assert.False(mine.FromServer);
        Assert.False(onlyHere.OnServer);
        var theirs = library.Games.Single(g => g.Name == "Bob's");
        Assert.True(theirs.OnServer && theirs.FromServer);

        library.Save();
        var reloaded = NewLibrary();
        Assert.True(reloaded.Games.Single(g => g.Name == "Mine").OnServer);

        // Deleted on the server: no longer marked.
        reloaded.MergeOnline([]);
        Assert.False(reloaded.Games.Single(g => g.Name == "Mine").OnServer);
    }

    [Fact]
    public void Downloaded_games_and_results_join_the_library_and_leaderboards()
    {
        var library = NewLibrary();
        var theirs = L((2, 2), (5, 5));
        var result = library.MergeOnline([RemoteGame(theirs, "Bob's puzzle", "Bob", Remote(1, "Bob", 6, 40_000), Remote(2, "Cy", 9, 30_000))]);

        Assert.Equal(new OnlineMergeResult(1, 0, 2, 0, 1), result);
        var game = Assert.Single(library.Games);
        Assert.Equal(GameOrigin.Online, game.Origin);
        Assert.Equal("Bob's puzzle", game.Name);
        Assert.Equal("Bob", game.Author);
        Assert.All(game.Plays, p => Assert.True(p.FromOnline));
        Assert.Equal(["Bob", "Cy"], game.Leaderboard.Select(p => p.Player));
        Assert.Null(game.LastPlayedHere); // not on the "recently played" list
        Assert.Contains(library.Standings(), s => s.Player == "Bob" && s.FirstPlaces == 1);

        // A second sync with the same data changes nothing.
        Assert.Equal(new OnlineMergeResult(0, 0, 0, 0, 1), library.MergeOnline([RemoteGame(theirs, "Bob's puzzle", "Bob", Remote(1, "Bob", 6, 40_000), Remote(2, "Cy", 9, 30_000))]));
        Assert.Equal(2, game.Plays.Count);
    }

    [Fact]
    public void My_own_results_coming_back_from_the_server_are_not_added_twice()
    {
        var library = NewLibrary();
        var layout = L((1, 1));
        var game = library.AddCreated("Mine", layout);
        var mine = Solved("Nik", 4, 20);
        mine.ScoreId = Guid.NewGuid();
        var older = Solved("Nik", 7, 50); // from before plays had an ID: matched by its details
        library.RecordPlay(game, mine);
        library.RecordPlay(game, older);

        var result = library.MergeOnline([RemoteGame(layout, "Mine", "Nik",
            Remote(10, "Nik", 4, 20_000, mine.ScoreId), Remote(11, "Nik", 7, 50_000), Remote(12, "Ada", 5, 25_000))]);

        Assert.Equal(1, result.PlaysAdded);
        Assert.Equal(3, game.Plays.Count);
        Assert.Equal(10, mine.OnlineId);
        Assert.Equal(11, older.OnlineId);
        Assert.Equal(GameOrigin.Created, game.Origin); // my own game stays mine
        Assert.Equal("Mine", game.Name);
    }

    [Fact]
    public void Renames_and_deletions_on_the_server_are_followed()
    {
        var library = NewLibrary();
        var kept = L((3, 3));
        var gone = L((4, 4));
        var playedHere = L((6, 6));
        library.MergeOnline([
            RemoteGame(kept, "Old name", "Bob", Remote(1, "Bob", 6, 40_000), Remote(2, "Cy", 9, 30_000)),
            RemoteGame(gone, "Deleted soon", "Bob", Remote(3, "Bob", 6, 40_000)),
            RemoteGame(playedHere, "Played here", "Bob"),
        ]);
        library.RecordPlay(library.FindByLayout(playedHere)!, Solved("Nik", 3, 10));

        var result = library.MergeOnline([
            RemoteGame(kept, "New name", "Bob", Remote(1, "Bobby", 6, 40_000)), // Cy's score was deleted, Bob renamed
        ]);

        var keptGame = library.FindByLayout(kept)!;
        Assert.Equal("New name", keptGame.Name);
        Assert.Equal("Bobby", Assert.Single(keptGame.Plays).Player);
        Assert.Null(library.FindByLayout(gone));                 // deleted online, never played here
        Assert.NotNull(library.FindByLayout(playedHere));        // deleted online, but played here: kept
        Assert.Equal(1, result.GamesRemoved);
        Assert.Equal(2, result.PlaysRemoved);
    }

    [Fact]
    public void Downloaded_games_get_a_unique_name_and_survive_reload()
    {
        var library = NewLibrary();
        library.AddCreated("Puzzle", L((0, 0)));
        library.MergeOnline([RemoteGame(L((7, 7)), "Puzzle", "Bob", Remote(1, "Bob", 6, 40_000))]);
        library.Save();

        var reloaded = NewLibrary();
        var online = reloaded.Games.Single(g => g.Origin == GameOrigin.Online);
        Assert.Equal("Puzzle (2)", online.Name);
        var play = Assert.Single(online.Plays);
        Assert.True(play.FromOnline);
        Assert.Equal(1, play.OnlineId);
    }

    [Fact]
    public void Session_records_the_order_rays_were_fired()
    {
        var session = new GameSession(L((3, 3)));
        session.Fire(new Port(5));
        session.Fire(new Port(30));
        session.Fire(new Port(5)); // already used: ignored
        Assert.Equal([5, 30], session.FiredPorts);
    }

    [Fact]
    public void Player_names_must_be_unique_and_not_empty()
    {
        var library = NewLibrary();
        library.AddPlayer("Ada");
        Assert.NotNull(library.ValidatePlayerName("ADA"));
        Assert.NotNull(library.ValidatePlayerName("   "));
        Assert.NotNull(library.ValidatePlayerName(new string('x', 41)));
        Assert.Null(library.ValidatePlayerName("Ada", except: "Ada")); // renaming to itself
        Assert.Throws<LibraryException>(() => library.AddPlayer("ada"));
    }

    [Fact]
    public void Renaming_a_player_moves_their_scores()
    {
        var library = NewLibrary();
        library.AddPlayer("Ada");
        var game = library.AddCreated("Mine", L((1, 1)));
        library.RecordPlay(game, Solved("Ada", 5, 60));
        library.RenamePlayer("Ada", "Ada L");
        Assert.Equal("Ada L", library.CurrentPlayer);
        Assert.Equal("Ada L", game.Author);
        Assert.Equal("Ada L", game.Plays[0].Player);
        Assert.Contains("Ada L", library.Players);
        Assert.DoesNotContain("Ada", library.Players);
    }

    [Fact]
    public void Removing_a_player_keeps_history_and_never_leaves_the_list_empty()
    {
        var library = NewLibrary();
        string first = library.CurrentPlayer;
        library.AddPlayer("Ada");
        var game = library.AddCreated("Mine", L((1, 1)));
        library.RecordPlay(game, Solved("Ada", 5, 60));
        library.RemovePlayer("Ada");
        Assert.Equal(first, library.CurrentPlayer);
        Assert.Single(game.Plays);
        Assert.Throws<LibraryException>(() => library.RemovePlayer(first));
    }

    [Fact]
    public void Leaderboard_has_each_players_best_and_best_for_filters_by_player()
    {
        var library = NewLibrary();
        var game = library.AddCreated("Mine", L((1, 1)));
        library.RecordPlay(game, Solved("Ada", 8, 60));
        library.RecordPlay(game, Solved("Ada", 6, 90));
        library.RecordPlay(game, Solved("Bob", 6, 45));
        library.RecordPlay(game, new PlayRecord { Player = "Cy", Outcome = GameOutcome.Failed, Score = 1 });

        Assert.Equal(["Bob", "Ada"], game.Leaderboard.Select(p => p.Player));
        Assert.Equal(6, game.BestFor("ada")!.Score);
        Assert.Null(game.BestFor("Cy"));
    }

    [Fact]
    public void Top_plays_keep_the_ten_best_and_can_be_sorted_by_time()
    {
        var library = NewLibrary();
        var game = library.AddCreated("Mine", L((1, 1)));
        for (int i = 0; i < 12; i++)
        {
            library.RecordPlay(game, Solved(i % 2 == 0 ? "Ada" : "Bob", score: 5 + i, seconds: 200 - i * 10));
        }
        library.RecordPlay(game, new PlayRecord { Player = "Cy", Outcome = GameOutcome.Failed, Score = 1, Duration = TimeSpan.FromSeconds(1) });

        var byPoints = game.TopPlays();
        Assert.Equal(10, byPoints.Count);
        Assert.Equal(Enumerable.Range(5, 10), byPoints.Select(p => p.Score)); // same player can appear more than once
        Assert.All(byPoints, p => Assert.True(p.IsSolved));

        var byTime = game.TopPlays(LeaderboardOrder.Time);
        Assert.Equal(10, byTime.Count);
        Assert.Equal(TimeSpan.FromSeconds(90), byTime[0].Duration);
        Assert.Equal(16, byTime[0].Score);
        Assert.True(byTime.Zip(byTime.Skip(1)).All(pair => pair.First.Duration <= pair.Second.Duration));
    }

    [Fact]
    public void Standings_rank_players_by_games_led_then_games_solved()
    {
        var library = NewLibrary();
        var a = library.AddCreated("A", L((1, 1)));
        var b = library.AddCreated("B", L((2, 2)));
        var c = library.AddCreated("C", L((3, 3)));
        library.RecordPlay(a, Solved("Ada", 5, 60));
        library.RecordPlay(a, Solved("Bob", 7, 30));
        library.RecordPlay(b, Solved("Bob", 4, 30));
        library.RecordPlay(b, Solved("Ada", 4, 50));
        library.RecordPlay(c, Solved("Cy", 3, 30));
        library.RecordPlay(c, Solved("Bob", 9, 30));

        var standings = library.Standings();

        // Each leads one game (Bob leads B: same score as Ada, but faster); then more games solved ranks higher.
        Assert.Equal(["Bob", "Ada", "Cy"], standings.Select(s => s.Player));
        Assert.Equal(new PlayerStanding("Bob", 1, 3, 3), standings[0]);
        Assert.Equal(new PlayerStanding("Ada", 1, 2, 2), standings[1]);
    }

    [Fact]
    public void Old_libraries_get_players_from_their_play_history()
    {
        var library = NewLibrary();
        var game = library.AddCreated("Mine", L((1, 1)));
        library.RecordPlay(game, Solved("Nik", 8, 60));
        library.RecordPlay(game, Solved("Lisa", 8, 60));
        library.Settings.Players = new(); // as written before players existed
        library.Settings.PlayerName = "Nik";
        library.Save();

        var reloaded = NewLibrary();
        Assert.Equal(["Nik", "Lisa"], reloaded.Players);
        Assert.Equal("Nik", reloaded.CurrentPlayer);
    }

    [Fact]
    public void Sound_choices_are_saved_and_default_when_missing_or_invalid()
    {
        var library = NewLibrary();
        Assert.Equal(SoundSource.Of(BuiltInSound.ArrowImpact), library.Settings.GetSoundSource(SoundEffect.Hit));
        library.Settings.SetSound(SoundEffect.Hit, SoundSource.Of(BuiltInSound.Explosion), 0.4);
        library.Settings.SetSound(SoundEffect.Tick, SoundSource.Silent, 1);
        library.Settings.SetSound(SoundEffect.Solved, SoundSource.OfFile("solved-1234.mp3"), 2.5);
        library.Settings.Sounds["Detour"] = new EffectSound { Source = "file:../../escape.mp3" };
        library.Save();

        var settings = NewLibrary().Settings;
        Assert.Equal(SoundSource.Of(BuiltInSound.Explosion), settings.GetSoundSource(SoundEffect.Hit));
        Assert.Equal(0.4, settings.GetSoundVolume(SoundEffect.Hit));
        Assert.Equal(SoundSource.Silent, settings.GetSoundSource(SoundEffect.Tick));
        Assert.Equal("solved-1234.mp3", settings.GetSoundSource(SoundEffect.Solved).FileName);
        Assert.Equal(1.0, settings.GetSoundVolume(SoundEffect.Solved));
        Assert.Equal(SoundSource.Of(BuiltInSound.Laser), settings.GetSoundSource(SoundEffect.Detour)); // unsafe value ignored

        settings.ResetSound(SoundEffect.Hit);
        Assert.Equal(SoundSource.Of(BuiltInSound.ArrowImpact), settings.GetSoundSource(SoundEffect.Hit));
    }

    [Fact]
    public void Replaying_a_random_layout_reuses_the_same_saved_game()
    {
        var library = NewLibrary();
        var layout = L((1, 1), (2, 2), (3, 3));

        var first = library.GetOrAddRandom(layout);
        var second = library.GetOrAddRandom(layout);
        var other = library.GetOrAddRandom(L((4, 4)));

        Assert.Same(first, second);
        Assert.Equal("Random #1", first.Name);
        Assert.Equal("Random #2", other.Name);
        Assert.Equal(GameOrigin.Random, first.Origin);
    }

    [Fact]
    public void Names_and_layouts_must_be_unique()
    {
        var library = NewLibrary();
        var game = library.AddCreated("Mine", L((1, 1)));

        Assert.NotNull(library.ValidateName("mine"));
        Assert.Null(library.ValidateName("mine", except: game));
        Assert.NotNull(library.ValidateName("   "));
        Assert.NotNull(library.ValidateLayout(L((1, 1))));
        Assert.NotNull(library.ValidateLayout(Layout.Empty));
        Assert.Throws<LibraryException>(() => library.AddCreated("Other", L((1, 1))));
        Assert.Same(game, library.Import(L((1, 1))));
    }

    [Fact]
    public void Changing_the_layout_clears_the_play_history()
    {
        var library = NewLibrary();
        var game = library.AddCreated("Edit me", L((1, 1)));
        library.RecordPlay(game, new PlayRecord { Outcome = GameOutcome.Solved });

        library.ChangeLayout(game, L((2, 2)));

        Assert.Empty(game.Plays);
        Assert.Equal(L((2, 2)), game.Layout);
    }

    [Fact]
    public void Damaged_file_is_kept_and_library_starts_empty()
    {
        File.WriteAllText(LibraryPath, "{ not json");
        var library = NewLibrary();
        Assert.Empty(library.Games);
        Assert.Single(Directory.GetFiles(_folder, "library.json.damaged-*"));
    }

    [Fact]
    public void Games_and_scores_from_the_2012_version_are_imported_on_first_run()
    {
        string legacy = Path.Combine(_folder, "legacy");
        Directory.CreateDirectory(legacy);
        // Old format: encrypted string of 1-based "XY" pairs sorted by row, then column.
        string created = LegacyCrypto.Encrypt("2133");   // atoms at (2,1) and (3,3)
        string random = LegacyCrypto.Encrypt("8878");    // atoms at (8,8) and (7,8)
        File.WriteAllText(Path.Combine(legacy, "ListOfGames.xml"), $"""
            <?xml version="1.0"?>
            <ArrayOfGameinfo>
              <Gameinfo><Id>{created}</Id><Count>2</Count><Name>Old favourite</Name><TimeTaken /></Gameinfo>
            </ArrayOfGameinfo>
            """);
        File.WriteAllText(Path.Combine(legacy, "Score.xml"), $"""
            <?xml version="1.0"?>
            <ArrayOfScore>
              <Score><Gameid>{created}</Gameid><Timetaken>{TimeSpan.FromSeconds(95).Ticks}</Timetaken><Points>7</Points><Name>Nik</Name><PlayDate>2012-06-09T20:15:00</PlayDate><NumberOfAtoms>2</NumberOfAtoms></Score>
              <Score><Gameid>{random}</Gameid><Timetaken>0</Timetaken><Points>12</Points><Name /><PlayDate>2012-06-10T10:00:00</PlayDate><NumberOfAtoms>2</NumberOfAtoms></Score>
              <Score><Gameid>garbage</Gameid></Score>
            </ArrayOfScore>
            """);

        var library = new GameLibrary(LibraryPath);
        library.Load(legacy);

        Assert.Equal(2, library.LegacyImportCount);
        var favourite = library.Games.Single(g => g.Name == "Old favourite");
        Assert.Equal(L((1, 0), (2, 2)), favourite.Layout);
        Assert.Equal(7, favourite.Best!.Score);
        Assert.Equal("Nik", favourite.Plays[0].Player);
        Assert.Equal(TimeSpan.FromSeconds(95), favourite.BestTime);
        Assert.Contains(library.Games, g => g.Layout == L((7, 7), (6, 7)) && g.Origin == GameOrigin.Legacy);
        Assert.True(File.Exists(LibraryPath));

        // Second run: the new library exists, so nothing is imported again.
        var again = new GameLibrary(LibraryPath);
        again.Load(legacy);
        Assert.Equal(0, again.LegacyImportCount);
        Assert.Equal(2, again.Games.Count);
    }

    private static PlayRecord PlayBy(string player, bool solved) => new()
    {
        PlayedAt = DateTimeOffset.Now, Player = player, Outcome = solved ? GameOutcome.Solved : GameOutcome.GaveUp,
        Score = 9, Duration = TimeSpan.FromSeconds(60), RaysFired = 4,
    };

    /// <summary>Four library games a, b, c, d (oldest first) and one random game; same cases as the web game's test.</summary>
    private (GameLibrary Library, SavedGame A, SavedGame B, SavedGame C, SavedGame D, SavedGame Random) PlayableSetup()
    {
        var library = NewLibrary();
        var start = new DateTimeOffset(2026, 1, 1, 0, 0, 0, TimeSpan.Zero);
        var d = library.Import(L((3, 3)), "d");
        var a = library.AddCreated("a", L((0, 0)));
        var c = library.Import(L((2, 2)), "c");
        var b = library.AddCreated("b", L((1, 1)));
        var random = library.GetOrAddRandom(L((4, 4)));
        (a.CreatedAt, b.CreatedAt, c.CreatedAt, d.CreatedAt, random.CreatedAt) = (start, start.AddDays(1), start.AddDays(2), start.AddDays(3), start);
        c.Origin = GameOrigin.Online;
        return (library, a, b, c, d, random);
    }

    [Fact]
    public void Playable_games_leave_out_random_games_and_are_oldest_first()
    {
        var (library, a, b, c, d, _) = PlayableSetup();
        Assert.Equal([a, b, c, d], library.PlayableGames);
    }

    [Fact]
    public void Next_game_is_the_next_one_not_played_then_the_next_one_not_solved()
    {
        var (library, a, b, c, d, random) = PlayableSetup();
        Assert.Same(a, library.NextToPlay(null, "Ada"));
        Assert.Same(a, library.NextToPlay(random, "Ada"));
        Assert.Same(c, library.NextToPlay(b, "Ada"));
        Assert.Same(a, library.NextToPlay(d, "Ada"));

        library.RecordPlay(c, PlayBy("Ada", solved: true));
        library.RecordPlay(d, PlayBy("Bob", solved: true)); // someone else's play doesn't count
        Assert.Same(d, library.NextToPlay(b, "ada"));

        library.RecordPlay(a, PlayBy("Ada", solved: false));
        library.RecordPlay(b, PlayBy("Ada", solved: false));
        library.RecordPlay(d, PlayBy("Ada", solved: true));
        // Everything played: the next one not solved, never the current game.
        Assert.Same(a, library.NextToPlay(d, "Ada"));
        Assert.Same(b, library.NextToPlay(a, "Ada"));
        Assert.Same(a, library.NextToPlay(b, "Ada"));

        library.RecordPlay(a, PlayBy("Ada", solved: true));
        Assert.Null(library.NextToPlay(b, "Ada"));
        Assert.Same(b, library.NextToPlay(null, "Ada"));
    }

    [Fact]
    public void Random_game_is_one_not_played_then_one_not_solved()
    {
        var (library, a, b, c, d, _) = PlayableSetup();
        library.RecordPlay(a, PlayBy("Ada", solved: true));
        library.RecordPlay(b, PlayBy("Ada", solved: false));
        var rng = new Random(1);
        for (int i = 0; i < 20; i++)
        {
            Assert.Contains(library.RandomToPlay("Ada", rng), new[] { c, d });
        }
        Assert.Same(d, library.RandomToPlay("Ada", rng, except: c));

        library.RecordPlay(c, PlayBy("Ada", solved: true));
        library.RecordPlay(d, PlayBy("Ada", solved: true));
        Assert.Same(b, library.RandomToPlay("Ada", rng));
        Assert.Null(library.RandomToPlay("Ada", rng, except: b));
    }
}
