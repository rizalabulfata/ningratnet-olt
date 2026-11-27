<?php

namespace Tests\Support;

use RuntimeException;

class FakeTelnetServer
{
    private int $port = 0;

    private ?int $childPid = null;

    private int $ownerPid = 0;

    private string $banner = "Welcome to Fake OLT\r\n";

    private string $usernamePrompt = 'Username: ';

    private string $passwordPrompt = 'Password: ';

    private string $prompt = 'OLT> ';

    private string $privilegedPrompt = 'OLT# ';

    private string $expectedUsername = 'admin';

    private string $expectedPassword = 'password';

    private ?string $expectedEnablePassword = null;

    private bool $requireLogin = true;

    private int $delayMs = 0;

    private bool $dropAfterBanner = false;

    private string $pagerPrompt = ' --More-- ';

    /** @var array<string, string|array<int, string>> */
    private array $commands = [];

    /** @var array<int, string> */
    private array $dropCommands = [];

    private bool $acceptMultipleConnections = false;

    public function __destruct()
    {
        $this->stop();
    }

    public function withBanner(string $banner): self
    {
        $this->banner = $banner;

        return $this;
    }

    public function withoutLogin(string $prompt = 'OLT# '): self
    {
        $this->requireLogin = false;
        $this->prompt = $prompt;

        return $this;
    }

    public function withLoginPrompts(string $usernamePrompt, string $passwordPrompt, string $prompt = 'OLT> ', string $privilegedPrompt = 'OLT# '): self
    {
        $this->usernamePrompt = $usernamePrompt;
        $this->passwordPrompt = $passwordPrompt;
        $this->prompt = $prompt;
        $this->privilegedPrompt = $privilegedPrompt;

        return $this;
    }

    public function withCredentials(string $username, string $password, ?string $enablePassword = null): self
    {
        $this->expectedUsername = $username;
        $this->expectedPassword = $password;
        $this->expectedEnablePassword = $enablePassword;

        return $this;
    }

    /**
     * @param  string|array<int, string>  $response
     */
    public function onCommand(string $command, string|array $response): self
    {
        $this->commands[$command] = $response;

        return $this;
    }

    public function withPagerPrompt(string $pagerPrompt): self
    {
        $this->pagerPrompt = $pagerPrompt;

        return $this;
    }

    public function withDelayMs(int $delayMs): self
    {
        $this->delayMs = $delayMs;

        return $this;
    }

    public function dropAfterBanner(): self
    {
        $this->dropAfterBanner = true;

        return $this;
    }

    public function dropOnCommand(string $command): self
    {
        $this->dropCommands[] = $command;

        return $this;
    }

    public function acceptMultiple(): self
    {
        $this->acceptMultipleConnections = true;

        return $this;
    }

    public function start(): int
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);

        if (! is_resource($server)) {
            throw new RuntimeException("Failed to start FakeTelnetServer: {$errno} {$errstr}");
        }

        $name = stream_socket_get_name($server, false);

        if (! is_string($name)) {
            fclose($server);
            throw new RuntimeException('Failed to resolve FakeTelnetServer port.');
        }

        [, $port] = explode(':', $name);
        $this->port = (int) $port;

        $pid = pcntl_fork();

        if ($pid === -1) {
            fclose($server);
            throw new RuntimeException('Failed to fork FakeTelnetServer.');
        }

        if ($pid === 0) {
            $this->runLoop($server);
            fclose($server);
            exit(0);
        }

        fclose($server);
        $this->childPid = $pid;
        $this->ownerPid = posix_getpid();

        return $this->port;
    }

    public function port(): int
    {
        return $this->port;
    }

    public function stop(): void
    {
        if ($this->childPid !== null && $this->ownerPid === posix_getpid()) {
            posix_kill($this->childPid, SIGTERM);
            pcntl_waitpid($this->childPid, $status);
            $this->childPid = null;
        }
    }

    /**
     * @param  resource  $server
     */
    private function runLoop($server): void
    {
        do {
            $conn = @stream_socket_accept($server, 5);

            if (! is_resource($conn)) {
                break;
            }

            $this->handleConnection($conn);
            @fclose($conn);
        } while ($this->acceptMultipleConnections);
    }

    /**
     * @param  resource  $conn
     */
    private function handleConnection($conn): void
    {
        stream_set_timeout($conn, 5);

        if ($this->delayMs > 0) {
            usleep($this->delayMs * 1000);
        }

        @fwrite($conn, $this->banner);

        if ($this->dropAfterBanner) {
            return;
        }

        $currentPrompt = $this->prompt;

        if ($this->requireLogin) {
            @fwrite($conn, $this->usernamePrompt);
            $username = $this->readLine($conn);

            if ($username === null) {
                return;
            }

            @fwrite($conn, $this->passwordPrompt);
            $password = $this->readLine($conn);

            if ($password === null) {
                return;
            }

            if ($username !== $this->expectedUsername || $password !== $this->expectedPassword) {
                @fwrite($conn, "\r\n% Authentication failed\r\n".$this->usernamePrompt);

                return;
            }

            $currentPrompt = $this->expectedEnablePassword === null ? $this->privilegedPrompt : $this->prompt;
        }

        @fwrite($conn, "\r\n".$currentPrompt);

        while (! feof($conn)) {
            $line = $this->readLine($conn);

            if ($line === null) {
                break;
            }

            if ($line === '') {
                @fwrite($conn, $currentPrompt);

                continue;
            }

            if (in_array($line, $this->dropCommands, true)) {
                return;
            }

            if ($line === 'exit' || $line === 'quit') {
                @fwrite($conn, "Bye\r\n");

                return;
            }

            if ($line === 'enable' && $this->expectedEnablePassword !== null) {
                @fwrite($conn, $this->passwordPrompt);
                $enablePass = $this->readLine($conn);

                if ($enablePass !== $this->expectedEnablePassword) {
                    @fwrite($conn, "\r\n% Bad enable password\r\n".$currentPrompt);

                    continue;
                }

                $currentPrompt = $this->privilegedPrompt;
                @fwrite($conn, "\r\n".$currentPrompt);

                continue;
            }

            if ($this->delayMs > 0) {
                usleep($this->delayMs * 1000);
            }

            $response = $this->commands[$line] ?? "% Unknown command: {$line}\r\n";

            if (is_array($response)) {
                $totalPages = count($response);

                foreach ($response as $index => $page) {
                    @fwrite($conn, $line."\r\n".$page);

                    if ($index < $totalPages - 1) {
                        @fwrite($conn, $this->pagerPrompt);
                        $key = @fread($conn, 1);

                        if ($key === false || $key === '') {
                            return;
                        }
                    }
                }

                @fwrite($conn, "\r\n".$currentPrompt);

                continue;
            }

            @fwrite($conn, $line."\r\n".$response.(str_ends_with($response, "\n") ? '' : "\r\n").$currentPrompt);
        }
    }

    /**
     * @param  resource  $conn
     */
    private function readLine($conn): ?string
    {
        $buffer = '';

        while (! feof($conn)) {
            $char = @fread($conn, 1);

            if ($char === false || $char === '') {
                return $buffer === '' ? null : trim($buffer, "\r\n");
            }

            // Skip IAC 3-byte sequences if client sends any
            if (ord($char) === 255) {
                @fread($conn, 2);

                continue;
            }

            if ($char === "\n") {
                return trim($buffer, "\r\n");
            }

            $buffer .= $char;
        }

        return $buffer === '' ? null : trim($buffer, "\r\n");
    }
}
