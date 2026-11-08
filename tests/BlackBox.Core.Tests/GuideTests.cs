using BlackBox.Core;

namespace BlackBox.Core.Tests;

public class GuideTests
{
    [Fact]
    public void Every_ray_step_shows_the_outcome_it_explains()
    {
        foreach (var step in Guide.Steps.Where(s => s.Kind == GuideStepKind.Ray))
        {
            var ray = RayTracer.Trace(step.Layout, new Port(step.TargetPort));
            Assert.True(step.Expected == ray.Outcome, $"{step.Title}: expected {step.Expected}, got {ray.Outcome}");
            Assert.Contains($"port {step.TargetPort}", step.Text);
        }
    }

    [Fact]
    public void Detour_steps_name_the_port_the_ray_comes_out_at()
    {
        var first = Guide.Steps[0];
        Assert.Equal(new Port(23), RayTracer.Trace(first.Layout, new Port(first.TargetPort)).Exit);
        Assert.Contains("port 23", first.Done);

        var deflection = Guide.Steps.Single(s => s.Title == "Deflection");
        Assert.Equal(new Port(30), RayTracer.Trace(deflection.Layout, new Port(deflection.TargetPort)).Exit);
        Assert.Contains("port 30", deflection.Done);
    }

    [Fact]
    public void Guide_has_a_puzzle_and_ends_with_the_summary()
    {
        Assert.Single(Guide.Steps, s => s.Kind == GuideStepKind.Puzzle && s.Layout.Count == 1);
        Assert.Equal(GuideStepKind.Finish, Guide.Steps[^1].Kind);
    }

    [Fact]
    public void Guide_steps_match_the_web_game()
    {
        // The web game keeps the same list in server/public/assets/js/core/guide.js.
        string js = File.ReadAllText(Path.Combine(RepoRoot(), "server", "public", "assets", "js", "core", "guide.js"));
        foreach (var step in Guide.Steps)
        {
            Assert.True(js.Contains($"title: '{step.Title}'") || js.Contains($"title: \"{step.Title}\""), $"{step.Title} is missing in guide.js");
            Assert.Contains(string.Join(", ", step.Layout.Atoms.Select(a => $"'{a}'")), js);
        }
    }

    private static string RepoRoot()
    {
        var dir = new DirectoryInfo(AppContext.BaseDirectory);
        while (dir is not null && !File.Exists(Path.Combine(dir.FullName, "BlackBox.slnx")))
        {
            dir = dir.Parent;
        }
        return dir?.FullName ?? throw new DirectoryNotFoundException("BlackBox.slnx not found.");
    }
}
