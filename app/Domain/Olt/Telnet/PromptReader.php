<?php

namespace App\Domain\Olt\Telnet;

use App\Domain\Olt\Telnet\Exceptions\TelnetBufferOverflowException;
use App\Domain\Olt\Telnet\Exceptions\TelnetCommandErrorException;
use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;

class PromptReader
{
    private const int TAIL_BYTES = 1024;

    private ?string $lastMatchedPrompt = null;

    public function lastMatchedPrompt(): ?string
    {
        return $this->lastMatchedPrompt;
    }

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
        float $idleTimeoutSeconds = 0.0,
        ?float $actionDeadline = null,
        int $promptSettleMs = 0,
        ?string $exactPrompt = null,
        bool $anchorErrors = true,
    ): string {
        $this->lastMatchedPrompt = null;
        $buffer = '';
        $commandDeadline = microtime(true) + $timeoutSeconds;
        $lastDataAt = microtime(true);

        while (true) {
            $tailOffset = max(0, strlen($buffer) - self::TAIL_BYTES);
            $tail = substr($buffer, $tailOffset);

            if ($failFastPattern !== null && $failFastPattern !== '' && preg_match($failFastPattern, $tail) === 1) {
                throw new TelnetCommandErrorException(
                    'Device returned an error response.',
                    trim($buffer),
                );
            }

            $promptMatch = $this->matchPrompt($tail, $promptPattern, $exactPrompt);

            if ($promptMatch !== null) {
                if ($promptSettleMs > 0) {
                    $settleChunk = $client->read($promptSettleMs / 1000.0);

                    if ($settleChunk !== '') {
                        $buffer .= $settleChunk;
                        $lastDataAt = microtime(true);

                        if (strlen($buffer) > $maxBufferBytes) {
                            throw new TelnetBufferOverflowException(
                                "Telnet response exceeded maximum buffer size of {$maxBufferBytes} bytes.",
                            );
                        }

                        continue;
                    }
                }

                $this->lastMatchedPrompt = $promptMatch['text'];
                $output = substr($buffer, 0, $tailOffset + $promptMatch['offset']);
                $output = $this->stripEchoedCommand($output, $sentCommand);

                if ($errorPattern !== null && $errorPattern !== '' && $this->matchesError($output, $errorPattern, $anchorErrors)) {
                    throw new TelnetCommandErrorException(
                        'Device returned an error response.',
                        trim($output),
                    );
                }

                return trim($output, "\r\n");
            }

            if ($pagerPattern !== null && $pagerPattern !== '' && preg_match($pagerPattern, $tail, $pagerMatch, PREG_OFFSET_CAPTURE) === 1) {
                $buffer = substr($buffer, 0, $tailOffset + $pagerMatch[0][1]);
                $client->write($pagerContinue);
                $lastDataAt = microtime(true);

                continue;
            }

            $now = microtime(true);
            $commandRemaining = $commandDeadline - $now;
            $idleRemaining = $idleTimeoutSeconds > 0 ? ($lastDataAt + $idleTimeoutSeconds) - $now : INF;
            $actionRemaining = $actionDeadline !== null ? $actionDeadline - $now : INF;
            $remaining = min($commandRemaining, $idleRemaining, $actionRemaining);

            if ($remaining <= 0) {
                if ($actionRemaining <= 0) {
                    throw new TelnetTimeoutException('Timed out: action total deadline exceeded.');
                }

                if ($idleRemaining <= 0 && $idleRemaining <= $commandRemaining) {
                    throw new TelnetTimeoutException("Timed out: no data received for {$idleTimeoutSeconds}s (idle timeout).");
                }

                throw new TelnetTimeoutException("Timed out waiting for prompt matching {$promptPattern}.");
            }

            $chunk = $client->read(min(0.2, $remaining));

            if ($chunk === '' && ! $client->isConnected()) {
                throw new TelnetConnectionException('Telnet connection closed before prompt was received.');
            }

            if ($chunk !== '') {
                $buffer .= $chunk;
                $lastDataAt = microtime(true);

                if (strlen($buffer) > $maxBufferBytes) {
                    throw new TelnetBufferOverflowException(
                        "Telnet response exceeded maximum buffer size of {$maxBufferBytes} bytes.",
                    );
                }
            }
        }
    }

    /**
     * @return array{offset: int, text: string}|null
     */
    private function matchPrompt(string $tail, string $promptPattern, ?string $exactPrompt): ?array
    {
        if ($exactPrompt !== null && trim($exactPrompt) !== '') {
            $trimmed = trim($exactPrompt);

            if (preg_match('/^<([^>\r\n]+)>$/', $trimmed, $angleMatches) === 1) {
                $host = preg_quote($angleMatches[1], '/');
                $exactPattern = '/(?:^|\r?\n)[ \t]*(?:<'.$host.'>|\['.$host.'(?:-[^\]\r\n]*)?\])[ \t]*$/';
            } else {
                $prefix = trim((string) preg_replace('/(?:\([^)]*\))?\s*[>#]\s*$/', '', $trimmed));

                $exactPattern = $prefix !== ''
                    ? '/(?:^|\r?\n)[ \t]*'.preg_quote($prefix, '/').'(?:\([^)\r\n]*\))?[ \t]*[>#][ \t]*$/'
                    : '/(?:^|\r?\n)[ \t]*'.preg_quote($trimmed, '/').'[ \t]*$/';
            }

            if (preg_match($exactPattern, $tail, $matches, PREG_OFFSET_CAPTURE) === 1) {
                return [
                    'offset' => $matches[0][1],
                    'text' => trim($matches[0][0]),
                ];
            }

            return null;
        }

        if (preg_match($promptPattern, $tail, $matches, PREG_OFFSET_CAPTURE) === 1) {
            return [
                'offset' => $matches[0][1],
                'text' => trim($matches[0][0]),
            ];
        }

        return null;
    }

    private function matchesError(string $output, string $errorPattern, bool $anchorErrors): bool
    {
        if (! $anchorErrors) {
            return preg_match($errorPattern, $output) === 1;
        }

        $normalized = str_replace("\r\n", "\n", trim($output));

        if ($normalized === '') {
            return false;
        }

        $lines = explode("\n", $normalized);

        if (count($lines) <= 10) {
            return preg_match($errorPattern, $normalized) === 1;
        }

        $headAndTail = implode("\n", [
            ...array_slice($lines, 0, 5),
            ...array_slice($lines, -5),
        ]);

        return preg_match($errorPattern, $headAndTail) === 1;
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
