<?php

namespace App\Domain\Olt\Telnet;

use App\Domain\Olt\Telnet\Exceptions\TelnetAuthenticationException;
use App\Domain\Olt\Telnet\Exceptions\TelnetCommandErrorException;
use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Models\Device;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelnetSession
{
    private TelnetClient $client;

    private PromptReader $reader;

    private bool $authenticated = false;

    private ?string $learnedPrompt = null;

    /**
     * @param  array<string, mixed>  $loginConfig
     * @param  array<string, mixed>  $timeouts
     */
    public function __construct(
        private readonly Device $device,
        private readonly array $loginConfig = [],
        private readonly array $timeouts = [],
        ?TelnetClient $client = null,
        ?PromptReader $reader = null,
    ) {
        $this->client = $client ?? new TelnetClient;
        $this->reader = $reader ?? new PromptReader;
    }

    public function __destruct()
    {
        $this->close();
    }

    public function connect(): void
    {
        $connectTimeout = $this->timeout('connect', 5.0);
        $loginTimeout = $this->timeout('login', 10.0);

        $this->client->connect($this->device->host, $this->device->port, $connectTimeout);

        $usernamePrompt = $this->configString('username_prompt', '/(Username|Login):\s*$/i');
        $passwordPrompt = $this->configString('password_prompt', '/Password:\s*$/i');
        $promptPattern = $this->configString('prompt_pattern', '/(?:^|\r?\n)[^\r\n]*[>#]\s*$/');
        $authFailurePattern = $this->configString(
            'auth_failure_pattern',
            '/(Authentication failed|Login invalid|Login incorrect|Access denied|Bad password|% Incorrect passwd)/i',
        );

        try {
            $this->reader->readUntil($this->client, $usernamePrompt, $loginTimeout, pagerPattern: null);
            $this->client->writeLine($this->device->username);

            $this->reader->readUntil($this->client, $passwordPrompt, $loginTimeout, pagerPattern: null);
            $this->client->writeLine($this->device->password);

            $accessPrompt = $this->loginConfig['access_password_prompt'] ?? null;

            if (is_string($accessPrompt) && $accessPrompt !== '') {
                $this->performAccessVerification($accessPrompt, $loginTimeout, $authFailurePattern);
            }

            $this->reader->readUntil(
                client: $this->client,
                promptPattern: $promptPattern,
                timeoutSeconds: $loginTimeout,
                pagerPattern: null,
                failFastPattern: $authFailurePattern,
            );
        } catch (TelnetTimeoutException $e) {
            Log::warning('Telnet login timed out', [
                'device_id' => $this->device->id,
                'transcript' => $this->redactedTranscript(),
            ]);
            $this->close();

            throw new TelnetTimeoutException($e->getMessage(), previous: $e, phase: 'login');
        } catch (TelnetCommandErrorException $e) {
            Log::warning('Telnet authentication failed', [
                'device_id' => $this->device->id,
                'transcript' => $this->redactedTranscript(),
            ]);
            $this->close();

            throw new TelnetAuthenticationException(
                "Authentication failed for device {$this->device->name}.",
                previous: $e,
            );
        }

        if (is_string($this->device->enable_password) && $this->device->enable_password !== '') {
            $this->performEnable($loginTimeout, $authFailurePattern);
        }

        $this->learnedPrompt = $this->reader->lastMatchedPrompt();
        $this->authenticated = true;

        $postLogin = $this->loginConfig['post_login'] ?? [];
        if (is_array($postLogin)) {
            foreach ($postLogin as $command) {
                if (is_string($command) && trim($command) !== '') {
                    $this->run($command, useLearnedPrompt: false);
                    $this->learnedPrompt = $this->reader->lastMatchedPrompt() ?? $this->learnedPrompt;
                }
            }
        }
    }

    public function run(string $command, ?float $actionDeadline = null, bool $useLearnedPrompt = true): string
    {
        if (! $this->isAlive()) {
            throw new TelnetConnectionException('Telnet session is not connected or authenticated.');
        }

        $promptPattern = $this->configString('prompt_pattern', '/(?:^|\r?\n)[^\r\n]*[>#]\s*$/');
        $pagerPattern = $this->configString('pager_pattern', '/--More--\s*$/');
        $pagerContinue = $this->configString('pager_continue', ' ');
        $errorPattern = $this->configString(
            'error_pattern',
            '/^\s*(%\s*Invalid|%\s*Unknown|%\s*Unrecognized|%\s*Incomplete|%\s*Ambiguous|Error:\s*(?:Invalid|Unknown|Unrecognized|Command|Syntax))/im',
        );
        $commandTimeout = $this->timeout('command', 15.0);
        $idleTimeout = $this->timeout('idle', 8.0);
        $promptMode = $this->configString('prompt_mode', 'learned');
        $promptSettleMs = max(0, (int) ($this->loginConfig['prompt_settle_ms'] ?? 80));

        $discarded = $this->client->drain(0.03);

        if ($discarded !== '') {
            Log::warning('Telnet desync: drained unexpected bytes before command', [
                'device_id' => $this->device->id,
                'bytes' => strlen($discarded),
            ]);
        }

        $this->client->writeLine($command);

        return $this->reader->readUntil(
            client: $this->client,
            promptPattern: $promptPattern,
            timeoutSeconds: $commandTimeout,
            pagerPattern: $pagerPattern,
            pagerContinue: $pagerContinue,
            errorPattern: $errorPattern,
            sentCommand: $command,
            idleTimeoutSeconds: $idleTimeout,
            actionDeadline: $actionDeadline,
            promptSettleMs: $promptSettleMs,
            exactPrompt: ($useLearnedPrompt && $promptMode === 'learned') ? $this->learnedPrompt : null,
        );
    }

    public function isAlive(): bool
    {
        return $this->authenticated && $this->client->isConnected();
    }

    public function redactedTranscript(): string
    {
        return $this->client->transcript([
            $this->device->password,
            $this->device->enable_password,
        ]);
    }

    public function close(): void
    {
        $wasAuthenticated = $this->authenticated;
        $this->authenticated = false;
        $this->learnedPrompt = null;

        if ($wasAuthenticated && $this->client->isConnected()) {
            $logoutCommand = $this->configString('logout_command', 'exit');

            if ($logoutCommand !== 'none') {
                try {
                    $this->client->writeLine($logoutCommand);
                    $this->client->read(0.25);
                } catch (Throwable) {
                    // Best-effort logout before closing socket
                }
            }
        }

        $this->client->close();
    }

    private function performAccessVerification(float|string $accessPrompt, float $loginTimeout, string $authFailurePattern): void
    {
        $preAccessPattern = $this->loginConfig['pre_access_pattern'] ?? null;

        if (is_string($preAccessPattern) && $preAccessPattern !== '') {
            $this->reader->readUntil(
                client: $this->client,
                promptPattern: $preAccessPattern,
                timeoutSeconds: $loginTimeout,
                pagerPattern: null,
                failFastPattern: $authFailurePattern,
            );

            if (array_key_exists('pre_access_send', $this->loginConfig) && is_string($this->loginConfig['pre_access_send'])) {
                $delayMs = max(0, (int) ($this->loginConfig['pre_access_delay_ms'] ?? 400));

                if ($delayMs > 0) {
                    $deadline = microtime(true) + ($delayMs / 1000.0);

                    while (($remaining = $deadline - microtime(true)) > 0) {
                        $this->client->read(min(0.05, $remaining));
                    }
                }

                $this->client->writeLine($this->loginConfig['pre_access_send']);
            }
        }

        $this->reader->readUntil(
            client: $this->client,
            promptPattern: (string) $accessPrompt,
            timeoutSeconds: $loginTimeout,
            pagerPattern: null,
            failFastPattern: $authFailurePattern,
        );

        $accessPassword = (is_string($this->device->enable_password) && $this->device->enable_password !== '')
            ? $this->device->enable_password
            : $this->device->password;

        $this->client->writeLine($accessPassword);
    }

    private function performEnable(float $loginTimeout, string $authFailurePattern): void
    {
        $enableCommand = $this->configString('enable_command', 'enable');
        $enablePrompt = $this->configString('enable_prompt', '/Password:\s*$/i');
        $privilegedPrompt = $this->configString('privileged_prompt_pattern', '/(?:^|\r?\n)[^\r\n]*#\s*$/');

        try {
            $this->client->writeLine($enableCommand);
            $this->reader->readUntil($this->client, $enablePrompt, $loginTimeout, pagerPattern: null);
            $this->client->writeLine((string) $this->device->enable_password);

            $this->reader->readUntil(
                client: $this->client,
                promptPattern: $privilegedPrompt,
                timeoutSeconds: $loginTimeout,
                pagerPattern: null,
                failFastPattern: $authFailurePattern,
            );
        } catch (TelnetTimeoutException $e) {
            Log::warning('Telnet enable timed out', [
                'device_id' => $this->device->id,
                'transcript' => $this->redactedTranscript(),
            ]);
            $this->close();

            throw new TelnetTimeoutException($e->getMessage(), previous: $e, phase: 'login');
        } catch (TelnetCommandErrorException $e) {
            Log::warning('Telnet enable authentication failed', [
                'device_id' => $this->device->id,
                'transcript' => $this->redactedTranscript(),
            ]);
            $this->close();

            throw new TelnetAuthenticationException(
                "Enable authentication failed for device {$this->device->name}.",
                previous: $e,
            );
        }
    }

    private function configString(string $key, string $default): string
    {
        $value = $this->loginConfig[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : $default;
    }

    private function timeout(string $key, float $default): float
    {
        $value = $this->timeouts[$key] ?? null;

        return is_numeric($value) ? (float) $value : $default;
    }
}
