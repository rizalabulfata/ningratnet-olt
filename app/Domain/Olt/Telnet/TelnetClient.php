<?php

namespace App\Domain\Olt\Telnet;

use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;

class TelnetClient
{
    private const int IAC = 255;

    private const int DONT = 254;

    private const int DO = 253;

    private const int WONT = 252;

    private const int WILL = 251;

    private const int SB = 250;

    private const int SE = 240;

    private const int OPT_SGA = 3;

    /** @var resource|null */
    private $socket = null;

    private string $pendingBytes = '';

    private bool $eofReached = false;

    public function __destruct()
    {
        $this->close();
    }

    public function connect(string $host, int $port = 23, float $timeoutSeconds = 5.0): void
    {
        $this->close();
        $this->pendingBytes = '';
        $this->eofReached = false;

        $errno = 0;
        $errstr = '';

        set_error_handler(static fn (): bool => true);
        try {
            $socket = stream_socket_client(
                "tcp://{$host}:{$port}",
                $errno,
                $errstr,
                $timeoutSeconds,
            );
        } finally {
            restore_error_handler();
        }

        if (! is_resource($socket)) {
            throw new TelnetConnectionException(
                "Unable to connect to {$host}:{$port} ({$errno}: {$errstr})",
            );
        }

        stream_set_blocking($socket, false);
        $this->socket = $socket;
    }

    public function isConnected(): bool
    {
        return is_resource($this->socket) && ! $this->eofReached && ! feof($this->socket);
    }

    public function write(string $data): void
    {
        if (! is_resource($this->socket)) {
            throw new TelnetConnectionException('Cannot write to a closed Telnet socket.');
        }

        $totalLength = strlen($data);
        $written = 0;

        while ($written < $totalLength) {
            set_error_handler(static fn (): bool => true);
            try {
                $bytes = fwrite($this->socket, substr($data, $written));
            } finally {
                restore_error_handler();
            }

            if ($bytes === false || $bytes === 0) {
                if ($bytes === 0 && ! feof($this->socket)) {
                    usleep(1000);

                    continue;
                }

                throw new TelnetConnectionException('Failed to write to Telnet socket.');
            }

            $written += $bytes;
        }
    }

    public function writeLine(string $line): void
    {
        $this->write($line."\r\n");
    }

    public function read(float $timeoutSeconds = 1.0): string
    {
        if (! is_resource($this->socket)) {
            throw new TelnetConnectionException('Cannot read from a closed Telnet socket.');
        }

        $read = [$this->socket];
        $write = null;
        $except = null;

        $seconds = (int) floor($timeoutSeconds);
        $microseconds = (int) (($timeoutSeconds - $seconds) * 1_000_000);

        $ready = stream_select($read, $write, $except, $seconds, $microseconds);

        if ($ready === false) {
            throw new TelnetConnectionException('Telnet stream_select failed.');
        }

        if ($ready === 0) {
            return '';
        }

        set_error_handler(static fn (): bool => true);
        try {
            $chunk = fread($this->socket, 8192);
        } finally {
            restore_error_handler();
        }

        if ($chunk === false) {
            if (feof($this->socket)) {
                $this->eofReached = true;

                return '';
            }

            throw new TelnetConnectionException('Failed to read from Telnet socket.');
        }

        if ($chunk === '') {
            if (feof($this->socket)) {
                $this->eofReached = true;
            }

            return '';
        }

        return $this->processRawBytes($chunk);
    }

    public function drain(float $settleSeconds = 0.03, int $maxBytes = 65536): string
    {
        if (! $this->isConnected()) {
            return '';
        }

        $discarded = '';
        $deadline = microtime(true) + max(0.0, $settleSeconds);

        while (strlen($discarded) < $maxBytes) {
            $remaining = $deadline - microtime(true);

            if ($remaining <= 0) {
                break;
            }

            $chunk = $this->read(min(0.01, $remaining));

            if ($chunk === '') {
                break;
            }

            $discarded .= $chunk;
        }

        return $discarded;
    }

    public function close(): void
    {
        if (is_resource($this->socket)) {
            fclose($this->socket);
        }

        $this->socket = null;
        $this->pendingBytes = '';
        $this->eofReached = false;
    }

    private function processRawBytes(string $chunk): string
    {
        $buffer = $this->pendingBytes.$chunk;
        $this->pendingBytes = '';

        $length = strlen($buffer);
        $output = '';
        $i = 0;

        while ($i < $length) {
            $byte = ord($buffer[$i]);

            if ($byte === self::IAC) {
                if ($i + 1 >= $length) {
                    $this->pendingBytes = substr($buffer, $i);

                    break;
                }

                $command = ord($buffer[$i + 1]);

                if ($command === self::IAC) {
                    $output .= chr(self::IAC);
                    $i += 2;

                    continue;
                }

                if (in_array($command, [self::WILL, self::WONT, self::DO, self::DONT], true)) {
                    if ($i + 2 >= $length) {
                        $this->pendingBytes = substr($buffer, $i);

                        break;
                    }

                    $option = ord($buffer[$i + 2]);
                    $this->negotiate($command, $option);
                    $i += 3;

                    continue;
                }

                if ($command === self::SB) {
                    $sePos = strpos($buffer, chr(self::IAC).chr(self::SE), $i + 2);

                    if ($sePos === false) {
                        $this->pendingBytes = substr($buffer, $i);

                        break;
                    }

                    $i = $sePos + 2;

                    continue;
                }

                $i += 2;

                continue;
            }

            $output .= $buffer[$i];
            $i++;
        }

        return $this->stripControlSequences($output);
    }

    private function negotiate(int $command, int $option): void
    {
        if (! is_resource($this->socket)) {
            return;
        }

        $reply = match ($command) {
            self::WILL => $option === self::OPT_SGA ? self::DO : self::DONT,
            self::WONT => self::DONT,
            self::DO => $option === self::OPT_SGA ? self::WILL : self::WONT,
            default => null,
        };

        if ($reply !== null) {
            $this->write(chr(self::IAC).chr($reply).chr($option));
        }
    }

    private function stripControlSequences(string $text): string
    {
        // Strip ANSI escape sequences (CSI / OSC)
        $cleaned = preg_replace('/\x1B\[[0-9;?]*[ -\/]*[@-~]/', '', $text) ?? $text;
        $cleaned = preg_replace('/\x1B\][^\x07\x1B]*(?:\x07|\x1B\\\\)/', '', $cleaned) ?? $cleaned;

        // Strip NUL and non-printable control characters except \r, \n, \t
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $cleaned) ?? $cleaned;
    }
}
