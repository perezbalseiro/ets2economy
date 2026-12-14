<?php
declare(strict_types=1);

namespace Ets2Economy\Domain;

/** Regla del juego incumplida. El mensaje es una clave de traducción; $params la completa. */
final class GameError extends \RuntimeException
{
    public function __construct(string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }
}
