using System.Text.Json;
using System.Text.Json.Serialization;
using BlackBox.Core.Audio;
using BlackBox.Core.Legacy;

namespace BlackBox.Core.Library;

public sealed class AppSettings
{
    /// <summary>The player who is playing now (one of <see cref="Players"/>).</summary>
    public string PlayerName { get; set; } = Environment.UserName;

    /// <summary>Everyone who plays on this computer. Scores are recorded under the current player's name.</summary>
    public List<string> Players { get; set; } = new();

    public int RandomAtomCount { get; set; } = 4;

    /// <summary>Whether "New random game" on the home page is open; null until the player opens or closes it.</summary>
    public bool? HomeRandomOpen { get; set; }

    /// <summary>Selected time limit in minutes; 0 means untimed.</summary>
    public int TimeLimitMinutes { get; set; }

    public bool SoundEnabled { get; set; } = true;

    /// <summary>Master volume for sound effects, from 0 to 1.</summary>
    public double SoundVolume { get; set; } = 0.7;

    /// <summary>How leaderboards are sorted (remembered between screens).</summary>
    public LeaderboardOrder LeaderboardOrder { get; set; }

    /// <summary>Background music during games.</summary>
    public bool MusicEnabled { get; set; } = true;

    /// <summary>Music volume, from 0 to 1.</summary>
    public double MusicVolume { get; set; } = 0.3;

    /// <summary>Per-effect sound choices, keyed by <see cref="SoundEffect"/> name. Missing entries use the defaults.</summary>
    public Dictionary<string, EffectSound> Sounds { get; set; } = new();

    /// <summary>The GUID of each player (by name), used as their ID in the online service.</summary>
    public Dictionary<string, Guid> PlayerIds { get; set; } = new(StringComparer.OrdinalIgnoreCase);

    public OnlineSettings Online { get; set; } = new();

    public SoundSource GetSoundSource(SoundEffect effect) =>
        Sounds.TryGetValue(effect.ToString(), out var sound) && SoundSource.TryParse(sound.Source, out var source)
            ? source.Value
            : SoundSource.Of(SoundCatalog.DefaultFor(effect));

    /// <summary>Volume of one effect relative to the master volume, from 0 to 1.</summary>
    public double GetSoundVolume(SoundEffect effect) =>
        Sounds.TryGetValue(effect.ToString(), out var sound) ? Math.Clamp(sound.Volume, 0, 1) : 1.0;

    public void SetSound(SoundEffect effect, SoundSource source, double volume) =>
        Sounds[effect.ToString()] = new EffectSound { Source = source.ToString(), Volume = Math.Clamp(volume, 0, 1) };

    public void ResetSound(SoundEffect effect) => Sounds.Remove(effect.ToString());
}

/// <summary>Settings for the online scores and leaderboards service.</summary>
public sealed class OnlineSettings
{
    public const string DefaultServer = "https://blackbox5.nrc-gbg.se/public";

    /// <summary>Earlier default addresses; settings that still have one are moved to <see cref="DefaultServer"/>.</summary>
    internal static readonly string[] OldDefaultServers = ["https://nrc-gbg.se/blackbox", "https://blackbox5.nrc-gbg.se"];

    /// <summary>The site address as stored: no trailing slash and without "/api/v1" (the client adds that).</summary>
    public static string Normalize(string url)
    {
        url = url.Trim().TrimEnd('/');
        if (url.EndsWith("/api/v1", StringComparison.OrdinalIgnoreCase))
        {
            url = url[..^"/api/v1".Length];
        }
        return url;
    }

    /// <summary>Off until the user turns it on; nothing is sent before that.</summary>
    public bool Enabled { get; set; }

    public string ServerUrl { get; set; } = DefaultServer;

    /// <summary>This installation's ID; created the first time online is turned on.</summary>
    public Guid? AppId { get; set; }

    /// <summary>Last known registration status: "", "pending", "approved", "rejected" or "revoked".</summary>
    public string Status { get; set; } = "";

    /// <summary>Local player name -> the account that player is signed in with. Players without one are not shared online.</summary>
    public Dictionary<string, PlayerAccount> Accounts { get; set; } = new(StringComparer.OrdinalIgnoreCase);
}

/// <summary>A local player's sign-in on the online service (one account per local player).</summary>
public sealed class PlayerAccount
{
    public Guid UserId { get; set; }

    /// <summary>The username on the server; scores show this name online.</summary>
    public string Username { get; set; } = "";

    /// <summary>The account's player on the server.</summary>
    public Guid PlayerId { get; set; }

    /// <summary>The device token, protected by the app (Windows DPAPI); never stored in plain text.</summary>
    public string ProtectedToken { get; set; } = "";

    public DateTimeOffset SignedInAt { get; set; }
}

public sealed class EffectSound
{
    /// <summary>A <see cref="SoundSource"/> in text form.</summary>
    public string Source { get; set; } = "";

    public double Volume { get; set; } = 1.0;
}

/// <summary>What a download from the online service changed.</summary>
public sealed record OnlineMergeResult(int GamesAdded, int GamesRemoved, int PlaysAdded, int PlaysRemoved, int GamesOnServer);

/// <summary>One player's overall results across the library.</summary>
public sealed record PlayerStanding(string Player, int FirstPlaces, int GamesSolved, int Plays);

/// <summary>Thrown for user-facing problems such as a duplicate name.</summary>
public sealed class LibraryException(string message) : Exception(message);

/// <summary>
/// All saved games, their play history and the app settings, stored in a single JSON file
/// (%LOCALAPPDATA%\BlackBox\library.json by default). Every layout is stored once: playing the same
/// layout again adds a play to the existing game.
/// </summary>
public sealed class GameLibrary
{
    private const int CurrentVersion = 1;

    private readonly string _path;
    private readonly TimeProvider _time;
    private List<SavedGame> _games = new();

    public GameLibrary(string? path = null, TimeProvider? timeProvider = null)
    {
        _path = path ?? DefaultPath;
        _time = timeProvider ?? TimeProvider.System;
    }

    public static string DefaultPath => Path.Combine(
        Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "BlackBox", "library.json");

    public string FilePath => _path;

    public AppSettings Settings { get; private set; } = new();

    public IReadOnlyList<SavedGame> Games => _games;

    /// <summary>Number of games imported from the 2012 version during the last <see cref="Load"/>.</summary>
    public int LegacyImportCount { get; private set; }

    /// <summary>Loads the library. On first run, imports games and scores from the 2012 version if present.</summary>
    public void Load(string? legacyFolder = null)
    {
        LegacyImportCount = 0;
        if (File.Exists(_path))
        {
            try
            {
                var data = JsonSerializer.Deserialize(File.ReadAllText(_path), LibraryJsonContext.Default.LibraryFile) ?? new LibraryFile();
                Settings = data.Settings ?? new AppSettings();
                _games = (data.Games ?? new()).Where(g => Layout.TryParse(g.Code, out _)).ToList();
                NormalizePlayers();
            }
            catch (JsonException)
            {
                // Keep the damaged file for inspection and start fresh rather than crashing.
                File.Copy(_path, _path + $".damaged-{_time.GetUtcNow():yyyyMMddHHmmss}", overwrite: true);
                Settings = new AppSettings();
                _games = new();
                NormalizePlayers();
            }
            return;
        }

        Settings = new AppSettings();
        _games = new();
        LegacyImportCount = LegacyImporter.Import(this, legacyFolder ?? LegacyImporter.DefaultFolder);
        NormalizePlayers();
        if (LegacyImportCount > 0)
        {
            Save();
        }
    }

    public void Save()
    {
        Directory.CreateDirectory(Path.GetDirectoryName(Path.GetFullPath(_path))!);
        var data = new LibraryFile { Version = CurrentVersion, Settings = Settings, Games = _games };
        string temp = _path + ".tmp";
        File.WriteAllText(temp, JsonSerializer.Serialize(data, LibraryJsonContext.Default.LibraryFile));
        File.Move(temp, _path, overwrite: true);
    }

    public SavedGame? Find(Guid id) => _games.FirstOrDefault(g => g.Id == id);

    public SavedGame? FindByLayout(Layout layout) => _games.FirstOrDefault(g => g.Code == layout.Code);

    public bool NameExists(string name, SavedGame? except = null) =>
        _games.Any(g => g != except && string.Equals(g.Name, name.Trim(), StringComparison.OrdinalIgnoreCase));

    /// <summary>Returns an error message for an invalid name, or null when the name can be used.</summary>
    public string? ValidateName(string? name, SavedGame? except = null)
    {
        if (string.IsNullOrWhiteSpace(name)) return "Enter a name.";
        if (name.Trim().Length > 60) return "Use at most 60 characters.";
        if (NameExists(name, except)) return $"A game called \"{name.Trim()}\" already exists.";
        return null;
    }

    /// <summary>Returns an error message if this layout can't be saved as a new game, or null when it can.</summary>
    public string? ValidateLayout(Layout layout, SavedGame? except = null)
    {
        if (layout.Count < Layout.MinAtoms) return "Place at least one atom.";
        if (layout.Count > Layout.MaxAtoms) return $"Use at most {Layout.MaxAtoms} atoms.";
        var existing = FindByLayout(layout);
        if (existing is not null && existing != except) return $"This layout is already saved as \"{existing.Name}\".";
        return null;
    }

    public string UniqueName(string baseName)
    {
        if (!NameExists(baseName)) return baseName;
        for (int i = 2; ; i++)
        {
            string candidate = $"{baseName} ({i})";
            if (!NameExists(candidate)) return candidate;
        }
    }

    /// <summary>Saves a hand-made game.</summary>
    public SavedGame AddCreated(string name, Layout layout) => Add(name, layout, GameOrigin.Created);

    /// <summary>Adds a game from a shared code. If the layout is already saved, returns the existing game.</summary>
    public SavedGame Import(Layout layout, string? name = null) =>
        FindByLayout(layout) ?? Add(UniqueName(string.IsNullOrWhiteSpace(name) ? "Imported game" : name.Trim()), layout, GameOrigin.Imported);

    /// <summary>Returns the saved game for a random layout, adding it as "Random #n" if it is new.</summary>
    public SavedGame GetOrAddRandom(Layout layout)
    {
        if (FindByLayout(layout) is { } existing) return existing;
        int next = _games.Count(g => g.Origin == GameOrigin.Random) + 1;
        return Add(UniqueName($"Random #{next}"), layout, GameOrigin.Random);
    }

    internal SavedGame AddLegacy(string name, Layout layout, DateTimeOffset createdAt)
    {
        var game = Add(UniqueName(name), layout, GameOrigin.Legacy);
        game.CreatedAt = createdAt;
        return game;
    }

    public void Rename(SavedGame game, string newName)
    {
        if (ValidateName(newName, game) is { } error) throw new LibraryException(error);
        game.Name = newName.Trim();
    }

    /// <summary>Changes the atoms of a game. Its play history no longer applies, so it is cleared.</summary>
    public void ChangeLayout(SavedGame game, Layout layout)
    {
        if (ValidateLayout(layout, game) is { } error) throw new LibraryException(error);
        if (game.Code == layout.Code) return;
        game.Code = layout.Code;
        game.Plays.Clear();
    }

    public void Delete(SavedGame game) => _games.Remove(game);

    public void RecordPlay(SavedGame game, PlayRecord play)
    {
        if (!_games.Contains(game)) throw new InvalidOperationException("Game is not in this library.");
        game.Plays.Add(play);
    }

    /// <summary>
    /// The games "Play next game" and "Play a random game" choose from: every game except random ones,
    /// oldest first. Same order as <c>playableGames</c> in the web game's library.js.
    /// </summary>
    public IReadOnlyList<SavedGame> PlayableGames => _games
        .Where(g => g.Origin != GameOrigin.Random)
        .OrderBy(g => g.CreatedAt)
        .ThenBy(g => g.Name, StringComparer.Ordinal)
        .ToList();

    /// <summary>
    /// The game to play after <paramref name="current"/>: the next one (going round) this player has not played,
    /// else the next one they have not solved. Never <paramref name="current"/> itself; null when there is none.
    /// </summary>
    public SavedGame? NextToPlay(SavedGame? current, string player)
    {
        var games = PlayableGames.ToList();
        int start = games.IndexOf(current!) + 1; // 0 when current is null or a random game
        var round = games.Skip(start).Concat(games.Take(start)).Where(g => g != current).ToList();
        return round.FirstOrDefault(g => !g.HasPlayed(player)) ?? round.FirstOrDefault(g => !g.HasSolved(player));
    }

    /// <summary>
    /// A random game this player has not played, else one they have not solved; never <paramref name="except"/>.
    /// Null when there is none.
    /// </summary>
    public SavedGame? RandomToPlay(string player, Random random, SavedGame? except = null)
    {
        var games = PlayableGames.Where(g => g != except).ToList();
        var pool = games.Where(g => !g.HasPlayed(player)).ToList();
        if (pool.Count == 0)
        {
            pool = games.Where(g => !g.HasSolved(player)).ToList();
        }
        return pool.Count == 0 ? null : pool[random.Next(pool.Count)];
    }

    /// <summary>
    /// Overall ranking: players ordered by how many games they lead (first place on a game's leaderboard),
    /// then by how many different games they have solved.
    /// </summary>
    public IReadOnlyList<PlayerStanding> Standings()
    {
        var names = _games.SelectMany(g => g.Plays).Select(p => p.Player)
            .Where(p => !string.IsNullOrWhiteSpace(p))
            .Distinct(StringComparer.OrdinalIgnoreCase);
        return names
            .Select(name => new PlayerStanding(
                name,
                FirstPlaces: _games.Count(g => g.Leaderboard.FirstOrDefault() is { } top
                                              && string.Equals(top.Player, name, StringComparison.OrdinalIgnoreCase)),
                GamesSolved: _games.Count(g => g.BestFor(name) is not null),
                Plays: _games.Sum(g => g.Plays.Count(p => string.Equals(p.Player, name, StringComparison.OrdinalIgnoreCase)))))
            .OrderByDescending(s => s.FirstPlaces)
            .ThenByDescending(s => s.GamesSolved)
            .ThenBy(s => s.Plays)
            .ThenBy(s => s.Player, StringComparer.CurrentCultureIgnoreCase)
            .ToList();
    }

    // ----- online -----

    /// <summary>
    /// Merges a full download from the online service: new games are added (origin Online), every play from the
    /// server becomes a play here (this computer's own plays are recognised and not added twice), and plays and
    /// games that were deleted on the server are removed again. Games made or played here are never removed.
    /// </summary>
    public OnlineMergeResult MergeOnline(IReadOnlyList<Online.SyncGame> serverGames)
    {
        int gamesAdded = 0, gamesRemoved = 0, playsAdded = 0, playsRemoved = 0;
        var onServer = new HashSet<string>(StringComparer.Ordinal);

        foreach (var remote in serverGames)
        {
            if (!Layout.TryParse(remote.Code, out var layout))
            {
                continue;
            }
            onServer.Add(layout.Code);
            var game = FindByLayout(layout);
            string remoteName = string.IsNullOrWhiteSpace(remote.Name) ? "Online game" : remote.Name.Trim();
            if (remoteName.Length > 60) remoteName = remoteName[..60];
            if (game is null)
            {
                game = new SavedGame
                {
                    Name = UniqueName(remoteName),
                    Code = layout.Code,
                    Origin = GameOrigin.Online,
                    CreatedAt = remote.CreatedAt,
                    Author = remote.CreatedBy?.Name ?? "",
                };
                _games.Add(game);
                gamesAdded++;
            }
            else if (game.Origin == GameOrigin.Online)
            {
                // Someone else's game: follow renames on the server.
                if (game.Name != remoteName && !NameExists(remoteName, game)) game.Name = remoteName;
                game.Author = remote.CreatedBy?.Name ?? game.Author;
            }

            var serverIds = remote.Scores.Select(s => s.Id).ToHashSet();
            playsRemoved += game.Plays.RemoveAll(p => p.FromOnline && p.OnlineId is { } id && !serverIds.Contains(id));

            foreach (var score in remote.Scores)
            {
                if (game.Plays.FirstOrDefault(p => p.OnlineId == score.Id) is { } known)
                {
                    if (known.FromOnline && score.PlayerName is { } name) known.Player = name; // the player was renamed
                    continue;
                }
                if (FindOwnPlay(game, score) is { } own)
                {
                    own.OnlineId = score.Id;
                    continue;
                }
                if (!Enum.TryParse<GameOutcome>(score.Outcome, out var outcome))
                {
                    continue;
                }
                game.Plays.Add(new PlayRecord
                {
                    FromOnline = true,
                    OnlineId = score.Id,
                    ScoreId = score.ScoreId,
                    Player = score.PlayerName ?? "",
                    Outcome = outcome,
                    Score = score.Score,
                    Duration = TimeSpan.FromMilliseconds(score.GameTimeMs),
                    TimeLimit = score.TimeLimitSeconds is { } s ? TimeSpan.FromSeconds(s) : null,
                    RaysFired = score.RaysFired,
                    PlayedAt = (score.PlayedAt ?? score.AddedAt).ToLocalTime(),
                });
                playsAdded++;
            }
        }

        foreach (var game in _games)
        {
            game.OnServer = onServer.Contains(game.Code);
        }

        // Someone else's games that are gone from the server (and were never played here) go too.
        foreach (var game in _games.Where(g => g.Origin == GameOrigin.Online && !onServer.Contains(g.Code)).ToList())
        {
            playsRemoved += game.Plays.RemoveAll(p => p.FromOnline);
            if (game.Plays.Count == 0)
            {
                _games.Remove(game);
                gamesRemoved++;
            }
        }
        return new OnlineMergeResult(gamesAdded, gamesRemoved, playsAdded, playsRemoved, onServer.Count);
    }

    /// <summary>A play made on this computer that the server reports back (by its ID, or for plays from before IDs existed, by its details).</summary>
    private static PlayRecord? FindOwnPlay(SavedGame game, Online.ScoreInfo score) =>
        game.Plays.FirstOrDefault(p => !p.FromOnline && p.OnlineId is null && p.ScoreId is { } id && id == score.ScoreId)
        ?? game.Plays.FirstOrDefault(p => !p.FromOnline && p.OnlineId is null && p.ScoreId is null
                                          && string.Equals(p.Player, score.PlayerName, StringComparison.OrdinalIgnoreCase)
                                          && p.Score == score.Score && p.Outcome.ToString() == score.Outcome
                                          && Math.Abs(p.Duration.TotalMilliseconds - score.GameTimeMs) < 1000);

    // ----- players -----

    public const int MaxPlayerNameLength = 40;

    public IReadOnlyList<string> Players => Settings.Players;

    public string CurrentPlayer => Settings.PlayerName;

    private bool PlayerExists(string name, string? except = null) =>
        Settings.Players.Any(p => !string.Equals(p, except, StringComparison.Ordinal)
                                  && string.Equals(p, name.Trim(), StringComparison.OrdinalIgnoreCase));

    /// <summary>Returns an error message for an invalid player name, or null when it can be used.</summary>
    public string? ValidatePlayerName(string? name, string? except = null)
    {
        if (string.IsNullOrWhiteSpace(name)) return "Enter a name.";
        if (name.Trim().Length > MaxPlayerNameLength) return $"Use at most {MaxPlayerNameLength} characters.";
        if (PlayerExists(name, except)) return $"There is already a player called \"{name.Trim()}\".";
        return null;
    }

    /// <summary>Adds a player and makes them the current player.</summary>
    public string AddPlayer(string name)
    {
        if (ValidatePlayerName(name) is { } error) throw new LibraryException(error);
        name = name.Trim();
        Settings.Players.Add(name);
        Settings.PlayerIds[name] = Guid.NewGuid();
        Settings.PlayerName = name;
        return name;
    }

    /// <summary>A player's GUID for the online service (created if missing).</summary>
    public Guid PlayerId(string name)
    {
        if (!Settings.PlayerIds.TryGetValue(name, out var id))
        {
            id = Guid.NewGuid();
            Settings.PlayerIds[name] = id;
        }
        return id;
    }

    /// <summary>The account a local player is signed in with, or null (then their plays are not shared).</summary>
    public PlayerAccount? AccountFor(string? player) =>
        player is not null && Settings.Online.Accounts.TryGetValue(player, out var account) ? account : null;

    /// <summary>The local player signed in as this user, or null.</summary>
    public string? PlayerFor(Guid userId) =>
        Settings.Online.Accounts.FirstOrDefault(a => a.Value.UserId == userId).Key;

    /// <summary>The name of the local player with this GUID, or null.</summary>
    public string? PlayerName(Guid id) =>
        Settings.PlayerIds.FirstOrDefault(p => p.Value == id && Settings.Players.Contains(p.Key, StringComparer.OrdinalIgnoreCase)).Key;

    public void SelectPlayer(string name)
    {
        string? player = Settings.Players.FirstOrDefault(p => string.Equals(p, name, StringComparison.OrdinalIgnoreCase));
        Settings.PlayerName = player ?? throw new LibraryException($"There is no player called \"{name}\".");
    }

    /// <summary>Renames a player. Their recorded plays and the games they made move to the new name.</summary>
    public void RenamePlayer(string oldName, string newName)
    {
        int index = Settings.Players.IndexOf(oldName);
        if (index < 0) throw new LibraryException($"There is no player called \"{oldName}\".");
        if (ValidatePlayerName(newName, oldName) is { } error) throw new LibraryException(error);
        newName = newName.Trim();
        Settings.Players[index] = newName;
        Guid id = PlayerId(oldName); // the player keeps their online ID
        Settings.PlayerIds.Remove(oldName);
        Settings.PlayerIds[newName] = id;
        if (Settings.Online.Accounts.Remove(oldName, out var account))
        {
            Settings.Online.Accounts[newName] = account; // still signed in
        }
        if (Settings.PlayerName == oldName) Settings.PlayerName = newName;
        foreach (var game in _games)
        {
            if (game.Author == oldName) game.Author = newName;
            foreach (var play in game.Plays.Where(p => p.Player == oldName))
            {
                play.Player = newName;
            }
        }
    }

    /// <summary>Removes a player from the list. Their recorded plays stay in the history.</summary>
    public void RemovePlayer(string name)
    {
        if (Settings.Players.Count <= 1) throw new LibraryException("There must be at least one player.");
        if (!Settings.Players.Remove(name)) throw new LibraryException($"There is no player called \"{name}\".");
        Settings.PlayerIds.Remove(name);
        Settings.Online.Accounts.Remove(name);
        if (Settings.PlayerName == name) Settings.PlayerName = Settings.Players[0];
    }

    /// <summary>
    /// Makes sure there is a player list containing the current player. Libraries from before players existed
    /// get everyone who has recorded a play (e.g. names from the 2012 version).
    /// </summary>
    private void NormalizePlayers()
    {
        var players = Settings.Players ?? new();
        if (players.Count == 0)
        {
            players.Add(Settings.PlayerName ?? "");
            players.AddRange(_games.SelectMany(g => g.Plays).Select(p => p.Player));
        }
        else
        {
            players.Add(Settings.PlayerName ?? ""); // the current player is always on the list (duplicates are dropped below)
        }
        var clean = new List<string>();
        foreach (string raw in players)
        {
            string name = (raw ?? "").Trim();
            if (name.Length is > 0 and <= MaxPlayerNameLength && !clean.Contains(name, StringComparer.OrdinalIgnoreCase))
            {
                clean.Add(name);
            }
        }
        if (clean.Count == 0) clean.Add(string.IsNullOrWhiteSpace(Environment.UserName) ? "Player 1" : Environment.UserName);
        Settings.Players = clean;
        Settings.PlayerName = clean.FirstOrDefault(p => string.Equals(p, Settings.PlayerName?.Trim(), StringComparison.OrdinalIgnoreCase))
                              ?? clean[0];

        // Every player has a GUID (kept when renamed); names that are no longer players are dropped.
        var ids = new Dictionary<string, Guid>(StringComparer.OrdinalIgnoreCase);
        foreach (string player in clean)
        {
            ids[player] = Settings.PlayerIds?.TryGetValue(player, out var id) == true && id != Guid.Empty ? id : Guid.NewGuid();
        }
        Settings.PlayerIds = ids;
        Settings.Online ??= new OnlineSettings();
        string server = OnlineSettings.Normalize(Settings.Online.ServerUrl ?? "");
        Settings.Online.ServerUrl = server.Length == 0 || OnlineSettings.OldDefaultServers.Contains(server, StringComparer.OrdinalIgnoreCase)
            ? OnlineSettings.DefaultServer
            : server;
        // Sign-ins (JSON loses the case-insensitive comparer) for players that still exist.
        var accounts = new Dictionary<string, PlayerAccount>(StringComparer.OrdinalIgnoreCase);
        foreach (var (player, account) in Settings.Online.Accounts ?? new())
        {
            if (account is not null && clean.Contains(player, StringComparer.OrdinalIgnoreCase) && account.ProtectedToken.Length > 0)
            {
                accounts[player] = account;
            }
        }
        Settings.Online.Accounts = accounts;
    }

    private SavedGame Add(string name, Layout layout, GameOrigin origin)
    {
        if (ValidateName(name) is { } nameError) throw new LibraryException(nameError);
        if (ValidateLayout(layout) is { } layoutError) throw new LibraryException(layoutError);
        var game = new SavedGame
        {
            Name = name.Trim(),
            Code = layout.Code,
            Origin = origin,
            CreatedAt = _time.GetLocalNow(),
            Author = Settings.PlayerName,
        };
        _games.Add(game);
        return game;
    }

}

/// <summary>The on-disk shape of library.json.</summary>
internal sealed class LibraryFile
{
    public int Version { get; set; } = 1;

    public AppSettings? Settings { get; set; }

    public List<SavedGame>? Games { get; set; }
}

[JsonSourceGenerationOptions(WriteIndented = true, UseStringEnumConverter = true)]
[JsonSerializable(typeof(LibraryFile))]
internal sealed partial class LibraryJsonContext : JsonSerializerContext;
