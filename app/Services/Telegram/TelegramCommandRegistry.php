<?php

namespace App\Services\Telegram;

use App\Models\Setting;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Command\BotCommand;

class TelegramCommandRegistry
{
    /**
     * @return array<int, array{command: string, description: string}>
     */
    public function allCommands(): array
    {
        return [
            ['command' => 'start', 'description' => 'Start bot and check access status'],
            ['command' => 'help', 'description' => 'Show available commands'],
            ['command' => 'olts', 'description' => 'List accessible OLTs and switches'],
            ['command' => 'olt', 'description' => 'Show device summary and PON ports'],
            ['command' => 'offline', 'description' => 'List offline ONUs on an OLT'],
            ['command' => 'onustatus', 'description' => 'List ONU status on a PON port'],
            ['command' => 'optic', 'description' => 'Check ONU optical power'],
            ['command' => 'ports', 'description' => 'List switch port status'],
            ['command' => 'alarms', 'description' => 'Show active device alarms'],
            ['command' => 'onu', 'description' => 'Search ONU by SN, MAC, or name'],
            ['command' => 'cek', 'description' => 'Check ONU status and signal by name'],
            ['command' => 'restart', 'description' => 'Restart ONU by name'],
            ['command' => 'list', 'description' => 'List ONUs with status and signal'],
            ['command' => 'reboot', 'description' => 'Reboot an ONU (requires confirmation)'],
            ['command' => 'raw', 'description' => 'Execute raw CLI command (Admin only)'],
        ];
    }

    /**
     * @return array<int, array{command: string, description: string}>
     */
    public function enabledCommands(): array
    {
        $disabled = Setting::get('bot.disabled_commands', []);
        $disabledList = is_array($disabled) ? array_map('strval', $disabled) : [];

        return array_values(array_filter(
            $this->allCommands(),
            static fn (array $item): bool => ! in_array($item['command'], $disabledList, true),
        ));
    }

    public function sync(Nutgram $bot): bool
    {
        $commands = array_map(
            static fn (array $item): BotCommand => BotCommand::make(
                command: $item['command'],
                description: $item['description'],
            ),
            $this->enabledCommands(),
        );

        return (bool) $bot->setMyCommands($commands);
    }
}
