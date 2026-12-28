<?php

namespace App\Services\Ai;

class SseByteBuffer
{
    private string $buffer = '';

    /** @var list<string> */
    private array $dataLines = [];

    /**
     * Append raw bytes (possibly splitting UTF-8 characters or SSE lines)
     * and return any complete decoded SSE event payloads.
     *
     * @return list<string>
     */
    public function push(string $rawBytes): array
    {
        $this->buffer .= $rawBytes;
        $events = [];

        while (($pos = strpos($this->buffer, "\n")) !== false) {
            $line = substr($this->buffer, 0, $pos);
            $this->buffer = substr($this->buffer, $pos + 1);
            $line = rtrim($line, "\r");

            $event = $this->processLine($line);

            if ($event !== null) {
                $events[] = $event;
            }
        }

        return $events;
    }

    /**
     * Flush any trailing buffered line or data payload at EOF.
     *
     * @return list<string>
     */
    public function finish(): array
    {
        $events = [];

        if ($this->buffer !== '') {
            $line = rtrim($this->buffer, "\r");
            $this->buffer = '';

            $event = $this->processLine($line);

            if ($event !== null) {
                $events[] = $event;
            }
        }

        if ($this->dataLines !== []) {
            $events[] = implode("\n", $this->dataLines);
            $this->dataLines = [];
        }

        return $events;
    }

    private function processLine(string $line): ?string
    {
        if ($line === '') {
            if ($this->dataLines === []) {
                return null;
            }

            $payload = implode("\n", $this->dataLines);
            $this->dataLines = [];

            return $payload;
        }

        // Ignore SSE comment keep-alives
        if (str_starts_with($line, ':')) {
            return null;
        }

        if (str_starts_with($line, 'data:')) {
            $value = substr($line, 5);

            if (str_starts_with($value, ' ')) {
                $value = substr($value, 1);
            }

            $this->dataLines[] = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }

        return null;
    }
}
