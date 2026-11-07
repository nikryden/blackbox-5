using System.ComponentModel;
using System.Windows;
using BlackBox.ViewModels;

namespace BlackBox.Views;

public partial class MainWindow : Window
{
    public MainWindow()
    {
        InitializeComponent();
        DataContextChanged += (_, e) =>
        {
            if (e.NewValue is MainViewModel vm)
            {
                vm.CloseRequested += (_, _) => Close();
            }
        };
    }

    protected override void OnClosing(CancelEventArgs e)
    {
        if (DataContext is MainViewModel vm && !vm.OnClosing())
        {
            e.Cancel = true;
        }
        base.OnClosing(e);
    }
}
