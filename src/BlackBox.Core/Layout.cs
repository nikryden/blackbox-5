using System.Diagnostics.CodeAnalysis;
using System.Numerics;
using System.Text;

namespace BlackBox.Core;

/// <summary>
/// An immutable set of hidden atoms. Two layouts with the same atoms are equal, and every layout has a
/// short shareable <see cref="Code"/> (e.g. "K3M9-7TQ2-ZX4PA") that identifies it.
/// </summary>
public sealed class Layout : IEquatable<Layout>
{
    public const int MinAtoms = 1;
    public const int MaxAtoms = 12;

    // Codes are scrambled with a reversible mix so similar layouts get very different codes
    // and the atom positions are not obvious from looking at a code.
    private const ulong MixA = 0x9E3779B97F4A7C15UL;
    private const ulong MixB = 0xBF58476D1CE4E5B9UL;
    private static readonly ulong InvA = ModInverse(MixA);
    private static readonly ulong InvB = ModInverse(MixB);
    private const string Alphabet = "0123456789ABCDEFGHJKMNPQRSTVWXYZ"; // Crockford base32
    private const int CodeLength = 13;

    private readonly ulong _mask;

    private Layout(ulong mask)
    {
        _mask = mask;
        Atoms = Board.AllCells().Where(c => (mask & Bit(c)) != 0).ToArray();
    }

    /// <summary>Atoms ordered by row, then column.</summary>
    public IReadOnlyList<Cell> Atoms { get; }

    public int Count => Atoms.Count;

    public static Layout Empty { get; } = new(0);

    public bool Contains(Cell cell) => Board.Contains(cell) && (_mask & Bit(cell)) != 0;

    public Layout Toggle(Cell cell) =>
        Board.Contains(cell) ? new Layout(_mask ^ Bit(cell)) : throw new ArgumentOutOfRangeException(nameof(cell));

    public static Layout From(IEnumerable<Cell> atoms)
    {
        ulong mask = 0;
        foreach (Cell cell in atoms)
        {
            if (!Board.Contains(cell))
            {
                throw new ArgumentOutOfRangeException(nameof(atoms), cell, "Atom is outside the board.");
            }
            mask |= Bit(cell);
        }
        return new Layout(mask);
    }

    public static Layout Random(int atomCount, Random? random = null)
    {
        ArgumentOutOfRangeException.ThrowIfLessThan(atomCount, MinAtoms);
        ArgumentOutOfRangeException.ThrowIfGreaterThan(atomCount, MaxAtoms);
        random ??= System.Random.Shared;
        ulong mask = 0;
        while (BitOperations.PopCount(mask) < atomCount)
        {
            mask |= 1UL << random.Next(Board.Size * Board.Size);
        }
        return new Layout(mask);
    }

    /// <summary>13-character code without separators, used for storage.</summary>
    public string Code
    {
        get
        {
            ulong value = Mix(_mask);
            Span<char> chars = stackalloc char[CodeLength];
            for (int i = CodeLength - 1; i >= 0; i--)
            {
                chars[i] = Alphabet[(int)(value & 31)];
                value >>= 5;
            }
            return new string(chars);
        }
    }

    /// <summary>Code grouped for reading, e.g. "K3M9-7TQ2-ZX4PA".</summary>
    public string DisplayCode => FormatCode(Code);

    public static string FormatCode(string code) =>
        code.Length == CodeLength ? $"{code[..4]}-{code[4..8]}-{code[8..]}" : code;

    /// <summary>Parses a code, ignoring case, spaces and dashes (and accepting O/I/L for 0/1/1).</summary>
    public static bool TryParse(string? code, [NotNullWhen(true)] out Layout? layout)
    {
        layout = null;
        if (string.IsNullOrWhiteSpace(code))
        {
            return false;
        }

        var clean = new StringBuilder();
        foreach (char raw in code)
        {
            char c = char.ToUpperInvariant(raw);
            if (c is '-' or ' ')
            {
                continue;
            }
            clean.Append(c switch { 'O' => '0', 'I' or 'L' => '1', _ => c });
        }
        if (clean.Length != CodeLength)
        {
            return false;
        }

        ulong value = 0;
        // The first character only carries the top 64 - 12*5 = 4 bits.
        int first = Alphabet.IndexOf(clean[0]);
        if (first is < 0 or > 15)
        {
            return false;
        }
        value = (ulong)first;
        for (int i = 1; i < CodeLength; i++)
        {
            int digit = Alphabet.IndexOf(clean[i]);
            if (digit < 0)
            {
                return false;
            }
            value = (value << 5) | (uint)digit;
        }

        var parsed = new Layout(Unmix(value));
        if (parsed.Count is < MinAtoms or > MaxAtoms)
        {
            return false;
        }
        layout = parsed;
        return true;
    }

    public static Layout Parse(string code) =>
        TryParse(code, out var layout) ? layout : throw new FormatException($"'{code}' is not a valid game code.");

    public bool Equals(Layout? other) => other is not null && other._mask == _mask;

    public override bool Equals(object? obj) => Equals(obj as Layout);

    public override int GetHashCode() => _mask.GetHashCode();

    public static bool operator ==(Layout? left, Layout? right) => left is null ? right is null : left.Equals(right);

    public static bool operator !=(Layout? left, Layout? right) => !(left == right);

    public override string ToString() => string.Join(" ", Atoms);

    private static ulong Mix(ulong v)
    {
        unchecked
        {
            v *= MixA;
            v = BitOperations.RotateLeft(v, 29);
            v *= MixB;
            return v ^ 0x5DEECE66DUL;
        }
    }

    private static ulong Unmix(ulong v)
    {
        unchecked
        {
            v ^= 0x5DEECE66DUL;
            v *= InvB;
            v = BitOperations.RotateRight(v, 29);
            return v * InvA;
        }
    }

    /// <summary>Inverse of an odd number modulo 2^64 (Newton's method).</summary>
    private static ulong ModInverse(ulong odd)
    {
        unchecked
        {
            ulong x = odd;
            for (int i = 0; i < 6; i++)
            {
                x *= 2 - odd * x;
            }
            return x;
        }
    }

    private static ulong Bit(Cell cell) => 1UL << (cell.Row * Board.Size + cell.Col);
}
