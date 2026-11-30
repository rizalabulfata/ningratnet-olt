<?php

namespace App\Domain\Olt\Telnet\Exceptions;

use Throwable;

class TelnetSlotTimeoutException extends TelnetTimeoutException
{
    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous, 'slot');
    }
}
