using BlackBox.Services;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;

namespace BlackBox.ViewModels;

/// <summary>The "Sync" button and status shown on the library and leaderboards pages.</summary>
public sealed partial class SyncBarViewModel : ObservableObject, IDisposable
{
    private readonly OnlineService? _online;

    public SyncBarViewModel(OnlineService? online)
    {
        _online = online;
        if (online is not null)
        {
            online.Changed += OnChanged;
        }
    }

    /// <summary>Shown only when online is turned on.</summary>
    public bool IsVisible => _online?.IsEnabled == true;

    public bool IsSyncing => _online?.IsSyncing == true;

    public string Status => _online switch
    {
        null => "",
        { IsSyncing: true } => "Syncing…",
        { State: OnlineState.Approved } o when o.LastError is { } error => error,
        { State: OnlineState.Approved } o => o.LastDownload is { } last
            ? $"{last}{(o.LastSync is { } t ? $" · synced {t:HH:mm}" : "")}"
            : "Get everyone's games and results",
        { State: OnlineState.Pending } => "Waiting for approval (Settings → Online)",
        _ => "Not connected (Settings → Online)",
    };

    private bool CanSync() => _online is { IsEnabled: true, IsSyncing: false };

    [RelayCommand(CanExecute = nameof(CanSync))]
    private Task Sync() => _online!.SyncAllAsync();

    private void OnChanged(object? sender, EventArgs e)
    {
        OnPropertyChanged(string.Empty);
        SyncCommand.NotifyCanExecuteChanged();
    }

    public void Dispose()
    {
        if (_online is not null)
        {
            _online.Changed -= OnChanged;
        }
    }
}
