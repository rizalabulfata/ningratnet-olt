<?php

namespace App\Domain\Olt\Telnet;

use App\Domain\Olt\Telnet\Exceptions\TelnetAuthenticationException;
use App\Domain\Olt\Telnet\Exceptions\TelnetCommandErrorException;
use App\Domain\Olt\Telnet\Exceptions\TelnetConnectionException;
use App\Domain\Olt\Telnet\Exceptions\TelnetException;
use App\Domain\Olt\Telnet\Exceptions\TelnetTimeoutException;
use App\Models\Device;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

class BrokerClient
{
    public const string REQUEST_QUEUE = 'olt:broker:requests';

    /**
     * @param  array<int, string>  $commands
     * @param  array<string, mixed>  $loginConfig
     * @param  array<string, mixed>  $timeouts
     * @return array{outputs: array<int, string>, session_reused: bool}
     */
    public function execute(
        Device $device,
        array $commands,
        array $loginConfig,
        array $timeouts,
        ?float $timeoutSeconds = null,
    ): array {
        $id = (string) Str::uuid();
        $replyKey = "olt:broker:reply:{$id}";
        $waitSeconds = max(5, (int) ceil($timeoutSeconds ?? (float) config('olt.broker.request_timeout_seconds', 90)));

        $payload = json_encode([
            'id' => $id,
            'device_id' => $device->id,
            'commands' => $commands,
            'login' => $loginConfig,
            'timeouts' => $timeouts,
        ], JSON_THROW_ON_ERROR);

        Redis::rpush(self::REQUEST_QUEUE, $payload);

        /** @var array<int, string>|null $response */
        $response = Redis::blpop([$replyKey], $waitSeconds);

        if (! is_array($response) || ! isset($response[1]) || ! is_string($response[1])) {
            throw new TelnetTimeoutException(
                'Timed out waiting for OLT session broker reply.',
                phase: 'command',
            );
        }

        /** @var array{ok?: bool, outputs?: array<int, string>, session_reused?: bool, error_class?: string, error?: string} $decoded */
        $decoded = json_decode($response[1], true, 512, JSON_THROW_ON_ERROR);

        if (! ($decoded['ok'] ?? false)) {
            $message = (string) ($decoded['error'] ?? 'Broker execution failed.');
            $errorClass = (string) ($decoded['error_class'] ?? '');

            throw match ($errorClass) {
                'TelnetAuthenticationException' => new TelnetAuthenticationException($message),
                'TelnetConnectionException' => new TelnetConnectionException($message),
                'TelnetCommandErrorException' => new TelnetCommandErrorException($message),
                'TelnetTimeoutException' => new TelnetTimeoutException($message, phase: 'command'),
                default => new TelnetException($message),
            };
        }

        return [
            'outputs' => array_values(array_map(
                static fn (mixed $v): string => is_string($v) ? $v : '',
                is_array($decoded['outputs'] ?? null) ? $decoded['outputs'] : [],
            )),
            'session_reused' => (bool) ($decoded['session_reused'] ?? false),
        ];
    }
}
