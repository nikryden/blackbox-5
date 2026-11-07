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
}
