<?php
declare(strict_types=1);

namespace BlackBox\Server\Admin;

/** Stops handling and sends the browser elsewhere (e.g. to the sign-in page). */
final class RedirectException extends \RuntimeException
{
    public function __construct(public readonly string $location)
    {
        parent::__construct('Redirect to ' . $location);
    }
}
