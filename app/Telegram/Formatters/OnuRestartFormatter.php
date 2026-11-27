<?php

namespace App\Telegram\Formatters;

use App\Models\OnuInventory;

class OnuRestartFormatter
{
    public function formatSuccess(OnuInventory $inventory, string $locale = 'id'): string
    {
        $name = ($inventory->name !== null && trim($inventory->name) !== '') ? $inventory->name : 'NA';

        return implode("\n", [
            __('bot.labels.port', locale: $locale).': '.$inventory->onu_id,
            __('bot.labels.name', locale: $locale).': '.$name,
            __('bot.labels.status', locale: $locale).': '.__('bot.statuses.restart_success', locale: $locale),
        ]);
    }

    public function formatFailure(OnuInventory $inventory, string $reason, string $locale = 'id'): string
    {
        $name = ($inventory->name !== null && trim($inventory->name) !== '') ? $inventory->name : 'NA';

        return implode("\n", [
            __('bot.labels.port', locale: $locale).': '.$inventory->onu_id,
            __('bot.labels.name', locale: $locale).': '.$name,
            __('bot.labels.status', locale: $locale).': '.__('bot.statuses.restart_failed', locale: $locale),
            __('bot.labels.reason', locale: $locale).': '.$reason,
        ]);
    }
}
