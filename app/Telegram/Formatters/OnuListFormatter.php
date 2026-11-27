<?php

namespace App\Telegram\Formatters;

class OnuListFormatter
{
    /**
     * @param  array<int, array{id: string, name: ?string, status: ?string, rx_power: ?float}>  $items
     */
    public function formatPage(
        string $oltName,
        string $portLabel,
        array $items,
        int $page,
        int $pageSize,
        int $totalCount,
        int $offlineCount,
        bool $usedInventoryPower = false,
        string $locale = 'id',
    ): string {
        $blocks = [];

        if ($page === 1) {
            $blocks[] = __('bot.messages.list_header', [
                'olt' => $oltName,
                'port' => $portLabel,
                'total' => $totalCount,
                'offline' => $offlineCount,
            ], $locale);
        }

        $offset = ($page - 1) * $pageSize;

        foreach ($items as $index => $item) {
            $number = $offset + $index + 1;
            $name = ($item['name'] !== null && trim($item['name']) !== '') ? $item['name'] : 'NA';
            $status = $this->normalizeUpDown($item['status']);
            $redaman = OpticalReadingValidator::formatPower(
                power: $item['rx_power'],
                unitSuffix: ' dbm',
                checkWeak: true,
                isLastKnown: false,
                locale: $locale,
            );

            $blocks[] = implode("\n", [
                "{$number}. ".__('bot.labels.name', locale: $locale).": {$name}",
                __('bot.labels.status', locale: $locale).": {$status}",
                __('bot.labels.redaman', locale: $locale).": {$redaman}",
            ]);
        }

        if ($usedInventoryPower) {
            $blocks[] = __('bot.messages.last_data_suffix', locale: $locale);
        }

        return implode("\n\n", $blocks);
    }

    private function normalizeUpDown(?string $status): string
    {
        $lower = mb_strtolower(trim((string) $status));

        if (in_array($lower, ['up', 'online', 'normal', 'working', 'activated'], true)) {
            return 'Up';
        }

        if (in_array($lower, ['down', 'offline', 'los', 'dying_gasp', 'deregistered'], true)) {
            return 'Down';
        }

        return $status !== null && trim($status) !== '' ? trim($status) : 'Down';
    }
}
