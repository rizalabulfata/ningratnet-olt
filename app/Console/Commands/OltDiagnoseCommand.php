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
        {--raw= : Optional raw CLI command}';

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

        if (is_string($rawCommand) && trim($rawCommand) !== '') {
            $commands = [trim($rawCommand)];
        } else {
            $actionKey = ActionKey::tryFrom((string) $this->option('action'));

            if ($actionKey === null) {
                $this->error("Invalid action key '{$this->option('action')}'.");

                return self::FAILURE;
            }

            $profileAction = $resolved?->action($actionKey);

            if ($profileAction === null) {
                $this->error("Action '{$actionKey->value}' is not mapped on device '{$device->name}'.");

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

        try {
            $session->connect();
            $connectMs = (int) round((hrtime(true) - $connectStart) / 1_000_000);
            $this->info("Connected & authenticated in {$connectMs} ms.");

            $execStart = hrtime(true);
            foreach ($commands as $cmd) {
                if (is_string($cmd) && trim($cmd) !== '') {
                    $output = $session->run($cmd);
                    $this->line("--- Command: {$cmd} ---");
                    $this->line($output);
                }
            }
            $execMs = (int) round((hrtime(true) - $execStart) / 1_000_000);
            $this->info("Executed commands in {$execMs} ms.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Diagnostic failed ('.class_basename($e)."): {$e->getMessage()}");

            return self::FAILURE;
        } finally {
            $this->line('--- Redacted Transcript ---');
            $this->line($session->redactedTranscript());
            $session->close();
        }
    }
}
