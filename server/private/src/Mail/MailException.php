<?php
declare(strict_types=1);

namespace BlackBox\Server\Mail;

/** An e-mail could not be sent. The message is safe to show to an admin. */
final class MailException extends \RuntimeException
{
}
