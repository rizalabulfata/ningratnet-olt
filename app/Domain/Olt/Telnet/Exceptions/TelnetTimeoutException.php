<?php

namespace App\Domain\Olt\Telnet\Exceptions;

use Throwable;

class TelnetTimeoutException extends TelnetException
{
    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        public readonly string $phase = 'command',
    ) {
        parent::__construct($message, $code, $previous);
    }
}
