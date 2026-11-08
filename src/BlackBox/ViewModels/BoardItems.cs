using System.Collections.ObjectModel;
using BlackBox.Core;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;

namespace BlackBox.ViewModels;

/// <summary>One square of the 10x10 board display: a corner, a port on the rim, or a cell inside the box.</summary>
public abstract class BoardItem : ObservableObject;

public sealed class CornerItem : BoardItem;

public sealed partial class PortItem : BoardItem
{
    public PortItem(Port port, Action<PortItem> onFire)
    {
        Port = port;
        FireCommand = new RelayCommand(() => onFire(this), () => IsEnabled);
    }

    public Port Port { get; }

    public int Number => Port.Number;

    public IRelayCommand FireCommand { get; }

    /// <summary>Null until a ray has been fired through this port.</summary>
    [ObservableProperty]
    [NotifyPropertyChangedFor(nameof(Label), nameof(ToolTip), nameof(IsUsed))]
    public partial MarkerKind? Kind { get; set; }

    [ObservableProperty]
    [NotifyPropertyChangedFor(nameof(Label), nameof(ToolTip))]
    public partial int DetourNumber { get; set; }

    /// <summary>The other end of this port's detour, for the tooltip.</summary>
    [ObservableProperty]
    [NotifyPropertyChangedFor(nameof(ToolTip))]
    public partial int PartnerNumber { get; set; }

    [ObservableProperty]
    public partial bool IsEnabled { get; set; } = true;

    partial void OnIsEnabledChanged(bool value) => FireCommand.NotifyCanExecuteChanged();

    /// <summary>The port the how-to-play guide asks the player to click (it pulses).</summary>
    [ObservableProperty]
    public partial bool IsTarget { get; set; }

    public bool IsUsed => Kind is not null;

    public string AutomationName => $"Port {Number}";

    public string Label => Kind switch
    {
        MarkerKind.Hit => "H",
        MarkerKind.Reflection => "R",
        MarkerKind.Detour => DetourNumber.ToString(),
        _ => Number.ToString(),
    };

    public string ToolTip => Kind switch
    {
        MarkerKind.Hit => $"Port {Number}: hit - the ray was absorbed by an atom",
        MarkerKind.Reflection => $"Port {Number}: reflection - the ray came back out here",
        MarkerKind.Detour => $"Port {Number}: detour {DetourNumber} - the ray came out at port {PartnerNumber}",
        _ => $"Port {Number}: click to fire a ray",
    };

    public void SetMarker(PortMarker? marker, int partner = 0)
    {
        Kind = marker?.Kind;
        DetourNumber = marker?.DetourNumber ?? 0;
        PartnerNumber = partner;
    }
}

public enum CellState
{
    Empty,
    /// <summary>The player's guess while playing.</summary>
    Guess,
    /// <summary>An atom placed in the editor.</summary>
    Atom,
    /// <summary>After the game: a guess that was right.</summary>
    Correct,
    /// <summary>After the game: a guess with no atom.</summary>
    Wrong,
    /// <summary>After the game: an atom that was not found.</summary>
    Missed,
}

public sealed partial class CellItem : BoardItem
{
    public CellItem(Cell cell, Action<CellItem> onClick)
    {
        Cell = cell;
        ClickCommand = new RelayCommand(() => onClick(this), () => IsEnabled);
    }

    public Cell Cell { get; }

    public IRelayCommand ClickCommand { get; }

    [ObservableProperty]
    public partial CellState State { get; set; }

    [ObservableProperty]
    public partial bool IsEnabled { get; set; } = true;

    partial void OnIsEnabledChanged(bool value) => ClickCommand.NotifyCanExecuteChanged();

    /// <summary>The last ray went through this cell (shown in the how-to-play guide).</summary>
    [ObservableProperty]
    public partial bool IsOnPath { get; set; }

    public string ToolTip => Cell.ToString();

    public string AutomationName => $"Cell {Cell}";
}

/// <summary>The board as displayed: ports around an 8x8 box, laid out row by row for a 10x10 grid.</summary>
public sealed class BoardModel
{
    public BoardModel(Action<PortItem> onFire, Action<CellItem> onClick)
    {
        for (int row = -1; row <= Board.Size; row++)
        {
            for (int col = -1; col <= Board.Size; col++)
            {
                var position = new Cell(col, row);
                bool rimRow = row is -1 or Board.Size;
                bool rimCol = col is -1 or Board.Size;
                if (rimRow && rimCol)
                {
                    Items.Add(new CornerItem());
                }
                else if (rimRow || rimCol)
                {
                    var port = new PortItem(Port.FromOutside(position), onFire);
                    Ports[port.Number] = port;
                    Items.Add(port);
                }
                else
                {
                    var cell = new CellItem(position, onClick);
                    Cells[position] = cell;
                    Items.Add(cell);
                }
            }
        }
    }

    public ObservableCollection<BoardItem> Items { get; } = new();

    public Dictionary<int, PortItem> Ports { get; } = new();

    public Dictionary<Cell, CellItem> Cells { get; } = new();

    /// <summary>Shows the given markers on the ports (ports without a marker are cleared).</summary>
    public void ShowMarkers(IReadOnlyDictionary<int, PortMarker> markers)
    {
        var detourEnds = markers.Values
            .Where(m => m.Kind == MarkerKind.Detour)
            .GroupBy(m => m.DetourNumber)
            .ToDictionary(g => g.Key, g => g.Select(m => m.Port.Number).ToArray());

        foreach (var (number, port) in Ports)
        {
            if (markers.TryGetValue(number, out var marker))
            {
                int partner = marker.Kind == MarkerKind.Detour
                    ? detourEnds[marker.DetourNumber].FirstOrDefault(n => n != number)
                    : 0;
                port.SetMarker(marker, partner);
            }
            else
            {
                port.SetMarker(null);
            }
        }
    }

    /// <summary>Highlights the cells a ray went through (empty to clear).</summary>
    public void ShowPath(IEnumerable<Cell> path)
    {
        var on = path.ToHashSet();
        foreach (var (cell, item) in Cells)
        {
            item.IsOnPath = on.Contains(cell);
        }
    }

    /// <summary>Traces every port for a layout, numbering detours in port order. Used by the editor preview.</summary>
    public static Dictionary<int, PortMarker> TraceAll(Layout layout)
    {
        var markers = new Dictionary<int, PortMarker>();
        if (layout.Count == 0)
        {
            return markers;
        }
        int detour = 0;
        foreach (Port port in Port.All)
        {
            if (markers.ContainsKey(port.Number))
            {
                continue;
            }
            RayResult ray = RayTracer.Trace(layout, port);
            switch (ray.Outcome)
            {
                case RayOutcome.Hit:
                    markers[port.Number] = new PortMarker(port, MarkerKind.Hit);
                    break;
                case RayOutcome.Reflection:
                    markers[port.Number] = new PortMarker(port, MarkerKind.Reflection);
                    break;
                default:
                    detour++;
                    markers[port.Number] = new PortMarker(port, MarkerKind.Detour, detour);
                    markers[ray.Exit!.Value.Number] = new PortMarker(ray.Exit.Value, MarkerKind.Detour, detour);
                    break;
            }
        }
        return markers;
    }
}
