using BlackBox.Core;
using BlackBox.Core.Audio;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;

namespace BlackBox.ViewModels;

/// <summary>
/// The interactive how-to-play guide (<see cref="Guide.Steps"/>): small boards that show one rule each, a hidden atom
/// to find, and a summary. Nothing is saved or shared. The web game has the same page in views/guide.js.
/// </summary>
public sealed partial class GuideViewModel : PageViewModel
{
    private readonly MainViewModel _main;
    private GameSession _session = null!;

    public GuideViewModel(MainViewModel main, int step = 0)
    {
        _main = main;
        Board = new BoardModel(Fire, ToggleGuess);
        Dots = Guide.Steps.Select((s, i) => new GuideDot(i, s.Title, GoTo)).ToList();
        ShowStep(Math.Clamp(step, 0, Guide.Steps.Count - 1));
    }

    public BoardModel Board { get; }

    /// <summary>One dot per step; click to jump there.</summary>
    public IReadOnlyList<GuideDot> Dots { get; }

    [ObservableProperty]
    [NotifyPropertyChangedFor(nameof(Step), nameof(StepNumber), nameof(IsRayStep), nameof(IsPuzzle), nameof(IsPuzzlePlaying), nameof(IsFinish), nameof(IsLast))]
    [NotifyCanExecuteChangedFor(nameof(BackCommand), nameof(NextCommand))]
    public partial int Index { get; private set; }

    public GuideStep Step => Guide.Steps[Index];

    public string StepNumber => $"Step {Index + 1} of {Guide.Steps.Count}";

    public bool IsRayStep => Step.Kind == GuideStepKind.Ray;

    public bool IsPuzzle => Step.Kind == GuideStepKind.Puzzle;

    public bool IsFinish => Step.Kind == GuideStepKind.Finish;

    public bool IsLast => Index == Guide.Steps.Count - 1;

    /// <summary>Ray steps: the explanation once the target port was fired.</summary>
    [ObservableProperty]
    public partial string? DoneText { get; private set; }

    /// <summary>Ray steps: what the last ray did, when the player tries other ports.</summary>
    [ObservableProperty]
    public partial string? LastRay { get; private set; }

    [ObservableProperty]
    public partial int Score { get; private set; }

    [ObservableProperty]
    public partial string GuessText { get; private set; } = "";

    [ObservableProperty]
    [NotifyPropertyChangedFor(nameof(IsPuzzlePlaying))]
    public partial bool IsOver { get; private set; }

    public bool IsPuzzlePlaying => IsPuzzle && !IsOver;

    /// <summary>After a wrong check in the puzzle: what it cost. The atom is not shown.</summary>
    [ObservableProperty]
    public partial string? CheckMessage { get; private set; }

    [ObservableProperty]
    public partial string ResultTitle { get; private set; } = "";

    [ObservableProperty]
    public partial string ResultMessage { get; private set; } = "";

    [ObservableProperty]
    public partial bool IsSolved { get; private set; }

    private void ShowStep(int index)
    {
        Index = index;
        // The summary has no atoms; a session needs one, but its board is not playable.
        _session = new GameSession(Step.Layout.Count > 0 ? Step.Layout : Layout.From([new Cell(0, 0)]));
        DoneText = null;
        LastRay = null;
        IsOver = false;
        IsSolved = false;
        CheckMessage = null;
        ResultTitle = "";
        ResultMessage = "";
        Board.ShowPath([]);
        foreach (var dot in Dots)
        {
            dot.IsCurrent = dot.Index == index;
        }
        if (IsLast)
        {
            _main.Online?.GuideFinished(_main.Library.CurrentPlayer); // the "Learner" badge, when signed in
        }
        Refresh();
    }

    private void Refresh()
    {
        Board.ShowMarkers(_session.Markers);
        bool full = _session.Guesses.Count >= _session.Layout.Count;
        foreach (var (cell, item) in Board.Cells)
        {
            switch (Step.Kind)
            {
                case GuideStepKind.Ray:
                    item.State = Step.Layout.Contains(cell) ? CellState.Atom : CellState.Empty;
                    item.IsEnabled = false;
                    break;
                case GuideStepKind.Puzzle when !IsOver:
                    bool guessed = _session.Guesses.Contains(cell);
                    item.State = guessed ? CellState.Guess : CellState.Empty;
                    item.IsEnabled = guessed || !full;
                    break;
                case GuideStepKind.Finish:
                    item.State = CellState.Empty;
                    item.IsEnabled = false;
                    break;
            }
        }
        foreach (var port in Board.Ports.Values)
        {
            // Ray steps: only the port the step asks for, until it was fired; then any port.
            bool waiting = IsRayStep && DoneText is null;
            port.IsTarget = waiting && port.Number == Step.TargetPort;
            port.IsEnabled = !IsFinish && _session.CanFire(port.Port) && (!waiting || port.IsTarget);
        }
        Score = _session.Score;
        GuessText = $"{_session.Guesses.Count} / {_session.Layout.Count}";
        CheckCommand.NotifyCanExecuteChanged();
    }

    private void Fire(PortItem port)
    {
        if (_session.Fire(port.Port) is not { } ray)
        {
            return;
        }
        _main.Sounds.Play(ray.Outcome switch
        {
            RayOutcome.Hit => SoundEffect.Hit,
            RayOutcome.Reflection => SoundEffect.Reflection,
            _ => SoundEffect.Detour,
        });
        if (IsRayStep)
        {
            Board.ShowPath(ray.Path);
            if (DoneText is null && port.Number == Step.TargetPort)
            {
                DoneText = Step.Done;
            }
            else
            {
                LastRay = Describe(ray);
            }
        }
        Refresh();
    }

    /// <summary>What a ray did, e.g. "Port 7: detour, out at port 18."</summary>
    public static string Describe(RayResult ray) => ray.Outcome switch
    {
        RayOutcome.Hit => $"Port {ray.Entry.Number}: hit.",
        RayOutcome.Reflection => $"Port {ray.Entry.Number}: reflection.",
        _ => $"Port {ray.Entry.Number}: detour, out at port {ray.Exit!.Value.Number}.",
    };

    private void ToggleGuess(CellItem cell)
    {
        if (IsPuzzle && _session.ToggleGuess(cell.Cell))
        {
            _main.Sounds.Play(_session.Guesses.Contains(cell.Cell) ? SoundEffect.PlaceAtom : SoundEffect.RemoveAtom);
            Refresh();
        }
    }

    private bool CanCheck() => IsPuzzle && _session.CanCheck;

    [RelayCommand(CanExecute = nameof(CanCheck))]
    private void Check()
    {
        var check = _session.Check();
        if (check.Result is not { } result)
        {
            _main.Sounds.Play(SoundEffect.Failed);
            CheckMessage = $"Not quite: the atom is not there. That cost {check.Penalty} points. Fire more rays, move your guess and check again.";
            Refresh();
            return;
        }
        IsOver = true;
        IsSolved = true;
        CheckMessage = null;
        _main.Sounds.Play(SoundEffect.Solved);
        foreach (var (cell, item) in Board.Cells)
        {
            item.State = result.Correct.Contains(cell) ? CellState.Correct
                : result.Wrong.Contains(cell) ? CellState.Wrong
                : result.Missed.Contains(cell) ? CellState.Missed
                : CellState.Empty;
            item.IsEnabled = false;
        }
        foreach (var port in Board.Ports.Values)
        {
            port.IsEnabled = false;
        }
        string rays = result.RaysFired == 1 ? "1 ray" : $"{result.RaysFired} rays";
        ResultTitle = "Found it!";
        ResultMessage = $"You found the atom with {rays}: {result.Score} points. In a real game, fewer points is better.";
        CheckCommand.NotifyCanExecuteChanged();
    }

    /// <summary>Starts the step again (clears the rays, or a new try at the puzzle).</summary>
    [RelayCommand]
    private void Restart() => ShowStep(Index);

    private bool CanGoBack() => Index > 0;

    [RelayCommand(CanExecute = nameof(CanGoBack))]
    private void Back() => ShowStep(Index - 1);

    private bool CanGoNext() => !IsLast;

    [RelayCommand(CanExecute = nameof(CanGoNext))]
    private void Next() => ShowStep(Index + 1);

    private void GoTo(int index) => ShowStep(index);

    /// <summary>The first real game: 3 atoms and no time limit.</summary>
    [RelayCommand]
    private void PlayGame() => _main.PlayRandom(3, null);

    [RelayCommand]
    private void Menu() => _main.ShowHome();
}

/// <summary>A step in the guide's progress row.</summary>
public sealed partial class GuideDot(int index, string title, Action<int> goTo) : ObservableObject
{
    public int Index { get; } = index;

    public string Number => (Index + 1).ToString();

    public string Title { get; } = title;

    [ObservableProperty]
    public partial bool IsCurrent { get; set; }

    public IRelayCommand GoCommand { get; } = new RelayCommand(() => goTo(index));
}
