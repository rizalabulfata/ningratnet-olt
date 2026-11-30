<?php

namespace Database\Seeders;

use App\Domain\Olt\ActionKey;
use App\Enums\ProfileActionStatus;
use App\Models\CommandProfile;
use App\Models\ProfileAction;
use Illuminate\Database\Seeder;

class GenericCommandProfileSeeder extends Seeder
{
    /**
     * Seed the system Generic Telnet command profile (template to verify per device).
     */
    public function run(): void
    {
        $profile = CommandProfile::query()->updateOrCreate(
            ['name' => 'Generic Telnet'],
            [
                'vendor' => 'Generic',
                'description' => 'System template profile using common Cisco-like CLI commands. Verify commands and parsers per device/firmware before production use.',
                'is_system' => true,
                'login' => [
                    'username_prompt' => '/(Username|Login):\s*$/i',
                    'password_prompt' => '/Password:\s*$/i',
                    'prompt_pattern' => '/(?:^|\r?\n)[^\r\n]*[>#]\s*$/',
                    'privileged_prompt_pattern' => '/(?:^|\r?\n)[^\r\n]*#\s*$/',
                    'enable_command' => 'enable',
                    'enable_prompt' => '/Password:\s*$/i',
                    'pager_pattern' => '/--More--\s*$/',
                    'pager_continue' => ' ',
                    'error_pattern' => '/(%\s*Invalid|%\s*Unknown|Error:)/i',
                    'post_login' => ['terminal length 0'],
                ],
                'timeouts' => [
                    'connect' => 5,
                    'login' => 10,
                    'command' => 15,
                ],
            ],
        );

        $actions = [
            ActionKey::DeviceInfo->value => [
                'commands' => ['show version'],
                'parser' => [
                    'type' => 'regex',
                    'fields' => [
                        'hostname' => ['pattern' => '/^hostname\s+(?<hostname>\S+)/mi', 'type' => 'string'],
                        'model' => ['pattern' => '/Model\s*:\s*(?<model>\S+)/i', 'type' => 'string'],
                        'version' => ['pattern' => '/Version\s+(?<version>[^\s,]+)/i', 'type' => 'string'],
                        'uptime' => ['pattern' => '/uptime is\s+(?<uptime>.+)$/mi', 'type' => 'string'],
                    ],
                ],
                'is_write' => false,
                'cache_ttl' => 120,
            ],
            ActionKey::DeviceAlarms->value => [
                'commands' => ['show alarms'],
                'parser' => [
                    'type' => 'lines',
                    'pattern' => '/^(?<occurred_at>\S+\s+\S+)\s+\[(?<severity>\w+)\]\s+(?<source>\S+)\s+(?<message>.+)$/',
                ],
                'is_write' => false,
                'cache_ttl' => 30,
            ],
            ActionKey::PonList->value => [
                'commands' => ['show pon ports'],
                'parser' => [
                    'type' => 'column',
                    'mode' => 'whitespace',
                    'header_pattern' => '/^Port\s+Status/i',
                    'skip_patterns' => ['/^-+/'],
                    'columns' => ['port', 'status', 'online_onus', 'total_onus'],
                    'casts' => ['online_onus' => 'int', 'total_onus' => 'int'],
                ],
                'is_write' => false,
                'cache_ttl' => 60,
            ],
            ActionKey::OnuList->value => [
                'commands' => ['show onu status {port}'],
                'parser' => [
                    'type' => 'regex_table',
                    'pattern' => '/^(?<id>\S+)\s+(?<sn>\S+)\s+(?<status>\S+)(?:\s+(?<name>.+))?$/m',
                ],
                'is_write' => false,
                'cache_ttl' => 30,
            ],
            ActionKey::OnuOffline->value => [
                'commands' => ['show onu offline'],
                'parser' => [
                    'type' => 'regex_table',
                    'pattern' => '/^(?<id>\S+)\s+(?<sn>\S+)\s+(?<status>offline|LOS|DyingGasp)(?:\s+(?<reason>.+))?$/mi',
                ],
                'is_write' => false,
                'cache_ttl' => 30,
            ],
            ActionKey::OnuOptical->value => [
                'commands' => ['show onu optical {onu}'],
                'parser' => [
                    'type' => 'regex',
                    'fields' => [
                        'rx_power' => ['pattern' => '/Rx(?:\s+Power)?:\s*(?<rx_power>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                        'tx_power' => ['pattern' => '/Tx(?:\s+Power)?:\s*(?<tx_power>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                        'temperature' => ['pattern' => '/Temp(?:erature)?:\s*(?<temperature>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                    ],
                ],
                'is_write' => false,
                'cache_ttl' => 30,
            ],
            ActionKey::OnuFind->value => [
                'commands' => ['show onu find {query}'],
                'parser' => [
                    'type' => 'regex_table',
                    'pattern' => '/^(?<id>\S+)\s+(?<sn>\S+)\s+(?<status>\S+)(?:\s+(?<name>.+))?$/m',
                ],
                'is_write' => false,
                'cache_ttl' => 30,
            ],
            ActionKey::OnuReboot->value => [
                'commands' => ['reboot onu {onu}'],
                'parser' => [],
                'is_write' => true,
                'cache_ttl' => 0,
            ],
            ActionKey::PortList->value => [
                'commands' => ['show interfaces status'],
                'parser' => [
                    'type' => 'column',
                    'mode' => 'whitespace',
                    'header_pattern' => '/^Port\s+Status/i',
                    'skip_patterns' => ['/^-+/'],
                    'columns' => ['name', 'status', 'speed', 'duplex', 'vlan'],
                ],
                'is_write' => false,
                'cache_ttl' => 30,
            ],
        ];

        foreach ($actions as $actionKey => $definition) {
            ProfileAction::query()->updateOrCreate(
                [
                    'command_profile_id' => $profile->id,
                    'action_key' => $actionKey,
                ],
                [
                    'status' => ProfileActionStatus::Unverified->value,
                    ...$definition,
                ],
            );
        }
    }
}
