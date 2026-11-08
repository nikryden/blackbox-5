using System.Windows;
using BlackBox.Core.Library;
using BlackBox.Services;
using BlackBox.ViewModels;
using BlackBox.Views;

namespace BlackBox;

public partial class App : Application
{
    private ISoundService? _sounds;
    private OnlineService? _online;

    protected override void OnExit(ExitEventArgs e)
    {
        _sounds?.Dispose();
        _online?.Dispose();
        base.OnExit(e);
    }

    protected override void OnStartup(StartupEventArgs e)
    {
        base.OnStartup(e);

        // --library <path> uses another library file (handy for testing).
        int index = Array.IndexOf(e.Args, "--library");
        string? path = index >= 0 && index + 1 < e.Args.Length ? e.Args[index + 1] : null;
        var library = new GameLibrary(path);
        library.Load();

        _sounds = SoundService.Create(library.Settings);
        _online = new OnlineService(library);
        var main = new MainViewModel(library, new DialogService(), _sounds, online: _online);
        var window = new MainWindow { DataContext = main };
        MainWindow = window;
        window.Show();

        // Send what is waiting and download all online games and results (only if online is turned on).
        _ = _online.SyncAllAsync();
    }
}
