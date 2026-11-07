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

public sealed class EffectSound
{
    /// <summary>A <see cref="SoundSource"/> in text form.</summary>
    public string Source { get; set; } = "";

    public double Volume { get; set; } = 1.0;
}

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
        Settings.PlayerName = name;
        return name;
    }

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
