using System.Diagnostics.CodeAnalysis;

namespace BlackBox.Core.Audio;

/// <summary>Moments in the game that can make a sound.</summary>
public enum SoundEffect
{
    /// <summary>A ray hit an atom.</summary>
    Hit,
    /// <summary>A ray came back out where it entered.</summary>
    Reflection,
    /// <summary>A ray came out somewhere else.</summary>
    Detour,
    PlaceAtom,
    RemoveAtom,
    /// <summary>Clock tick in the last seconds of a timed game.</summary>
    Tick,
    Solved,
    Failed,
    TimeUp,
    /// <summary>A reward badge was unlocked.</summary>
    Achievement,
}

/// <summary>Sounds that come with the game. All except <see cref="ArrowImpact"/> are synthesized.</summary>
public enum BuiltInSound
{
    ArrowImpact,
    Explosion,
    PingPong,
    Laser,
    BlipUp,
    BlipDown,
    Tick,
    Chime,
    WahWah,
    Buzzer,
    Sparkle,
}

public enum SoundSourceKind
{
    BuiltIn,
    /// <summary>A sound file the player chose, stored in the app's sound folder.</summary>
    File,
    None,
}

/// <summary>Where an effect's sound comes from. Stored in settings as "builtin:Name", "file:name.mp3" or "none".</summary>
public readonly record struct SoundSource(SoundSourceKind Kind, BuiltInSound BuiltIn = default, string? FileName = null)
{
    public static SoundSource Silent => new(SoundSourceKind.None);

    public static SoundSource Of(BuiltInSound sound) => new(SoundSourceKind.BuiltIn, sound);

    public static SoundSource OfFile(string fileName) => new(SoundSourceKind.File, FileName: fileName);

    public override string ToString() => Kind switch
    {
        SoundSourceKind.BuiltIn => $"builtin:{BuiltIn}",
        SoundSourceKind.File => $"file:{FileName}",
        _ => "none",
    };

    public static bool TryParse(string? text, [NotNullWhen(true)] out SoundSource? source)
    {
        source = null;
        if (string.IsNullOrWhiteSpace(text)) return false;
        if (text == "none")
        {
            source = Silent;
            return true;
        }
        if (text.StartsWith("builtin:", StringComparison.Ordinal) &&
            Enum.TryParse<BuiltInSound>(text["builtin:".Length..], out var builtIn) && Enum.IsDefined(builtIn))
        {
            source = Of(builtIn);
            return true;
        }
        if (text.StartsWith("file:", StringComparison.Ordinal))
        {
            string name = text["file:".Length..];
            // Only a plain file name inside the sound folder is allowed, never a path.
            if (name.Length > 0 && name == Path.GetFileName(name) && name.IndexOfAny(Path.GetInvalidFileNameChars()) < 0)
            {
                source = OfFile(name);
                return true;
            }
        }
        return false;
    }
}

public static class SoundCatalog
{
    /// <summary>File extensions that can be used as custom sounds.</summary>
    public static IReadOnlyList<string> SupportedExtensions { get; } = [".mp3", ".wav", ".wma", ".m4a", ".aac"];

    public const long MaxCustomFileBytes = 10 * 1024 * 1024;

    public static BuiltInSound DefaultFor(SoundEffect effect) => effect switch
    {
        SoundEffect.Hit => BuiltInSound.ArrowImpact,
        SoundEffect.Reflection => BuiltInSound.PingPong,
        SoundEffect.Detour => BuiltInSound.Laser,
        SoundEffect.PlaceAtom => BuiltInSound.BlipUp,
        SoundEffect.RemoveAtom => BuiltInSound.BlipDown,
        SoundEffect.Tick => BuiltInSound.Tick,
        SoundEffect.Solved => BuiltInSound.Chime,
        SoundEffect.Failed => BuiltInSound.WahWah,
        SoundEffect.TimeUp => BuiltInSound.Buzzer,
        SoundEffect.Achievement => BuiltInSound.Sparkle,
        _ => throw new ArgumentOutOfRangeException(nameof(effect)),
    };

    public static string Name(BuiltInSound sound) => sound switch
    {
        BuiltInSound.ArrowImpact => "Arrow impact",
        BuiltInSound.Explosion => "Explosion",
        BuiltInSound.PingPong => "Ping-pong ball",
        BuiltInSound.Laser => "Laser",
        BuiltInSound.BlipUp => "Blip up",
        BuiltInSound.BlipDown => "Blip down",
        BuiltInSound.Tick => "Clock tick",
        BuiltInSound.Chime => "Victory chime",
        BuiltInSound.WahWah => "Sad trombone",
        BuiltInSound.Buzzer => "Buzzer",
        BuiltInSound.Sparkle => "Sparkle",
        _ => sound.ToString(),
    };

    public static string Title(SoundEffect effect) => effect switch
    {
        SoundEffect.Hit => "Hit",
        SoundEffect.Reflection => "Reflection",
        SoundEffect.Detour => "Detour",
        SoundEffect.PlaceAtom => "Place a guess",
        SoundEffect.RemoveAtom => "Remove a guess",
        SoundEffect.Tick => "Countdown tick",
        SoundEffect.Solved => "Solved",
        SoundEffect.Failed => "Wrong atoms",
        SoundEffect.TimeUp => "Time's up",
        SoundEffect.Achievement => "Reward",
        _ => effect.ToString(),
    };

    public static string Description(SoundEffect effect) => effect switch
    {
        SoundEffect.Hit => "A ray runs into an atom",
        SoundEffect.Reflection => "A ray comes back where it entered",
        SoundEffect.Detour => "A ray comes out at another port",
        SoundEffect.PlaceAtom => "You mark a cell as an atom",
        SoundEffect.RemoveAtom => "You remove a mark",
        SoundEffect.Tick => "Each of the last 10 seconds in a timed game",
        SoundEffect.Solved => "You found all the atoms",
        SoundEffect.Failed => "You checked with wrong guesses",
        SoundEffect.TimeUp => "The time limit ran out",
        SoundEffect.Achievement => "You unlock a reward badge",
        _ => "",
    };

    public static bool IsSupportedFile(string path) =>
        SupportedExtensions.Contains(Path.GetExtension(path).ToLowerInvariant());
}
