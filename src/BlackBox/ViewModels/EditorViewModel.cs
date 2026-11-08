using BlackBox.Core;
using BlackBox.Core.Audio;
using BlackBox.Core.Library;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;

namespace BlackBox.ViewModels;

/// <summary>Creates a new game or edits a saved one. Shows a live preview of what every ray would reveal.</summary>
public sealed partial class EditorViewModel : PageViewModel
{
    private readonly MainViewModel _main;
    private readonly SavedGame? _editing;
    private Layout _layout;

    public EditorViewModel(MainViewModel main, SavedGame? editing)
    {
        _main = main;
        _editing = editing;
        _layout = editing?.Layout ?? Layout.Empty;
        Name = editing?.Name ?? main.Library.UniqueName("My game");
        Board = new BoardModel(_ => { }, ToggleAtom);
        foreach (var port in Board.Ports.Values)
        {
            port.IsEnabled = false;
        }
        Refresh();
        IsDirty = false; // setting the initial name is not a change
    }

    public BoardModel Board { get; }

    public string Heading => _editing is null ? "Create a game" : $"Edit \"{_editing.Name}\"";

    public bool IsEditing => _editing is not null;

    public string? HistoryWarning => _editing is { PlayCount: > 0 } game
        ? $"This game has {game.PlayCount} recorded plays. Changing the atoms clears its history."
        : null;

    [ObservableProperty]
    [NotifyCanExecuteChangedFor(nameof(SaveCommand), nameof(SaveAndPlayCommand))]
    public partial string Name { get; set; }

    [ObservableProperty]
    public partial bool ShowRays { get; set; } = true;

    [ObservableProperty]
    public partial string AtomText { get; private set; } = "";

    [ObservableProperty]
    public partial string? Problem { get; private set; }

    [ObservableProperty]
    public partial string RaySummary { get; private set; } = "";

    [ObservableProperty]
    public partial bool IsDirty { get; private set; }

    partial void OnNameChanged(string value)
    {
        IsDirty = true;
        Validate();
    }

    partial void OnShowRaysChanged(bool value) => Refresh();

    private void ToggleAtom(CellItem cell)
    {
        if (!_layout.Contains(cell.Cell) && _layout.Count >= Layout.MaxAtoms)
        {
            Problem = $"A game can have at most {Layout.MaxAtoms} atoms.";
            return;
        }
        _layout = _layout.Toggle(cell.Cell);
        _main.Sounds.Play(_layout.Contains(cell.Cell) ? SoundEffect.PlaceAtom : SoundEffect.RemoveAtom);
        IsDirty = true;
        Refresh();
    }

    private void Refresh()
    {
        foreach (var (cell, item) in Board.Cells)
        {
            item.State = _layout.Contains(cell) ? CellState.Atom : CellState.Empty;
        }

        var markers = BoardModel.TraceAll(_layout);
        Board.ShowMarkers(ShowRays ? markers : new Dictionary<int, PortMarker>());
        int hits = markers.Values.Count(m => m.Kind == MarkerKind.Hit);
        int reflections = markers.Values.Count(m => m.Kind == MarkerKind.Reflection);
        int detours = markers.Values.Where(m => m.Kind == MarkerKind.Detour).Select(m => m.DetourNumber).Distinct().Count();
        RaySummary = _layout.Count == 0 ? "" : $"{hits} hits · {reflections} reflections · {detours} detours";

        AtomText = _layout.Count == 0 ? "Click cells to place atoms" : Format.Atoms(_layout.Count);
        Validate();
    }

    private void Validate()
    {
        Problem = _main.Library.ValidateLayout(_layout, _editing) ?? _main.Library.ValidateName(Name, _editing);
        SaveCommand.NotifyCanExecuteChanged();
        SaveAndPlayCommand.NotifyCanExecuteChanged();
    }

    private bool CanSave() => Problem is null;

    [RelayCommand(CanExecute = nameof(CanSave))]
    private void Save()
    {
        if (TrySave() is { } game)
        {
            _main.ShowLibrary(game);
        }
    }

    [RelayCommand(CanExecute = nameof(CanSave))]
    private void SaveAndPlay()
    {
        if (TrySave() is { } game)
        {
            _main.Play(game.Layout, game, TimeOption.FromMinutes(_main.Settings.TimeLimitMinutes).Limit);
        }
    }

    private SavedGame? TrySave()
    {
        try
        {
            SavedGame game;
            bool share = false, renamed = false;
            if (_editing is null)
            {
                game = _main.Library.AddCreated(Name, _layout);
                share = true;
            }
            else
            {
                bool layoutChanged = _editing.Code != _layout.Code;
                if (layoutChanged && _editing.PlayCount > 0 &&
                    !_main.Dialogs.Confirm("Change atoms", $"\"{_editing.Name}\" has {_editing.PlayCount} recorded plays. Changing the atoms deletes them. Continue?"))
                {
                    return null;
                }
                renamed = _editing.Name != Name.Trim();
                _main.Library.Rename(_editing, Name);
                if (layoutChanged)
                {
                    _main.Library.ChangeLayout(_editing, _layout);
                    _editing.Origin = GameOrigin.Created; // it is no longer the random/imported layout
                    share = true; // new atoms = a new game online
                }
                game = _editing;
            }
            IsDirty = false;
            _main.SaveLibrary();
            if (share)
            {
                _main.Online?.GameCreated(game);
            }
            else if (renamed)
            {
                _main.Online?.GameRenamed(game);
            }
            return game;
        }
        catch (LibraryException ex)
        {
            Problem = ex.Message;
            return null;
        }
    }

    [RelayCommand]
    private void Clear()
    {
        _layout = Layout.Empty;
        IsDirty = true;
        Refresh();
    }

    [RelayCommand]
    private void Randomize()
    {
        _layout = Layout.Random(_layout.Count is >= 3 and <= 8 ? _layout.Count : 4);
        IsDirty = true;
        Refresh();
    }

    [RelayCommand]
    private void Cancel()
    {
        if (_editing is null)
        {
            _main.ShowHome();
        }
        else
        {
            _main.ShowLibrary(_editing);
        }
    }

    public override bool TryLeave() =>
        !IsDirty || _main.Dialogs.Confirm("Discard changes", "Leave without saving this game?");
}
