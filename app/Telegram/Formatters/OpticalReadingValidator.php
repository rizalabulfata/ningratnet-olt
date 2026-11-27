<?php

namespace App\Telegram\Formatters;

use App\Models\Setting;

class OpticalReadingValidator
{
    public static function isPlausible(?float $power, bool $isTx = false): bool
    {
        $max = $isTx ? 10.0 : 0.0;

        return $power !== null && $power <= $max && $power >= -40.0;
    }

    public static function formatPower(
        ?float $power,
        string $unitSuffix = 'dbm',
        bool $checkWeak = false,
        bool $isLastKnown = false,
        string $locale = 'id',
        bool $isTx = false,
    ): string {
        if ($power === null) {
            return '-';
        }

        if (! self::isPlausible($power, $isTx)) {
            return 'N/A ⚠️';
        }

        $formatted = number_format($power, 2, '.', '').$unitSuffix;

        if ($checkWeak) {
            $threshold = (float) Setting::get('bot.rx_warn_threshold_dbm', -27);

            if ($power < $threshold) {
                $formatted .= ' ⚠️';
            }
        }

        if ($isLastKnown) {
            $formatted .= ' '.__('bot.messages.last_data_suffix', locale: $locale);
        }

        return $formatted;
    }
}
