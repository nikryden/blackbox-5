<?php
declare(strict_types=1);

namespace BlackBox\Server\Game;

/** The submitted play is impossible for this game (so the score can't be trusted). */
final class ScoreRejected extends \RuntimeException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
