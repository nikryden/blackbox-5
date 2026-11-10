using BlackBox.Core.Online;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;

namespace BlackBox.ViewModels;

/// <summary>
/// The Rewards page: every badge by group, unlocked ones with their date, locked ones with progress. The server
/// decides who has which badge; only signed-in players earn them. Same as the web game's views/rewards.js.
/// </summary>
public sealed partial class AchievementsViewModel : PageViewModel
{
    private readonly MainViewModel _main;

    public AchievementsViewModel(MainViewModel main)
    {
        _main = main;
        IsSignedIn = main.Online?.AccountFor(main.Library.CurrentPlayer) is not null;
        _ = LoadAsync();
    }

    public bool IsSignedIn { get; }

    [ObservableProperty]
    public partial string Summary { get; private set; } = "Loading…";

    [ObservableProperty]
    public partial IReadOnlyList<BadgeGroup> Groups { get; private set; } = [];

    private async Task LoadAsync()
    {
        var online = _main.Online;
        if (online is not { IsEnabled: true })
        {
            Summary = "Turn on Online in Settings and sign in to earn reward badges.";
            return;
        }
        var info = IsSignedIn ? await online.GetRewardsAsync(_main.Library.CurrentPlayer) : await online.GetRewardCatalogAsync();
        if (info is null)
        {
            Summary = "The rewards could not be loaded.";
            return;
        }
        Groups = info.Items.GroupBy(i => i.Group).Select(g => new BadgeGroup(g.Key, g.Select(i => new BadgeRow(i)).ToList())).ToList();
        Summary = IsSignedIn ? $"{info.Unlocked} of {info.Total} badges unlocked" : $"{info.Total} badges to earn";
    }

    [RelayCommand]
    private void Back() => _main.ShowHome();

    [RelayCommand]
    private void OpenSettings() => _main.ShowSettings();
}

public sealed record BadgeGroup(string Name, IReadOnlyList<BadgeRow> Badges);

/// <summary>One badge as a card.</summary>
public sealed class BadgeRow(AchievementInfo info)
{
    public string Title => info.Title;

    public string Description => info.Description;

    public string Medal => Medals.For(info.Group);

    public bool IsUnlocked => info.Unlocked;

    public string? UnlockedText => info.Unlocked && info.UnlockedAt is { } at ? $"Unlocked {at.ToLocalTime():yyyy-MM-dd}" : null;

    public bool HasProgress => !info.Unlocked && info.Goal is > 0;

    public double Progress => info.Progress ?? 0;

    public double Goal => info.Goal ?? 1;

    public string ProgressText => $"{info.Progress ?? 0} / {info.Goal}";
}

/// <summary>A medal per badge group (the same as GROUP_MEDALS in the web game).</summary>
public static class Medals
{
    public static string For(string group) => group switch
    {
        "First steps" => "🌱",
        "Skill" => "🎯",
        "Persistence" => "🔥",
        "Competition" => "🏆",
        "Creator" => "🛠",
        _ => "🏅",
    };
}
