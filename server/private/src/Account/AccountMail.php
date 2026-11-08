<?php
declare(strict_types=1);

namespace BlackBox\Server\Account;

use BlackBox\Server\Mail\MailException;
use BlackBox\Server\Mail\Mailer;
use BlackBox\Server\View;

/** The e-mails the account pages send. Each has a text and an HTML version with the same content. */
final class AccountMail
{
    public function __construct(private readonly Mailer $mailer, private readonly View $view, private readonly string $siteUrl)
    {
    }

    /** @throws MailException */
    public function verify(string $to, string $username, string $token): void
    {
        $this->send($to, 'Confirm your BlackBox account', "Hi $username,", [
            'Thanks for creating a BlackBox account. Confirm your e-mail address to start playing online.',
        ], 'Confirm e-mail address', '/verify?token=' . rawurlencode($token),
            'The link works for 48 hours. If you did not create this account, ignore this e-mail.');
    }

    /** Someone tried to register with an address that already has an account. @throws MailException */
    public function alreadyRegistered(string $to, string $username): void
    {
        $this->send($to, 'Your BlackBox account', "Hi $username,", [
            'Someone tried to create a new BlackBox account with this e-mail address, but you already have one.',
            'If it was you, sign in with your username. Forgot your password? Reset it with the link below.',
        ], 'Reset password', '/forgot', 'If it was not you, you can ignore this e-mail.');
    }

    /** @throws MailException */
    public function resetPassword(string $to, string $username, string $token): void
    {
        $this->send($to, 'Reset your BlackBox password', "Hi $username,", [
            'Someone (hopefully you) asked to reset the password of your BlackBox account.',
        ], 'Choose a new password', '/reset?token=' . rawurlencode($token),
            'The link works for 1 hour. If you did not ask for this, ignore this e-mail; your password stays the same.');
    }

    /** @throws MailException */
    public function confirmNewEmail(string $to, string $username, string $token): void
    {
        $this->send($to, 'Confirm your new e-mail address', "Hi $username,", [
            'Confirm that this is the new e-mail address for your BlackBox account.',
        ], 'Confirm new address', '/email/confirm?token=' . rawurlencode($token), 'The link works for 24 hours.');
    }

    /** A security notice to the account's address (password or e-mail changed, 2FA turned off). @throws MailException */
    public function notice(string $to, string $username, string $subject, string $what): void
    {
        $this->send($to, $subject, "Hi $username,", [$what, 'If this was not you, reset your password now and contact the administrator.'],
            'Reset password', '/forgot', '');
    }

    /** @param list<string> $paragraphs @throws MailException */
    private function send(string $to, string $subject, string $greeting, array $paragraphs, string $action, string $path, string $footer): void
    {
        $url = $this->siteUrl . $path;
        $text = $greeting . "\n\n" . implode("\n\n", $paragraphs) . "\n\n$action:\n$url\n"
            . ($footer !== '' ? "\n$footer\n" : '') . "\n-- \nBlackBox · {$this->siteUrl}\n";
        $html = $this->view->render('mail/message', [
            'subject' => $subject, 'greeting' => $greeting, 'paragraphs' => $paragraphs,
            'action' => $action, 'url' => $url, 'footer' => $footer, 'siteUrl' => $this->siteUrl,
        ]);
        $this->mailer->send($to, $subject, $text, $html);
    }
}
