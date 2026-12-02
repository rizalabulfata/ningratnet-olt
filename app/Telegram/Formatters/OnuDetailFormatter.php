<?php

namespace App\Telegram\Formatters;

use App\Domain\Olt\DTO\OpticalInfo;
use App\Models\OnuInventory;

class OnuDetailFormatter
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function format(
        OnuInventory $inventory,
        ?OpticalInfo $optical = null,
        ?string $liveStatus = null,
        bool $isLastKnown = false,
        array $extra = [],
        string $locale = 'id',
    ): string {
        $statusKey = $this->normalizeStatusKey($liveStatus ?? $inventory->status);
        $isOffline = in_array($statusKey, ['offline', 'los', 'dying_gasp'], true);

        $rxPower = $optical?->rxPower ?? $inventory->rx_power;
        $txPower = $optical?->txPower ?? $inventory->tx_power;
        $temperature = $optical?->temperature ?? (isset($extra['temperature']) ? (float) $extra['temperature'] : null);

        $name = ($inventory->name !== null && trim($inventory->name) !== '') ? $inventory->name : 'NA';
        $mac = $inventory->mac ?? $inventory->sn ?? '-';

        $rxFormatted = OpticalReadingValidator::formatPower(
            power: $rxPower,
            unitSuffix: 'dbm',
            checkWeak: true,
            isLastKnown: $isLastKnown && $rxPower !== null,
            locale: $locale,
        );

        $txFormatted = OpticalReadingValidator::formatPower(
            power: $txPower,
            unitSuffix: 'dbm',
            checkWeak: false,
            isLastKnown: $isLastKnown && $txPower !== null,
            locale: $locale,
            isTx: true,
        );

        $tempFormatted = $temperature !== null
            ? number_format($temperature, 2, '.', '').'°C'
            : '-';

        $lines = array_values(array_filter([
            $inventory->device?->name !== null ? 'OLT: '.$inventory->device->name : null,
            __('bot.labels.port', locale: $locale).': '.$inventory->onu_id,
            __('bot.labels.name', locale: $locale).': '.$name,
            __('bot.labels.status', locale: $locale).': '.__("bot.statuses.{$statusKey}", locale: $locale),
            __('bot.labels.rx_power', locale: $locale).': '.$rxFormatted,
            __('bot.labels.tx_power', locale: $locale).': '.$txFormatted,
            __('bot.labels.mac_address', locale: $locale).': '.$mac,
            __('bot.labels.temperature', locale: $locale).': '.$tempFormatted,
        ], static fn (?string $line): bool => $line !== null));

        if ($isOffline) {
            $reason = (is_string($extra['reason'] ?? null) && trim($extra['reason']) !== '')
                ? trim($extra['reason'])
                : ($optical?->reason ?? $inventory->reason);

            if ($reason !== null && trim($reason) !== '') {
                $lines[] = __('bot.labels.reason', locale: $locale).': '.trim($reason);
            }

            $offlineTime = $extra['offline_time'] ?? null;

            if (is_string($offlineTime) && $offlineTime !== '') {
                $lines[] = __('bot.labels.offline_time', locale: $locale).': '.$offlineTime;
            }
        } else {
            $onlineTime = $extra['online_time'] ?? null;
            $lines[] = __('bot.labels.online_time', locale: $locale).': '.(is_string($onlineTime) && $onlineTime !== '' ? $onlineTime : '-');
        }

        return implode("\n", $lines);
    }

    public function normalizeStatusKey(?string $status): string
    {
        $lower = mb_strtolower(trim((string) $status));

        return match (true) {
            $lower === '', $lower === '-' => 'unknown',
            str_contains($lower, 'dying'), str_contains($lower, 'power off') => 'dying_gasp',
            str_contains($lower, 'los') => 'los',
            in_array($lower, ['up', 'online', 'normal', 'working', 'activated'], true) => 'online',
            in_array($lower, ['down', 'offline', 'deregistered'], true) => 'offline',
            default => 'unknown',
        };
    }
}
