<?php

namespace App\Console\Commands;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Domain\Olt\Telnet\TelnetSession;
use App\Models\Device;
use Illuminate\Console\Command;
use Throwable;

class OltDiagnoseCommand extends Command
{
    protected $signature = 'olt:diagnose
        {device : Device ID or name}
        {--action=device.info : Action key to execute}
        {--raw= : Optional raw CLI command}
        {--readonly : Reject write or raw commands}
        {--json : Output JSON}';

    protected $description = 'Run a diagnostic Telnet session against an OLT and print timings and redacted transcript';

    public function handle(ProfileResolver $profileResolver): int
    {
        $identifier = (string) $this->argument('device');

        $device = ctype_digit($identifier)
            ? Device::query()->find((int) $identifier)
            : Device::query()->where('name', $identifier)->first();

        if ($device === null) {
            $this->error("Device '{$identifier}' not found.");

            return self::FAILURE;
        }

        $resolved = $profileResolver->resolveForDevice($device);
        $rawCommand = $this->option('raw');
        $readonly = (bool) $this->option('readonly');
        $json = (bool) $this->option('json');

        if (is_string($rawCommand) && trim($rawCommand) !== '') {
            if ($readonly) {
                $error = 'Raw commands are disabled in --readonly mode.';
                $json
                    ? $this->line(json_encode(['ok' => false, 'error' => $error], JSON_THROW_ON_ERROR))
                    : $this->error($error);

                return self::FAILURE;
            }

            $commands = [trim($rawCommand)];
        } else {
            $actionKey = ActionKey::tryFrom((string) $this->option('action'));

            if ($actionKey === null) {
                $error = "Invalid action key '{$this->option('action')}'.";
                $json
                    ? $this->line(json_encode(['ok' => false, 'error' => $error], JSON_THROW_ON_ERROR))
                    : $this->error($error);

                return self::FAILURE;
            }

            if ($readonly && $actionKey->isWrite()) {
                $error = "Action '{$actionKey->value}' is a write action and is blocked in --readonly mode.";
                $json
                    ? $this->line(json_encode(['ok' => false, 'error' => $error], JSON_THROW_ON_ERROR))
                    : $this->error($error);

                return self::FAILURE;
            }

            $profileAction = $resolved?->action($actionKey);

            if ($profileAction === null) {
                $error = "Action '{$actionKey->value}' is not mapped on device '{$device->name}'.";
                $json
                    ? $this->line(json_encode(['ok' => false, 'error' => $error], JSON_THROW_ON_ERROR))
                    : $this->error($error);

                return self::FAILURE;
            }

            $commands = $profileAction->commands;
        }

        $session = new TelnetSession(
            device: $device,
            loginConfig: $resolved?->login ?? [],
            timeouts: $resolved?->timeouts ?? [],
        );

        $connectStart = hrtime(true);
        $connectMs = null;
        $execMs = null;
        $outputs = [];

        try {
            $session->connect();
            $connectMs = (int) round((hrtime(true) - $connectStart) / 1_000_000);

            if (! $json) {
                $this->info("Connected & authenticated in {$connectMs} ms.");
            }

            $execStart = hrtime(true);
            foreach ($commands as $cmd) {
                if (is_string($cmd) && trim($cmd) !== '') {
                    $output = $session->run($cmd);
                    $outputs[$cmd] = $output;

                    if (! $json) {
                        $this->line("--- Command: {$cmd} ---");
                        $this->line($output);
                    }
                }
            }
            $execMs = (int) round((hrtime(true) - $execStart) / 1_000_000);

            if ($json) {
                $this->line(json_encode([
                    'ok' => true,
                    'connect_ms' => $connectMs,
                    'exec_ms' => $execMs,
                    'outputs' => $outputs,
                    'redacted_transcript' => $session->redactedTranscript(),
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            } else {
                $this->info("Executed commands in {$execMs} ms.");
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            if ($json) {
                $this->line(json_encode([
                    'ok' => false,
                    'connect_ms' => $connectMs,
                    'exec_ms' => $execMs,
                    'error_class' => class_basename($e),
                    'error' => $e->getMessage(),
                    'redacted_transcript' => $session->redactedTranscript(),
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            } else {
                $this->error('Diagnostic failed ('.class_basename($e)."): {$e->getMessage()}");
            }

            return self::FAILURE;
        } finally {
            if (! $json) {
                $this->line('--- Redacted Transcript ---');
                $this->line($session->redactedTranscript());
            }
            $session->close();
        }
    }
}
