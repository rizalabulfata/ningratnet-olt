<?php

namespace App\Services\Ops;

use App\Jobs\SyncOnuInventoryJob;
use App\Models\Setting;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Support\Facades\Schedule;
use Throwable;

class OnuSyncSchedule
{
    public const string SETTING_KEY = 'sync.onu_inventory_interval';

    public const string DEFAULT_INTERVAL = '10';

    public const int OVERLAP_LOCK_MINUTES = 15;

    /**
     * @var list<string>
     */
    public const array ALLOWED_INTERVALS = [
        'disabled',
        '5',
        '10',
        '15',
        '30',
        '60',
    ];

    /**
     * @return list<string>
     */
    public static function allowedIntervals(): array
    {
        return self::ALLOWED_INTERVALS;
    }

    public static function currentInterval(): string
    {
        try {
            $raw = Setting::get(self::SETTING_KEY, self::DEFAULT_INTERVAL);
        } catch (Throwable) {
            return self::DEFAULT_INTERVAL;
        }

        return self::normalize($raw);
    }

    public static function normalize(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) (int) $value;
        }

        if (! is_string($value)) {
            return self::DEFAULT_INTERVAL;
        }

        $trimmed = trim($value);

        return in_array($trimmed, self::ALLOWED_INTERVALS, true)
            ? $trimmed
            : self::DEFAULT_INTERVAL;
    }

    public static function cronExpression(?string $interval = null): ?string
    {
        $resolved = $interval === null
            ? self::currentInterval()
            : self::normalize($interval);

        return match ($resolved) {
            'disabled' => null,
            '5' => '*/5 * * * *',
            '10' => '*/10 * * * *',
            '15' => '*/15 * * * *',
            '30' => '*/30 * * * *',
            '60' => '0 * * * *',
            default => '*/10 * * * *',
        };
    }

    public static function register(): ?CallbackEvent
    {
        $cron = self::cronExpression();

        if ($cron === null) {
            return null;
        }

        return Schedule::job(new SyncOnuInventoryJob)
            ->cron($cron)
            ->withoutOverlapping(self::OVERLAP_LOCK_MINUTES);
    }

    /**
     * @return list<array{value: string, label: string, cron: string|null, impact: string, description: string, recommended: bool}>
     */
    public static function options(): array
    {
        return [
            [
                'value' => 'disabled',
                'label' => 'Disabled (Manual only)',
                'cron' => null,
                'impact' => 'none',
                'description' => 'Stops automatic background syncing. ONU inventory only updates when triggered manually.',
                'recommended' => false,
            ],
            [
                'value' => '5',
                'label' => 'Every 5 minutes',
                'cron' => '*/5 * * * *',
                'impact' => 'high',
                'description' => 'Highest freshness, but increases OLT Telnet/Web session load and telnet-bulk queue contention. Use only for small, fast-responding OLT fleets.',
                'recommended' => false,
            ],
            [
                'value' => '10',
                'label' => 'Every 10 minutes',
                'cron' => '*/10 * * * *',
                'impact' => 'balanced',
                'description' => 'Default schedule. Balances timely ONU status updates with safe OLT Telnet/Web polling overhead.',
                'recommended' => true,
            ],
            [
                'value' => '15',
                'label' => 'Every 15 minutes',
                'cron' => '*/15 * * * *',
                'impact' => 'moderate',
                'description' => 'Reduces polling pressure on busy OLTs while keeping inventory fresh for routine troubleshooting.',
                'recommended' => false,
            ],
            [
                'value' => '30',
                'label' => 'Every 30 minutes',
                'cron' => '*/30 * * * *',
                'impact' => 'low',
                'description' => 'Low OLT CPU and Telnet usage. Consider raising the Bot inventory stale threshold if needed.',
                'recommended' => false,
            ],
            [
                'value' => '60',
                'label' => 'Every 60 minutes',
                'cron' => '0 * * * *',
                'impact' => 'minimal',
                'description' => 'Minimal background load for large OLT fleets or rate-limited devices.',
                'recommended' => false,
            ],
        ];
    }
}
