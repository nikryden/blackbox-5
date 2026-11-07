using System.Windows;
using System.Windows.Controls;

namespace BlackBox.Views;

/// <summary>Asks for one line of text, with optional validation shown while typing.</summary>
public partial class InputDialog : Window
{
    private readonly Func<string, string?>? _validate;

    public InputDialog(string title, string message, string initialText, Func<string, string?>? validate)
    {
        InitializeComponent();
        _validate = validate;
        Title = title;
        Message.Text = message;
        AnswerBox.Text = initialText;
        Loaded += (_, _) =>
        {
            AnswerBox.Focus();
            AnswerBox.SelectAll();
        };
    }

    /// <summary>The text entered, trimmed.</summary>
    public string Answer => AnswerBox.Text.Trim();

    private string? Validate() => _validate?.Invoke(AnswerBox.Text);

    private void AnswerBox_TextChanged(object sender, TextChangedEventArgs e)
    {
        string? error = Validate();
        Error.Text = error ?? "";
        Error.Visibility = error is null ? Visibility.Collapsed : Visibility.Visible;
        Ok.IsEnabled = error is null;
    }

    private void Ok_Click(object sender, RoutedEventArgs e)
    {
        if (Validate() is null)
        {
            DialogResult = true;
        }
    }
}
