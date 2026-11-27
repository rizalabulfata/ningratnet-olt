<?php

namespace App\Domain\Olt\Telnet\Exceptions;

class TelnetCommandErrorException extends TelnetException
{
    public function __construct(
        string $message,
        public readonly string $output = '',
    ) {
        parent::__construct($message);
    }
}
