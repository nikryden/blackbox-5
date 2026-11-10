using BlackBox.Core;
using BlackBox.Core.Library;
using BlackBox.Services;
using CommunityToolkit.Mvvm.ComponentModel;

namespace BlackBox.ViewModels;

/// <summary>Base class for the pages shown in the main window.</summary>
public abstract class PageViewModel : ObservableObject
{
    /// <summary>Called before navigating away or closing the app. Return false to stay.</summary>
    public virtual bool TryLeave() => true;

    /// <summary>Called after the page has been replaced.</summary>
    public virtual void OnLeft()
    {
    }

    /// <summary>A signed-in player unlocked reward badges (a toast is shown already; the game page also shows them).</summary>
    public virtual void OnBadgesUnlocked(BadgesUnlockedEventArgs e)
    {
    }
}

/// <summary>A selectable time mode. Zero minutes means no time limit.</summary>
public sealed record TimeOption(int Minutes)
{
    public static IReadOnlyList<TimeOption> All { get; } = [new(0), new(1), new(2), new(3), new(5), new(10)];

    public TimeSpan? Limit => Minutes == 0 ? null : TimeSpan.FromMinutes(Minutes);

    public string Label => Minutes == 0 ? "No time limit" : $"{Minutes} min";

    public static TimeOption FromMinutes(int minutes) => All.FirstOrDefault(o => o.Minutes == minutes) ?? All[0];

    public override string ToString() => Label;
}

public static class Format
{
    public static string Duration(TimeSpan time) =>
        time.TotalHours >= 1 ? time.ToString(@"h\:mm\:ss") : time.ToString(@"m\:ss");

    public static string Duration(TimeSpan? time) => time is { } t ? Duration(t) : "-";

    public static string Outcome(GameOutcome outcome) => outcome switch
    {
        GameOutcome.Solved => "Solved",
        GameOutcome.Failed => "Missed atoms",
        GameOutcome.TimedOut => "Time ran out",
        GameOutcome.GaveUp => "Gave up",
        _ => outcome.ToString(),
    };

    public static string Origin(GameOrigin origin) => origin switch
    {
        GameOrigin.Created => "Created",
        GameOrigin.Random => "Random",
        GameOrigin.Imported => "Imported",
        GameOrigin.Legacy => "2012 version",
        _ => origin.ToString(),
    };

    public static string Atoms(int count) => count == 1 ? "1 atom" : $"{count} atoms";

    public static string TimeLimit(TimeSpan? limit) => limit is { } l ? $"{l.TotalMinutes:0} min" : "Untimed";

    public static string Relative(DateTimeOffset? when, DateTimeOffset now)
    {
        if (when is not { } w) return "Never";
        TimeSpan ago = now - w;
        if (ago < TimeSpan.FromMinutes(1)) return "Just now";
        if (ago < TimeSpan.FromHours(1)) return $"{(int)ago.TotalMinutes} min ago";
        if (w.Date == now.Date) return $"Today {w:HH:mm}";
        if (w.Date == now.Date.AddDays(-1)) return $"Yesterday {w:HH:mm}";
        return w.ToString("yyyy-MM-dd");
    }
}
