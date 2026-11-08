#:project ../../src/BlackBox.Core/BlackBox.Core.csproj
#:property PublishAot=false
// Writes server/private/tests/fixtures.json from the real game rules (BlackBox.Core), so the PHP port
// can be checked against them:  dotnet run server/dev/make-fixtures.cs
using System.Text;
using System.Text.Json;
using BlackBox.Core;

var random = new Random(2026);
var layouts = new List<object>();
for (int i = 0; i < 300; i++)
{
    var layout = Layout.Random(random.Next(Layout.MinAtoms, Layout.MaxAtoms + 1), random);
    var rays = Port.All.Select(p => RayTracer.Trace(layout, p)).Select(r => new
    {
        port = r.Entry.Number,
        outcome = r.Outcome.ToString(),
        exit = r.Exit?.Number,
    }).ToList();
    layouts.Add(new { code = layout.Code, atoms = layout.Atoms.Select(a => a.ToString()).ToList(), rays });
}

// Whole plays: fire random allowed ports, check wrong guesses a few times, then solve or give up;
// record what GameSession scores.
var plays = new List<object>();
for (int i = 0; i < 300; i++)
{
    var layout = Layout.Random(random.Next(1, 7), random);
    var session = new GameSession(layout);
    var fired = new List<int>();
    int shots = random.Next(0, 20);
    for (int s = 0; s < shots; s++)
    {
        var free = Port.All.Where(session.CanFire).ToList();
        if (free.Count == 0) break;
        var port = free[random.Next(free.Count)];
        session.Fire(port);
        fired.Add(port.Number);
    }
    var cells = Board.AllCells().ToList();
    void Place(IEnumerable<Cell> guess)
    {
        foreach (var g in session.Guesses.ToList()) session.ToggleGuess(g);
        foreach (var cell in guess) session.ToggleGuess(cell);
    }
    // Wrong checks: some atoms right, some random cells (only checked when at least one is wrong).
    int tries = random.Next(0, 4);
    for (int t = 0; t < tries; t++)
    {
        Place(layout.Atoms.Select(a => random.Next(2) == 0 ? a : cells[random.Next(cells.Count)]).Distinct().ToList());
        if (session.CanCheck && session.Guesses.Any(g => !layout.Contains(g))) session.Check();
    }
    // Finish: usually solve; otherwise give up with some guesses on the board.
    GameResult result;
    if (random.Next(3) != 0)
    {
        Place(layout.Atoms);
        result = session.Check().Result!;
    }
    else
    {
        Place(layout.Atoms.Where(_ => random.Next(2) == 0).ToList());
        result = session.GiveUp();
    }
    plays.Add(new
    {
        code = layout.Code,
        rays = fired,
        checks = session.WrongChecks.Select(c => c.Select(g => g.ToString()).ToList()).ToList(),
        guesses = session.Guesses.Select(g => g.ToString()).ToList(),
        outcome = result.Outcome.ToString(),
        score = result.Score,
    });
}

string path = Path.Combine(AppContext.GetData("EntryPointFileDirectoryPath") as string ?? ".", "..", "private", "tests", "fixtures.json");
Directory.CreateDirectory(Path.GetDirectoryName(path)!);
File.WriteAllText(path, JsonSerializer.Serialize(new { layouts, plays }), new UTF8Encoding(false));
Console.WriteLine($"Wrote {layouts.Count} layouts and {plays.Count} plays to {Path.GetFullPath(path)}");
