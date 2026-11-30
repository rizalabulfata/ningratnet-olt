<?php

namespace App\Console\Commands;

use App\Domain\Olt\Telnet\BrokerClient;
use App\Domain\Olt\Telnet\SessionPool;
use App\Domain\Olt\Telnet\TelnetSession;
use App\Models\Device;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use Throwable;

class OltBrokerCommand extends Command
{
    protected $signature = 'olt:broker {--once : Process a single request and exit}';

    protected $description = 'Run persistent OLT Telnet session broker listening on Redis';

    private bool $shouldStop = false;

    public function handle(): int
    {
        $idleTtl = (float) config('olt.broker.idle_ttl_seconds', 120);
        $pool = new SessionPool(idleTtlSeconds: $idleTtl);

        if (function_exists('pcntl_signal')) {
            pcntl_signal(SIGTERM, function (): void {
                $this->shouldStop = true;
            });
            pcntl_signal(SIGINT, function (): void {
                $this->shouldStop = true;
            });
        }

        $this->info("OLT session broker started (idle TTL {$idleTtl}s).");

        try {
            while (! $this->shouldStop) {
                if (function_exists('pcntl_signal_dispatch')) {
                    pcntl_signal_dispatch();
                }

                /** @var array<int, string>|null $item */
                $item = Redis::blpop([BrokerClient::REQUEST_QUEUE], 2);

                if (! is_array($item) || ! isset($item[1]) || ! is_string($item[1])) {
                    if ($this->option('once')) {
                        break;
                    }

                    continue;
                }

                /** @var array<string, mixed>|null $request */
                $request = json_decode($item[1], true);

                if (! is_array($request) || ! isset($request['id'])) {
                    continue;
                }

                $reply = $this->handleRequest($request, $pool);
                $replyKey = 'olt:broker:reply:'.(string) $request['id'];
                Redis::rpush($replyKey, json_encode($reply, JSON_THROW_ON_ERROR));
                Redis::expire($replyKey, 60);

                if ($this->option('once')) {
                    break;
                }
            }
        } finally {
            $pool->closeAll();
        }

        $this->info('OLT session broker stopped.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array{ok: bool, outputs?: array<int, string>, session_reused?: bool, error_class?: string, error?: string}
     */
    public function handleRequest(array $request, SessionPool $pool): array
    {
        $deviceId = (int) ($request['device_id'] ?? 0);
        $device = Device::query()->find($deviceId);

        if ($device === null) {
            return [
                'ok' => false,
                'error_class' => 'TelnetConnectionException',
                'error' => "Device #{$deviceId} not found.",
            ];
        }

        /** @var array<int, string> $commands */
        $commands = is_array($request['commands'] ?? null) ? $request['commands'] : [];
        /** @var array<string, mixed> $login */
        $login = is_array($request['login'] ?? null) ? $request['login'] : [];
        /** @var array<string, mixed> $timeouts */
        $timeouts = is_array($request['timeouts'] ?? null) ? $request['timeouts'] : [];

        $reused = $pool->hasCachedSession($device->id);
        $actionTimeout = (float) ($timeouts['action'] ?? 90.0);
        $deadline = microtime(true) + $actionTimeout;

        try {
            $outputs = $pool->withSession(
                device: $device,
                loginConfig: $login,
                timeouts: $timeouts,
                callback: static function (TelnetSession $session) use ($commands, $deadline): array {
                    $result = [];

                    foreach ($commands as $command) {
                        if (is_string($command) && trim($command) !== '') {
                            $result[] = $session->run($command, $deadline);
                        }
                    }

                    return $result;
                },
            );

            return [
                'ok' => true,
                'outputs' => $outputs,
                'session_reused' => $reused,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'error_class' => class_basename($e),
                'error' => $e->getMessage(),
            ];
        }
    }
}
