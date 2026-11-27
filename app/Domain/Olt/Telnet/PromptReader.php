<?php

namespace App\Domain\Olt\Telnet;

use App\Domain\Olt\Telnet\Exceptions\TelnetBufferOverflowException;
use App\Domain\Olt\Telnet\Exceptions\TelnetCommandErrorException;
use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;

class PromptReader
{
    public function readUntil(
        TelnetClient $client,
        string $promptPattern,
        float $timeoutSeconds = 10.0,
        int $maxBufferBytes = 1_048_576,
        ?string $pagerPattern = '/--More--\s*$/',
        string $pagerContinue = ' ',
        ?string $errorPattern = null,
        ?string $sentCommand = null,
        ?string $failFastPattern = null,
    ): string {
        $buffer = '';
        $deadline = microtime(true) + $timeoutSeconds;

        while (true) {
            if ($failFastPattern !== null && $failFastPattern !== '' && preg_match($failFastPattern, $buffer) === 1) {
                throw new TelnetCommandErrorException(
                    'Device returned an error response.',
                    trim($buffer),
                );
            }
            if (preg_match($promptPattern, $buffer, $matches, PREG_OFFSET_CAPTURE) === 1) {
                $output = substr($buffer, 0, $matches[0][1]);
                $output = $this->stripEchoedCommand($output, $sentCommand);

                if ($errorPattern !== null && $errorPattern !== '' && preg_match($errorPattern, $output) === 1) {
                    throw new TelnetCommandErrorException(
                        'Device returned an error response.',
                        trim($output),
                    );
                }

                return trim($output, "\r\n");
            }

            if ($pagerPattern !== null && $pagerPattern !== '' && preg_match($pagerPattern, $buffer, $pagerMatch, PREG_OFFSET_CAPTURE) === 1) {
                $buffer = substr($buffer, 0, $pagerMatch[0][1]);
                $client->write($pagerContinue);

                continue;
            }

            $remaining = $deadline - microtime(true);

            if ($remaining <= 0) {
                throw new TelnetTimeoutException("Timed out waiting for prompt matching {$promptPattern}.");
            }

            $chunk = $client->read(min(0.2, $remaining));

            if ($chunk === '' && ! $client->isConnected()) {
                throw new TelnetConnectionException('Telnet connection closed before prompt was received.');
            }

            if ($chunk !== '') {
                $buffer .= $chunk;

                if (strlen($buffer) > $maxBufferBytes) {
                    throw new TelnetBufferOverflowException(
                        "Telnet response exceeded maximum buffer size of {$maxBufferBytes} bytes.",
                    );
                }
            }
        }
    }

    private function stripEchoedCommand(string $output, ?string $sentCommand): string
    {
        if ($sentCommand === null || $sentCommand === '') {
            return $output;
        }

        $normalized = str_replace("\r\n", "\n", $output);
        $lines = explode("\n", $normalized);

        if (trim($lines[0]) === trim($sentCommand)) {
            array_shift($lines);
        }

        return implode("\n", $lines);
    }
}
