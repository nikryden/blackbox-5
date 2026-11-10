using System.Windows.Controls;
using System.Windows.Input;
using BlackBox.ViewModels;

namespace BlackBox.Views;

public partial class HomeView : UserControl
{
    public HomeView() => InitializeComponent();
}

public partial class GameView : UserControl
{
    public GameView() => InitializeComponent();
}

public partial class EditorView : UserControl
{
    public EditorView() => InitializeComponent();
}

public partial class GuideView : UserControl
{
    public GuideView() => InitializeComponent();
}

public partial class AchievementsView : UserControl
{
    public AchievementsView() => InitializeComponent();
}

public partial class SettingsView : UserControl
{
    public SettingsView() => InitializeComponent();
}

public partial class LeaderboardsView : UserControl
{
    public LeaderboardsView() => InitializeComponent();
}

public partial class LibraryView : UserControl
{
    public LibraryView() => InitializeComponent();

    private void Games_MouseDoubleClick(object sender, MouseButtonEventArgs e)
    {
        // Double-clicking a row plays that game.
        if (e.OriginalSource is System.Windows.DependencyObject source &&
            ItemsControl.ContainerFromElement(Games, source) is DataGridRow &&
            DataContext is LibraryViewModel vm && vm.PlayCommand.CanExecute(null))
        {
            vm.PlayCommand.Execute(null);
        }
    }
}
