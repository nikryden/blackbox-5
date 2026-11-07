using System.Windows;
using BlackBox.Core.Library;
using BlackBox.Services;
using BlackBox.ViewModels;
using BlackBox.Views;

namespace BlackBox;

public partial class App : Application
{
    private ISoundService? _sounds;

    protected override void OnExit(ExitEventArgs e)
    {
        _sounds?.Dispose();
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
        var main = new MainViewModel(library, new DialogService(), _sounds);
        var window = new MainWindow { DataContext = main };
        MainWindow = window;
        window.Show();
    }
}
