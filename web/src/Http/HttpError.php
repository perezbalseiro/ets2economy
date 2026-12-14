<?php
declare(strict_types=1);

namespace Ets2Economy\Http;

final class HttpError extends \RuntimeException
{
    /** @param array $extra campos añadidos a la respuesta JSON (p. ej. otp_required) */
    public function __construct(public readonly int $status, string $message, public readonly array $extra = [])
    {
        parent::__construct($message);
    }
}
