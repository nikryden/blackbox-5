using BlackBox.Core;

namespace BlackBox.Core.Tests;

public class RayTracerTests
{
    private static Layout Atoms(params (int Col, int Row)[] cells) => Layout.From(cells.Select(c => new Cell(c.Col, c.Row)));

    [Fact]
    public void Ray_with_nothing_in_the_way_goes_straight_through()
    {
        var result = RayTracer.Trace(Atoms((4, 4)), new Port(1));
        Assert.Equal(RayOutcome.Detour, result.Outcome);
        Assert.Equal(new Port(24), result.Exit); // left row 0 -> right row 0
        Assert.Equal(8, result.Path.Count);
    }

    [Fact]
    public void Atom_straight_ahead_is_a_hit()
    {
        var result = RayTracer.Trace(Atoms((3, 0)), new Port(1));
        Assert.Equal(RayOutcome.Hit, result.Outcome);
        Assert.Null(result.Exit);
    }

    [Fact]
    public void Atom_beside_the_entry_cell_reflects_at_the_edge()
    {
        var result = RayTracer.Trace(Atoms((0, 1)), new Port(1));
        Assert.Equal(RayOutcome.Reflection, result.Outcome);
        Assert.Empty(result.Path);
    }

    [Fact]
    public void Atom_at_the_edge_in_the_ray_line_is_a_hit_not_a_reflection()
    {
        var result = RayTracer.Trace(Atoms((0, 0)), new Port(1));
        Assert.Equal(RayOutcome.Hit, result.Outcome);
    }

    [Fact]
    public void Atom_diagonally_ahead_turns_the_ray_away()
    {
        // Ray along row 0 meets an atom at (3,1): it turns up before column 3 and leaves through the top.
        var result = RayTracer.Trace(Atoms((3, 1)), new Port(1));
        Assert.Equal(RayOutcome.Detour, result.Outcome);
        Assert.Equal(new Port(30), result.Exit); // top of column 2
    }

    [Fact]
    public void Atoms_diagonally_ahead_on_both_sides_send_the_ray_back()
    {
        var result = RayTracer.Trace(Atoms((3, 0), (3, 2)), new Port(2));
        Assert.Equal(RayOutcome.Reflection, result.Outcome);
        Assert.Equal(new Port(2), result.Exit);
    }

    [Fact]
    public void Ray_can_turn_twice()
    {
        // Row 3 going right: atom at (4,4) turns it up at column 3; atom at (2,0) then turns it right along row 1.
        var result = RayTracer.Trace(Atoms((4, 4), (2, 0)), new Port(4));
        Assert.Equal(RayOutcome.Detour, result.Outcome);
        Assert.Equal(new Port(23), result.Exit); // right side, row 1
    }

    [Fact]
    public void Detours_are_symmetric_for_random_layouts()
    {
        var random = new Random(42);
        for (int i = 0; i < 3000; i++)
        {
            var layout = Layout.Random(random.Next(1, 9), random);
            foreach (Port port in Port.All)
            {
                var forward = RayTracer.Trace(layout, port);
                if (forward.Outcome == RayOutcome.Detour)
                {
                    var back = RayTracer.Trace(layout, forward.Exit!.Value);
                    Assert.Equal(RayOutcome.Detour, back.Outcome);
                    Assert.Equal(port, back.Exit);
                }
            }
        }
    }
}
