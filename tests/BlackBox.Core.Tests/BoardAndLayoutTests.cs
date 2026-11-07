using BlackBox.Core;

namespace BlackBox.Core.Tests;

public class BoardAndLayoutTests
{
    [Theory]
    [InlineData(1, 0, 0, Direction.Right)]   // left side, top
    [InlineData(8, 0, 7, Direction.Right)]   // left side, bottom
    [InlineData(9, 0, 7, Direction.Up)]      // bottom side, left
    [InlineData(16, 7, 7, Direction.Up)]     // bottom side, right
    [InlineData(17, 7, 7, Direction.Left)]   // right side, bottom
    [InlineData(24, 7, 0, Direction.Left)]   // right side, top
    [InlineData(25, 7, 0, Direction.Down)]   // top side, right
    [InlineData(32, 0, 0, Direction.Down)]   // top side, left
    public void Ports_are_numbered_like_the_original_game(int number, int col, int row, Direction inward)
    {
        var port = new Port(number);
        Assert.Equal(new Cell(col, row), port.EdgeCell);
        Assert.Equal(inward, port.Inward);
    }

    [Fact]
    public void Every_port_can_be_found_from_its_outside_position()
    {
        foreach (Port port in Port.All)
        {
            Assert.Equal(port, Port.FromOutside(port.Outside));
        }
    }

    [Theory]
    [InlineData(0)]
    [InlineData(33)]
    public void Invalid_port_numbers_throw(int number) =>
        Assert.Throws<ArgumentOutOfRangeException>(() => new Port(number));

    [Fact]
    public void Layout_codes_round_trip()
    {
        var random = new Random(1);
        for (int i = 0; i < 2000; i++)
        {
            var layout = Layout.Random(random.Next(Layout.MinAtoms, Layout.MaxAtoms + 1), random);
            Assert.Equal(13, layout.Code.Length);
            Assert.True(Layout.TryParse(layout.Code, out var parsed));
            Assert.Equal(layout, parsed);
            Assert.Equal(layout, Layout.Parse(layout.DisplayCode.ToLowerInvariant()));
        }
    }

    [Fact]
    public void Same_atoms_give_same_code_regardless_of_order()
    {
        var a = Layout.From([new Cell(1, 2), new Cell(5, 6), new Cell(7, 0)]);
        var b = Layout.From([new Cell(7, 0), new Cell(1, 2), new Cell(5, 6)]);
        Assert.Equal(a, b);
        Assert.Equal(a.Code, b.Code);
    }

    [Theory]
    [InlineData("")]
    [InlineData("hello")]
    [InlineData("ZZZZ-ZZZZ-ZZZZZ")]   // first character out of range
    [InlineData("0000-0000-0000U")]   // 'U' is not in the alphabet
    public void Invalid_codes_are_rejected(string code) => Assert.False(Layout.TryParse(code, out _));

    [Fact]
    public void Random_layout_has_requested_atom_count_and_can_use_every_cell()
    {
        var random = new Random(7);
        var seen = new HashSet<Cell>();
        for (int i = 0; i < 500; i++)
        {
            var layout = Layout.Random(5, random);
            Assert.Equal(5, layout.Count);
            seen.UnionWith(layout.Atoms);
        }
        Assert.Equal(64, seen.Count); // the 2012 version never used row/column 8
    }

    [Fact]
    public void Toggle_adds_and_removes_atoms()
    {
        var cell = new Cell(3, 4);
        var layout = Layout.Empty.Toggle(cell);
        Assert.True(layout.Contains(cell));
        Assert.False(layout.Toggle(cell).Contains(cell));
    }
}
