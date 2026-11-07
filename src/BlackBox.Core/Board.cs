namespace BlackBox.Core;

/// <summary>Board constants. The box is 8x8; cells use 0-based (Col, Row) with (0,0) top-left.</summary>
public static class Board
{
    public const int Size = 8;
    public const int PortCount = Size * 4;

    public static bool Contains(Cell cell) => cell.Col is >= 0 and < Size && cell.Row is >= 0 and < Size;

    public static IEnumerable<Cell> AllCells()
    {
        for (int row = 0; row < Size; row++)
        {
            for (int col = 0; col < Size; col++)
            {
                yield return new Cell(col, row);
            }
        }
    }
}

public readonly record struct Cell(int Col, int Row)
{
    public Cell Step(Direction direction) => direction switch
    {
        Direction.Up => new(Col, Row - 1),
        Direction.Right => new(Col + 1, Row),
        Direction.Down => new(Col, Row + 1),
        Direction.Left => new(Col - 1, Row),
        _ => throw new ArgumentOutOfRangeException(nameof(direction)),
    };

    /// <summary>Chess-like name, e.g. "A1" for the top-left cell.</summary>
    public override string ToString() => $"{(char)('A' + Col)}{Row + 1}";
}

public enum Direction
{
    Up,
    Right,
    Down,
    Left,
}

public static class DirectionExtensions
{
    public static Direction TurnLeft(this Direction d) => (Direction)(((int)d + 3) % 4);

    public static Direction TurnRight(this Direction d) => (Direction)(((int)d + 1) % 4);

    public static Direction Reverse(this Direction d) => (Direction)(((int)d + 2) % 4);
}

public enum Side
{
    Left,
    Bottom,
    Right,
    Top,
}

/// <summary>
/// One of the 32 numbered entry points around the box, numbered counter-clockwise like the original game:
/// left 1-8 (top to bottom), bottom 9-16 (left to right), right 17-24 (bottom to top), top 25-32 (right to left).
/// </summary>
public readonly record struct Port
{
    public Port(int number)
    {
        ArgumentOutOfRangeException.ThrowIfLessThan(number, 1);
        ArgumentOutOfRangeException.ThrowIfGreaterThan(number, Board.PortCount);
        Number = number;
    }

    public int Number { get; }

    public Side Side => (Side)((Number - 1) / Board.Size);

    private int Offset => (Number - 1) % Board.Size;

    /// <summary>The board cell directly inside this port.</summary>
    public Cell EdgeCell => Side switch
    {
        Side.Left => new(0, Offset),
        Side.Bottom => new(Offset, Board.Size - 1),
        Side.Right => new(Board.Size - 1, Board.Size - 1 - Offset),
        _ => new(Board.Size - 1 - Offset, 0),
    };

    /// <summary>Direction a ray travels when fired from this port.</summary>
    public Direction Inward => Side switch
    {
        Side.Left => Direction.Right,
        Side.Bottom => Direction.Up,
        Side.Right => Direction.Left,
        _ => Direction.Down,
    };

    /// <summary>The position just outside the box where this port sits (one step outside <see cref="EdgeCell"/>).</summary>
    public Cell Outside => EdgeCell.Step(Inward.Reverse());

    public static IEnumerable<Port> All => Enumerable.Range(1, Board.PortCount).Select(n => new Port(n));

    /// <summary>Finds the port at a position just outside the box.</summary>
    public static Port FromOutside(Cell outside)
    {
        const int last = Board.Size - 1;
        if (outside.Col == -1 && outside.Row is >= 0 and <= last) return new Port(1 + outside.Row);
        if (outside.Row == Board.Size && outside.Col is >= 0 and <= last) return new Port(9 + outside.Col);
        if (outside.Col == Board.Size && outside.Row is >= 0 and <= last) return new Port(17 + (last - outside.Row));
        if (outside.Row == -1 && outside.Col is >= 0 and <= last) return new Port(25 + (last - outside.Col));
        throw new ArgumentOutOfRangeException(nameof(outside), outside, "Not a port position.");
    }

    public override string ToString() => Number.ToString();
}
