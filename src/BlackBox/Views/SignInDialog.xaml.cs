using System.Windows;
using BlackBox.Services;

namespace BlackBox.Views;

/// <summary>Signs a local player in with their web account (with a second step for a 2FA code when needed).</summary>
public partial class SignInDialog : Window
{
    private readonly Func<string, string, string?, Task<SignInResult>> _signIn;
    private readonly Action<string> _openWeb;
    private readonly string _registerUrl;
    private readonly string _forgotUrl;
    private string? _setupUrl;

    public SignInDialog(string player, Func<string, string, string?, Task<SignInResult>> signIn, Action<string> openWeb,
        string registerUrl, string forgotUrl)
    {
        InitializeComponent();
        _signIn = signIn;
        _openWeb = openWeb;
        _registerUrl = registerUrl;
        _forgotUrl = forgotUrl;
        Heading.Text = $"Sign in {player}";
        Loaded += (_, _) => LoginBox.Focus();
    }

    private async void Ok_Click(object sender, RoutedEventArgs e)
    {
        if (_setupUrl is { } url)
        {
            _openWeb(url);
            DialogResult = false;
            return;
        }
        if (string.IsNullOrWhiteSpace(LoginBox.Text) || PasswordBox.Password.Length == 0)
        {
            ShowError("Enter your username or e-mail and your password.");
            return;
        }
        bool askingCode = CodePanel.Visibility == Visibility.Visible;
        if (askingCode && string.IsNullOrWhiteSpace(CodeBox.Text))
        {
            ShowError("Enter the code from your authenticator app.");
            return;
        }

        Ok.IsEnabled = false;
        Cursor = System.Windows.Input.Cursors.Wait;
        SignInResult result;
        try
        {
            result = await _signIn(LoginBox.Text, PasswordBox.Password, askingCode ? CodeBox.Text : null);
        }
        finally
        {
            Ok.IsEnabled = true;
            Cursor = null;
        }

        switch (result.Outcome)
        {
            case SignInOutcome.SignedIn:
                DialogResult = true;
                break;
            case SignInOutcome.NeedsCode:
                CredentialsPanel.IsEnabled = false;
                CodePanel.Visibility = Visibility.Visible;
                CodeBox.Clear();
                CodeBox.Focus();
                if (result.Message is { } message) ShowError(message);
                else Error.Visibility = Visibility.Collapsed;
                break;
            case SignInOutcome.NeedsTwoFactorSetup:
                _setupUrl = result.Url;
                ShowError((result.Message ?? "This site requires two-factor authentication.") + " Set it up on the web site, then sign in here again.");
                Ok.Content = "Open the web site";
                break;
            default:
                ShowError(result.Message ?? "Signing in did not work.");
                break;
        }
    }

    private void ShowError(string message)
    {
        Error.Text = message;
        Error.Visibility = Visibility.Visible;
    }

    private void CreateAccount_Click(object sender, RoutedEventArgs e) => _openWeb(_registerUrl);

    private void Forgot_Click(object sender, RoutedEventArgs e) => _openWeb(_forgotUrl);
}
