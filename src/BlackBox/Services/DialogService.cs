using System.Windows;
using BlackBox.Views;

namespace BlackBox.Services;

/// <summary>Dialogs used by the view models, kept behind an interface so view models don't create windows.</summary>
public interface IDialogService
{
    bool Confirm(string title, string message);

    void Info(string title, string message);

    void Error(string title, string message);

    /// <summary>Asks for a line of text. <paramref name="validate"/> returns an error message, or null when the text is OK.</summary>
    string? Prompt(string title, string message, string initialText = "", Func<string, string?>? validate = null);

    void CopyToClipboard(string text);

    /// <summary>Lets the player pick a file. <paramref name="filter"/> uses the usual "Name|*.ext" format.</summary>
    string? OpenFile(string title, string filter);

    /// <summary>Opens a page of the web site in the default browser.</summary>
    void OpenWebPage(string url);

    /// <summary>
    /// Asks a player for their account's username/e-mail and password (and a 2FA code when needed), signing in with
    /// <paramref name="signIn"/>. Returns true when signed in.
    /// </summary>
    bool SignIn(string player, Func<string, string, string?, Task<SignInResult>> signIn, string registerUrl, string forgotUrl);
}

public sealed class DialogService : IDialogService
{
    private static Window? Owner => Application.Current?.MainWindow is { IsVisible: true } w ? w : null;

    public bool Confirm(string title, string message) =>
        Show(message, title, MessageBoxButton.YesNo, MessageBoxImage.Question) == MessageBoxResult.Yes;

    public void Info(string title, string message) =>
        Show(message, title, MessageBoxButton.OK, MessageBoxImage.Information);

    public void Error(string title, string message) =>
        Show(message, title, MessageBoxButton.OK, MessageBoxImage.Warning);

    public string? Prompt(string title, string message, string initialText = "", Func<string, string?>? validate = null)
    {
        var dialog = new InputDialog(title, message, initialText, validate) { Owner = Owner };
        return dialog.ShowDialog() == true ? dialog.Answer : null;
    }

    public void CopyToClipboard(string text) => Clipboard.SetText(text);

    public string? OpenFile(string title, string filter)
    {
        var dialog = new Microsoft.Win32.OpenFileDialog { Title = title, Filter = filter, CheckFileExists = true };
        bool? ok = Owner is { } owner ? dialog.ShowDialog(owner) : dialog.ShowDialog();
        return ok == true ? dialog.FileName : null;
    }

    public void OpenWebPage(string url)
    {
        if (!Uri.TryCreate(url, UriKind.Absolute, out var uri) || (uri.Scheme != Uri.UriSchemeHttps && uri.Scheme != Uri.UriSchemeHttp))
        {
            return; // only web addresses, never other programs
        }
        try
        {
            System.Diagnostics.Process.Start(new System.Diagnostics.ProcessStartInfo(uri.AbsoluteUri) { UseShellExecute = true });
        }
        catch (Exception e) when (e is System.ComponentModel.Win32Exception or InvalidOperationException)
        {
            Error("Can't open the browser", $"Open this address in your browser:{Environment.NewLine}{uri.AbsoluteUri}");
        }
    }

    public bool SignIn(string player, Func<string, string, string?, Task<SignInResult>> signIn, string registerUrl, string forgotUrl)
    {
        var dialog = new SignInDialog(player, signIn, url => OpenWebPage(url), registerUrl, forgotUrl) { Owner = Owner };
        return dialog.ShowDialog() == true;
    }

    private static MessageBoxResult Show(string message, string title, MessageBoxButton buttons, MessageBoxImage image) =>
        Owner is { } owner
            ? MessageBox.Show(owner, message, title, buttons, image)
            : MessageBox.Show(message, title, buttons, image);
}
