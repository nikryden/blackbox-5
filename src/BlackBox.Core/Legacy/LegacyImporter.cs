using System.Security.Cryptography;
using System.Text;
using System.Xml.Linq;
using BlackBox.Core.Library;

namespace BlackBox.Core.Legacy;

/// <summary>
/// Imports saved games (ListOfGames.xml) and scores (Score.xml) from the 2012 version of BlackBox,
/// stored in %LOCALAPPDATA%\TimeOnline\BlackBox.
/// </summary>
public static class LegacyImporter
{
    public static string DefaultFolder => Path.Combine(
        Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "TimeOnline", "BlackBox");

    /// <summary>Imports into <paramref name="library"/> and returns the number of games added.</summary>
    public static int Import(GameLibrary library, string folder)
    {
        int before = library.Games.Count;

        string gamesFile = Path.Combine(folder, "ListOfGames.xml");
        if (File.Exists(gamesFile))
        {
            foreach (XElement info in SafeLoad(gamesFile).Descendants("Gameinfo"))
            {
                if (TryDecodeLayout((string?)info.Element("Id"), out var layout) && library.FindByLayout(layout) is null)
                {
                    string name = (string?)info.Element("Name") is { Length: > 0 } n ? n : "Old game";
                    library.AddLegacy(name, layout, File.GetLastWriteTime(gamesFile));
                }
            }
        }

        string scoresFile = Path.Combine(folder, "Score.xml");
        if (File.Exists(scoresFile))
        {
            foreach (XElement score in SafeLoad(scoresFile).Descendants("Score"))
            {
                if (!TryDecodeLayout((string?)score.Element("Gameid"), out var layout))
                {
                    continue;
                }
                DateTimeOffset playedAt = DateTime.TryParse((string?)score.Element("PlayDate"), out var date) ? date : File.GetLastWriteTime(scoresFile);
                var game = library.FindByLayout(layout) ?? library.AddLegacy("Old random game", layout, playedAt);
                game.Plays.Add(new PlayRecord
                {
                    PlayedAt = playedAt,
                    Player = (string?)score.Element("Name") ?? "",
                    Outcome = GameOutcome.Solved, // the old version only saved solved games
                    Score = int.TryParse((string?)score.Element("Points"), out int points) ? points : 0,
                    Duration = long.TryParse((string?)score.Element("Timetaken"), out long ticks) ? new TimeSpan(ticks) : TimeSpan.Zero,
                });
            }
        }

        return library.Games.Count - before;
    }

    /// <summary>Old ids are the encrypted string of 1-based "XY" pairs, e.g. "1534" = atoms at (1,5) and (3,4).</summary>
    internal static bool TryDecodeLayout(string? encrypted, out Layout layout)
    {
        layout = Layout.Empty;
        try
        {
            string digits = LegacyCrypto.Decrypt(encrypted ?? "");
            if (digits.Length == 0 || digits.Length % 2 != 0 || !digits.All(char.IsAsciiDigit))
            {
                return false;
            }
            var cells = Enumerable.Range(0, digits.Length / 2)
                .Select(i => new Cell(digits[2 * i] - '1', digits[2 * i + 1] - '1'))
                .ToList();
            if (!cells.All(Board.Contains))
            {
                return false;
            }
            layout = Layout.From(cells);
            return layout.Count is >= Layout.MinAtoms and <= Layout.MaxAtoms;
        }
        catch (Exception ex) when (ex is FormatException or CryptographicException)
        {
            return false;
        }
    }

    private static XDocument SafeLoad(string path)
    {
        try
        {
            return XDocument.Load(path);
        }
        catch (System.Xml.XmlException)
        {
            return new XDocument();
        }
    }
}

/// <summary>The fixed-key encryption the 2012 version used for game ids. Only needed to read old files.</summary>
internal static class LegacyCrypto
{
    private static Aes CreateAes()
    {
        var aes = Aes.Create();
        aes.Key = Rfc2898DeriveBytes.Pbkdf2("Timeonline123", Encoding.ASCII.GetBytes("BlackBox2012!"), 1000, HashAlgorithmName.SHA1, 32);
        aes.IV = Encoding.ASCII.GetBytes("@1B2c3D4e5F6g7H8");
        return aes;
    }

    public static string Encrypt(string plainText)
    {
        using var aes = CreateAes();
        return Convert.ToBase64String(aes.EncryptCbc(Encoding.UTF8.GetBytes(plainText), aes.IV));
    }

    public static string Decrypt(string cipherText)
    {
        if (cipherText.Length == 0) return "";
        using var aes = CreateAes();
        return Encoding.UTF8.GetString(aes.DecryptCbc(Convert.FromBase64String(cipherText), aes.IV));
    }
}
