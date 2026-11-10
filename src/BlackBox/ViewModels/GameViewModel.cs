using System.Windows.Threading;
using BlackBox.Core;
using BlackBox.Core.Audio;
using BlackBox.Core.Library;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;

namespace BlackBox.ViewModels;

/// <summary>Plays one game. When the game ends, the play is recorded in the library (random games are saved then).</summary>
public sealed partial class GameViewModel : PageViewModel
{
    private static readonly TimeSpan LowTimeWarning = TimeSpan.FromSeconds(30);
    private const int TickFromSeconds = 10;

    private readonly MainViewModel _main;
    private readonly GameSession _session;
    private readonly DispatcherTimer _timer;
    private SavedGame? _game;
    private int _lastTickSecond = -1;

    public GameViewModel(MainViewModel main, Layout layout, SavedGame? game, TimeSpan? timeLimit)
    {
        _main = main;
        _game = game;
        _session = new GameSession(layout, timeLimit, main.Time);
        Board = new BoardModel(Fire, ToggleGuess);

        Title = game?.Name ?? "Random game";
        Subtitle = game is null
            ? $"{Format.Atoms(layout.Count)} · {Format.TimeLimit(timeLimit)}"
            : $"{Format.Atoms(layout.Count)} · {Format.Origin(game.Origin)} · {Format.TimeLimit(timeLimit)}";
        Player = main.Library.CurrentPlayer;
        Leaderboard = [];
        BuildLeaderboard();
        NewAtomCount = Math.Clamp(layout.Count, AtomCounts[0], AtomCounts[^1]);
        NewTime = TimeOption.All.FirstOrDefault(t => t.Limit == timeLimit) ?? TimeOption.FromMinutes(main.Settings.TimeLimitMinutes);
        PreviousBest = DescribeBests(game);

        _timer = new DispatcherTimer(DispatcherPriority.Background) { Interval = TimeSpan.FromMilliseconds(200) };
        _timer.Tick += (_, _) => Tick();
        _timer.Start();
        Refresh();
    }

    public BoardModel Board { get; }

    public string Title { get; private set; }

    public string Subtitle { get; }

    public string? PreviousBest { get; }

    private PlayRecord? _latest;

    /// <summary>The game's 10 best plays. Updated when the game ends, marking the play that was just made.</summary>
    [ObservableProperty]
    [NotifyPropertyChangedFor(nameof(HasLeaderboard))]
    public partial IReadOnlyList<LeaderRow> Leaderboard { get; private set; }

    public bool HasLeaderboard => Leaderboard.Count > 0;

    /// <summary>The play just made, when it solved the game but didn't reach the top 10 (shown with its place).</summary>
    [ObservableProperty]
    public partial LeaderRow? OwnRank { get; private set; }

    /// <summary>Leaderboard sorted by time instead of points.</summary>
    public bool LeaderboardByTime
    {
        get => _main.Settings.LeaderboardOrder == LeaderboardOrder.Time;
        set
        {
            _main.Settings.LeaderboardOrder = value ? LeaderboardOrder.Time : LeaderboardOrder.Points;
            OnPropertyChanged();
            OnPropertyChanged(nameof(LeaderboardByPoints));
            BuildLeaderboard();
        }
    }

    public bool LeaderboardByPoints
    {
        get => !LeaderboardByTime;
        set => LeaderboardByTime = !value;
    }

    private void BuildLeaderboard()
    {
        OwnRank = null;
        if (_game is null)
        {
            Leaderboard = [];
            return;
        }
        var order = _main.Settings.LeaderboardOrder;
        Leaderboard = LeaderRow.For(_game, Player, order, _latest);
        if (_latest is { IsSolved: true } latest && !Leaderboard.Any(r => r.IsLatest))
        {
            int place = _game.TopPlays(order, int.MaxValue).ToList().IndexOf(latest) + 1;
            OwnRank = new LeaderRow(place, latest, isCurrentPlayer: true, isLatest: true, order);
        }
    }

    /// <summary>Who is playing; the play is recorded under this name.</summary>
    public string Player { get; }

    private string? DescribeBests(SavedGame? game)
    {
        if (game is null) return null;
        var mine = game.BestFor(Player);
        var record = game.Best;
        string? mineText = mine is null ? null : $"Your best: {mine.Score} points in {Format.Duration(mine.Duration)}";
        if (record is null || record == mine || string.Equals(record.Player, Player, StringComparison.OrdinalIgnoreCase))
        {
            return mineText;
        }
        string recordText = $"Record: {record.Score} points by {Fallback(record.Player)}";
        return mineText is null ? recordText : $"{mineText} · {recordText}";
    }

    private static string Fallback(string player) => string.IsNullOrWhiteSpace(player) ? "unknown" : player;

    public bool IsTimed => _session.TimeLimit is not null;

    public string ClockLabel => IsTimed ? "Time left" : "Time";

    public int AtomCount => _session.Layout.Count;

    [ObservableProperty]
    public partial int Score { get; private set; }

    [ObservableProperty]
    public partial int RaysFired { get; private set; }

    [ObservableProperty]
    public partial string GuessText { get; private set; } = "";

    [ObservableProperty]
    public partial string ClockText { get; private set; } = "";

    [ObservableProperty]
    public partial bool IsLowTime { get; private set; }

    [ObservableProperty]
    [NotifyPropertyChangedFor(nameof(IsPlaying))]
    [NotifyCanExecuteChangedFor(nameof(CheckCommand), nameof(GiveUpCommand))]
    public partial bool IsOver { get; private set; }

    public bool IsPlaying => !IsOver;

    // ----- result panel -----

    /// <summary>After a wrong check: how many atoms were wrong and what it cost (never which ones).</summary>
    [ObservableProperty]
    public partial string? CheckMessage { get; private set; }

    [ObservableProperty]
    public partial string ResultTitle { get; private set; } = "";

    [ObservableProperty]
    public partial string ResultMessage { get; private set; } = "";

    [ObservableProperty]
    public partial bool IsSolved { get; private set; }

    [ObservableProperty]
    public partial string ResultScore { get; private set; } = "";

    [ObservableProperty]
    public partial string ResultTime { get; private set; } = "";

    [ObservableProperty]
    public partial string? ResultBest { get; private set; }

    [ObservableProperty]
    public partial string? SavedAs { get; private set; }

    [ObservableProperty]
    public partial string? GameCode { get; private set; }

    public bool IsRandom => _game is null || _game.Origin == GameOrigin.Random;

    private bool HasStarted => _session.RaysFired > 0 || _session.Guesses.Count > 0;

    private void Fire(PortItem port)
    {
        if (_session.Fire(port.Port) is not { } ray)
        {
            Tick(); // may have timed out
            return;
        }
        _main.Sounds.Play(ray.Outcome switch
        {
            RayOutcome.Hit => SoundEffect.Hit,
            RayOutcome.Reflection => SoundEffect.Reflection,
            _ => SoundEffect.Detour,
        });
        Refresh();
    }

    private void ToggleGuess(CellItem cell)
    {
        if (_session.ToggleGuess(cell.Cell))
        {
            _main.Sounds.Play(_session.Guesses.Contains(cell.Cell) ? SoundEffect.PlaceAtom : SoundEffect.RemoveAtom);
            Refresh();
        }
        else
        {
            Tick();
        }
    }

    private void Tick()
    {
        if (!IsOver && _session.UpdateClock())
        {
            Finish(_session.Result!);
            return;
        }
        UpdateClock();
    }

    private void UpdateClock()
    {
        if (_session.Remaining is { } remaining)
        {
            int seconds = (int)Math.Ceiling(Math.Max(0, remaining.TotalSeconds));
            ClockText = Format.Duration(TimeSpan.FromSeconds(seconds));
            IsLowTime = !IsOver && remaining <= LowTimeWarning;
            if (!IsOver && seconds <= TickFromSeconds && seconds > 0 && seconds != _lastTickSecond)
            {
                _lastTickSecond = seconds;
                _main.Sounds.Play(SoundEffect.Tick);
            }
        }
        else
        {
            ClockText = Format.Duration(TimeSpan.FromSeconds(Math.Floor(_session.Elapsed.TotalSeconds)));
        }
    }

    private void Refresh()
    {
        Board.ShowMarkers(_session.Markers);
        bool full = _session.Guesses.Count >= AtomCount;
        foreach (var (cell, item) in Board.Cells)
        {
            bool guessed = _session.Guesses.Contains(cell);
            item.State = guessed ? CellState.Guess : CellState.Empty;
            item.IsEnabled = !IsOver && (guessed || !full);
        }
        foreach (var port in Board.Ports.Values)
        {
            port.IsEnabled = _session.CanFire(port.Port);
        }
        Score = _session.Score;
        RaysFired = _session.RaysFired;
        GuessText = $"{_session.Guesses.Count} / {AtomCount}";
        CheckCommand.NotifyCanExecuteChanged();
        UpdateClock();
    }

    private bool CanCheck() => _session.CanCheck;

    [RelayCommand(CanExecute = nameof(CanCheck))]
    private void Check()
    {
        var check = _session.Check();
        if (check.Result is { } result)
        {
            Finish(result);
            return;
        }
        _main.Sounds.Play(SoundEffect.Failed);
        CheckMessage = WrongCheckText(check);
        Refresh();
    }

    /// <summary>E.g. "2 atoms are in the wrong place: +10 points. Move them and check again."</summary>
    public static string WrongCheckText(CheckResult check) =>
        (check.WrongCount == 1 ? "1 atom is in the wrong place" : $"{check.WrongCount} atoms are in the wrong place")
        + $": +{check.Penalty} points. Move {(check.WrongCount == 1 ? "it" : "them")} and check again.";

    private bool CanGiveUp() => !IsOver;

    [RelayCommand(CanExecute = nameof(CanGiveUp))]
    private void GiveUp()
    {
        if (_main.Dialogs.Confirm("Give up", "Give up and reveal the atoms?"))
        {
            Finish(_session.GiveUp());
        }
    }

    private void Finish(GameResult result)
    {
        _timer.Stop();
        IsOver = true;
        CheckMessage = null;
        switch (result.Outcome)
        {
            case GameOutcome.Solved: _main.Sounds.Play(SoundEffect.Solved); break;
            case GameOutcome.TimedOut: _main.Sounds.Play(SoundEffect.TimeUp); break;
        }

        // Reveal the board.
        foreach (var (cell, item) in Board.Cells)
        {
            item.IsEnabled = false;
            item.State = result.Correct.Contains(cell) ? CellState.Correct
                : result.Wrong.Contains(cell) ? CellState.Wrong
                : result.Missed.Contains(cell) ? CellState.Missed
                : CellState.Empty;
        }
        foreach (var port in Board.Ports.Values)
        {
            port.IsEnabled = false;
        }

        // Save: random games join the library when finished; every play is recorded.
        _game ??= _main.Library.GetOrAddRandom(_session.Layout);
        PlayRecord? recordBefore = _game.Best;
        PlayRecord? mineBefore = _game.BestFor(Player);
        var play = PlayRecord.From(result, Player, _session.TimeLimit, _main.Time.GetLocalNow());
        _main.Library.RecordPlay(_game, play);
        _main.SaveLibrary();
        _main.Online?.ScoreFinished(_game, play, _session.FiredPorts, _session.Guesses.Select(c => c.ToString()),
            _session.WrongChecks.Select(check => check.Select(c => c.ToString()).ToList()).ToList());

        _latest = play;
        BuildLeaderboard();
        FindNextGame();

        static bool Beats(GameResult r, PlayRecord? before) => r.IsSolved && (before is null || r.Score < before.Score
            || (r.Score == before.Score && r.Duration < before.Duration));
        bool newRecord = Beats(result, recordBefore);
        bool newPersonalBest = Beats(result, mineBefore);

        IsSolved = result.IsSolved;
        ResultTitle = result.Outcome switch
        {
            GameOutcome.Solved => "Solved!",
            GameOutcome.TimedOut => "Time's up",
            _ => "Game over",
        };
        ResultMessage = result.Outcome switch
        {
            GameOutcome.Solved => $"You found all {Format.Atoms(AtomCount)} using {result.RaysFired} {(result.RaysFired == 1 ? "ray" : "rays")}."
                + (_session.PenaltyScore > 0 ? $" Wrong atoms at checks added {_session.PenaltyScore} points." : ""),
            GameOutcome.TimedOut => "The time limit ran out. " + RevealText,
            _ => RevealText,
        };
        ResultScore = $"{result.Score} points";
        ResultTime = Format.Duration(result.Duration);
        ResultBest = newRecord
            ? (recordBefore is null ? "First solve of this game!" : "New record for this game!")
            : newPersonalBest
                ? (mineBefore is null ? $"Your first solve, {Player}! Record: {recordBefore!.Score} points by {Fallback(recordBefore.Player)}"
                                      : $"New personal best! Record: {recordBefore!.Score} points by {Fallback(recordBefore.Player)}")
                : DescribeBests(_game);
        Title = _game.Name;
        OnPropertyChanged(nameof(Title));
        SavedAs = $"Saved in your library as \"{_game.Name}\"";
        GameCode = _game.DisplayCode;
        UpdateClock();
        RenameCommand.NotifyCanExecuteChanged();
    }

    private const string RevealText = "Green atoms were right, red crosses were wrong and amber atoms were not found (5 points each).";

    public bool SoundOn
    {
        get => _main.Settings.SoundEnabled;
        set
        {
            if (_main.Settings.SoundEnabled == value) return;
            _main.Settings.SoundEnabled = value;
            OnPropertyChanged();
            _main.SaveLibrary();
        }
    }

    [RelayCommand]
    private void ToggleSound() => SoundOn = !SoundOn;

    public bool HasMusic => _main.Sounds.MusicTrackCount > 0;

    public bool MusicOn
    {
        get => _main.Settings.MusicEnabled;
        set
        {
            if (_main.Settings.MusicEnabled == value) return;
            _main.Settings.MusicEnabled = value;
            _main.Sounds.UpdateMusic();
            OnPropertyChanged();
            NextTrackCommand.NotifyCanExecuteChanged();
            _main.SaveLibrary();
        }
    }

    [RelayCommand(CanExecute = nameof(MusicOn))]
    private void NextTrack() => _main.Sounds.NextTrack();

    [RelayCommand]
    private void PlayAgain() => _main.Play(_session.Layout, _game, _session.TimeLimit);

    // ----- next game from the library -----

    private SavedGame? _next;

    /// <summary>Name of the game "Play next game" starts, or null when there is none.</summary>
    [ObservableProperty]
    public partial string? NextGameName { get; private set; }

    /// <summary>Shown instead of "Play next game" when there is nothing left to play.</summary>
    [ObservableProperty]
    public partial string? NoNextGameText { get; private set; }

    /// <summary>After the play is recorded: the next library game this player has not played (or not solved).</summary>
    private void FindNextGame()
    {
        _next = _main.Library.NextToPlay(_game, Player);
        NextGameName = _next?.Name;
        NoNextGameText = _next is not null ? null
            : _main.Library.PlayableGames.Any(g => g != _game) ? "You have solved every game in your library."
            : "There are no other games in your library yet.";
    }

    public string PlayNextText => _main.IsGuest ? "🔒 Play next game ›" : "Play next game ›";

    [RelayCommand]
    private void PlayNext()
    {
        if (_next is not null && _main.RequireAccount("Play next game"))
        {
            _main.Play(_next.Layout, _next, _session.TimeLimit);
        }
    }

    [RelayCommand]
    private void CreateGame() => _main.ShowEditor();

    // ----- reward badges this play unlocked -----

    /// <summary>"Reward unlocked" banner title, or null when there is nothing to show.</summary>
    [ObservableProperty]
    public partial string? RewardTitle { get; private set; }

    /// <summary>One line per badge: title · rule.</summary>
    [ObservableProperty]
    public partial string? RewardText { get; private set; }

    public override void OnBadgesUnlocked(Services.BadgesUnlockedEventArgs e)
    {
        if (!string.Equals(e.Player, Player, StringComparison.OrdinalIgnoreCase))
        {
            return;
        }
        RewardTitle = e.Badges.Count == 1 ? "🏅 Reward unlocked" : $"🏅 {e.Badges.Count} rewards unlocked";
        RewardText = string.Join(Environment.NewLine, e.Badges.Select(b => $"{b.Title} · {b.Description}"));
    }

    [RelayCommand]
    private void OpenRewards() => _main.ShowRewards();

    // ----- next random game -----

    public static int[] AtomCounts { get; } = [3, 4, 5, 6, 7, 8];

    public IReadOnlyList<TimeOption> TimeOptions => TimeOption.All;

    /// <summary>Atoms for the next random game (starts at this game's count).</summary>
    [ObservableProperty]
    public partial int NewAtomCount { get; set; }

    [ObservableProperty]
    public partial TimeOption NewTime { get; set; }

    [RelayCommand]
    private void NewRandom()
    {
        _main.Settings.RandomAtomCount = NewAtomCount;
        _main.Settings.TimeLimitMinutes = NewTime.Minutes;
        _main.PlayRandom(NewAtomCount, NewTime.Limit);
    }

    [RelayCommand]
    private void OpenLibrary() => _main.ShowLibrary(_game);

    [RelayCommand]
    private void Menu() => _main.ShowHome();

    [RelayCommand]
    private void CopyCode()
    {
        if (GameCode is not null)
        {
            _main.Dialogs.CopyToClipboard(GameCode);
        }
    }

    private bool CanRename() => IsOver && _game is not null;

    [RelayCommand(CanExecute = nameof(CanRename))]
    private void Rename()
    {
        var game = _game!;
        string? name = _main.Dialogs.Prompt("Rename game", "New name for this game:", game.Name,
            text => _main.Library.ValidateName(text, game));
        if (name is null)
        {
            return;
        }
        _main.Library.Rename(game, name);
        _main.SaveLibrary();
        _main.Online?.GameRenamed(game);
        Title = game.Name;
        OnPropertyChanged(nameof(Title));
        SavedAs = $"Saved in your library as \"{game.Name}\"";
    }

    /// <summary>Leaving a started game counts as giving up, so it is recorded.</summary>
    public override bool TryLeave()
    {
        if (IsOver || !HasStarted)
        {
            return true;
        }
        if (!_main.Dialogs.Confirm("Leave game", "This game is still running. Leave and count it as given up?"))
        {
            return false;
        }
        Finish(_session.GiveUp());
        return true;
    }

    public override void OnLeft() => _timer.Stop();
}
