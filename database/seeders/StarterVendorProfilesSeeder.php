<?php

namespace Database\Seeders;

use App\Domain\Olt\ActionKey;
use App\Enums\ProfileActionStatus;
use App\Models\CommandProfile;
use App\Models\ProfileAction;
use Illuminate\Database\Seeder;

class StarterVendorProfilesSeeder extends Seeder
{
    /**
     * Seed starter vendor command profiles extending Generic Telnet.
     */
    public function run(): void
    {
        $this->call(GenericCommandProfileSeeder::class);

        $generic = CommandProfile::query()->where('name', 'Generic Telnet')->firstOrFail();

        $vendors = [
            [
                'name' => 'ZTE C320 (Starter)',
                'vendor' => 'ZTE',
                'description' => 'Starter template, verify against your firmware. Extends Generic Telnet for ZTE C300/C320 GPON OLTs.',
                'login' => [
                    'post_login' => ['terminal length 0'],
                ],
                'actions' => [
                    ActionKey::DeviceInfo->value => [
                        'commands' => ['show version-running'],
                        'parser' => [
                            'type' => 'regex',
                            'fields' => [
                                'hostname' => ['pattern' => '/System\s+Name\s*:\s*(?<hostname>\S+)/i', 'type' => 'string'],
                                'model' => ['pattern' => '/Hardware\s+Type\s*:\s*(?<model>\S+)/i', 'type' => 'string'],
                                'version' => ['pattern' => '/Software\s+Version\s*:\s*(?<version>\S+)/i', 'type' => 'string'],
                            ],
                        ],
                        'is_write' => false,
                        'cache_ttl' => 120,
                    ],
                    ActionKey::OnuList->value => [
                        'commands' => ['show gpon onu state gpon-olt_{port}'],
                        'parser' => [
                            'type' => 'regex_table',
                            'skip_patterns' => ['/^-+/', '/^OnuIndex/i'],
                            'pattern' => '/^(?<id>\d+\/\d+\/\d+:\d+)\s+\S+\s+\S+\s+(?<status>\S+)/m',
                        ],
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                    ActionKey::OnuOptical->value => [
                        'commands' => ['show pon power attenuation gpon-onu_{onu}'],
                        'parser' => [
                            'type' => 'regex',
                            'fields' => [
                                'rx_power' => ['pattern' => '/ONU\s+Rx\s*:\s*(?<rx_power>-?\d+(?:\.\d+)?)\s*\(dBm\)/i', 'type' => 'float'],
                                'tx_power' => ['pattern' => '/ONU\s+Tx\s*:\s*(?<tx_power>-?\d+(?:\.\d+)?)\s*\(dBm\)/i', 'type' => 'float'],
                                'olt_rx_power' => ['pattern' => '/OLT\s+Rx\s*:\s*(?<olt_rx_power>-?\d+(?:\.\d+)?)\s*\(dBm\)/i', 'type' => 'float'],
                            ],
                        ],
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                    ActionKey::OnuReboot->value => [
                        'commands' => ['configure terminal', 'pon-onu-mng gpon-onu_{onu}', 'reboot'],
                        'parser' => [],
                        'is_write' => true,
                        'cache_ttl' => 0,
                    ],
                ],
            ],
            [
                'name' => 'Huawei MA5600T (Starter)',
                'vendor' => 'Huawei',
                'description' => 'Starter template, verify against your firmware. Extends Generic Telnet for Huawei MA5600T/MA5800 OLTs.',
                'login' => [
                    'username_prompt' => '/User name:\s*$/i',
                    'password_prompt' => '/User password:\s*$/i',
                    'post_login' => ['scroll 512'],
                ],
                'actions' => [
                    ActionKey::OnuOptical->value => [
                        'commands' => ['display ont optical-info {port} {onu}'],
                        'parser' => [
                            'type' => 'regex',
                            'fields' => [
                                'rx_power' => ['pattern' => '/Rx optical power\(dBm\)\s*:\s*(?<rx_power>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                                'tx_power' => ['pattern' => '/Tx optical power\(dBm\)\s*:\s*(?<tx_power>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                                'temperature' => ['pattern' => '/Temperature\(C\)\s*:\s*(?<temperature>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                                'voltage' => ['pattern' => '/Voltage\(V\)\s*:\s*(?<voltage>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                            ],
                        ],
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                ],
            ],
            [
                'name' => 'FiberHome AN5516 (Starter)',
                'vendor' => 'FiberHome',
                'description' => 'Starter template, verify against your firmware. Extends Generic Telnet for FiberHome AN5516 OLTs.',
                'login' => [],
                'actions' => [
                    ActionKey::OnuList->value => [
                        'commands' => ['show onu authinfo pon {port}'],
                        'parser' => [
                            'type' => 'regex_table',
                            'skip_patterns' => ['/^-+/', '/^ONU_ID/i'],
                            'pattern' => '/^(?<id>\S+)\s+(?<sn>[A-Z0-9]{12,16})\s+(?<status>\S+)/m',
                        ],
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                ],
            ],
            [
                'name' => 'BDCOM GP3600 (Starter)',
                'vendor' => 'BDCOM',
                'description' => 'Starter template, verify against your firmware. Extends Generic Telnet for BDCOM GPON/EPON OLTs.',
                'login' => [],
                'actions' => [
                    ActionKey::OnuOptical->value => [
                        'commands' => ['show epon optical-transceiver-diagnosis interface {onu}'],
                        'parser' => [
                            'type' => 'regex',
                            'fields' => [
                                'rx_power' => ['pattern' => '/Received\s+Power\s*:\s*(?<rx_power>-?\d+(?:\.\d+)?)\s*dBm/i', 'type' => 'float'],
                                'tx_power' => ['pattern' => '/Transmitted\s+Power\s*:\s*(?<tx_power>-?\d+(?:\.\d+)?)\s*dBm/i', 'type' => 'float'],
                            ],
                        ],
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                ],
            ],
            [
                'name' => 'Hisfocus 4P1GM',
                'vendor' => 'Hisfocus',
                'description' => 'Profile for Hisfocus 4P1GM EPON OLTs (verified against Software V2.2.68).',
                'login' => [
                    'error_pattern' => '/(%\s*(?:\[[^\]]+\]\s*)?(?:Invalid|Unknown|Command incomplete)|Error:)/i',
                    'post_login' => ['enable', 'terminal length 0'],
                ],
                'actions' => [
                    ActionKey::DeviceInfo->value => [
                        'commands' => ['show system'],
                        'parser' => [
                            'type' => 'regex',
                            'fields' => [
                                'hostname' => ['pattern' => '/^\s*Name\s*:\s*(?<hostname>.+?)\s*$/mi', 'type' => 'string'],
                                'model' => ['pattern' => '/^\s*Model\s*:\s*(?<model>.+?)\s*$/mi', 'type' => 'string'],
                                'version' => ['pattern' => '/^\s*Software\s*:\s*(?<version>\S+)/mi', 'type' => 'string'],
                                'serial_number' => ['pattern' => '/^\s*SN\s*:\s*(?<serial_number>\S+)/mi', 'type' => 'string'],
                                'uptime' => ['pattern' => '/^\s*UpTime\s*:\s*(?<uptime>.+?)\s*$/mi', 'type' => 'string'],
                            ],
                        ],
                        'is_write' => false,
                        'cache_ttl' => 120,
                    ],
                    ActionKey::OnuList->value => [
                        'commands' => [
                            'show onu info epon 0/1 all',
                            'show onu info epon 0/2 all',
                            'show onu info epon 0/3 all',
                            'show onu info epon 0/4 all',
                        ],
                        'parser' => [
                            'type' => 'regex_table',
                            'skip_patterns' => ['/^=+/', '/^OnuId\s+MacAddress/i'],
                            'pattern' => '/^(?<id>(?<pon_port>\d+\/\d+):\d+)\s+(?<mac>[0-9a-f:]{17})\s+(?<status>\S+)\s+\S+\s+\S+\s+\S+\s+\S+\s+\S+\s+\S+\s+\S+\s+\S+\s+\S+(?:\s+(?<name>.+?))?\s*$/mi',
                        ],
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                    ActionKey::OnuOffline->value => [
                        'commands' => [
                            'show onu info epon 0/1 all',
                            'show onu info epon 0/2 all',
                            'show onu info epon 0/3 all',
                            'show onu info epon 0/4 all',
                        ],
                        'parser' => [
                            'type' => 'regex_table',
                            'skip_patterns' => ['/^=+/', '/^OnuId\s+MacAddress/i'],
                            'pattern' => '/^(?<id>(?<pon_port>\d+\/\d+):\d+)\s+(?<mac>[0-9a-f:]{17})\s+(?<status>Down)\s+\S+\s+\S+\s+\S+\s+\S+\s+\S+\s+\S+\s+\S+\s+\S+\s+\S+(?:\s+(?<name>.+?))?\s*$/mi',
                        ],
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                    ActionKey::OnuOptical->value => [
                        'commands' => ['show onu optical-ddm epon {port} {onu}'],
                        'parser' => [
                            'type' => 'regex',
                            'fields' => [
                                'rx_power' => ['pattern' => '/(?:Rx\s*Power|RxPower)\s*:\s*(?<rx_power>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                                'tx_power' => ['pattern' => '/(?:Tx\s*Power|TxPower)\s*:\s*(?<tx_power>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                                'temperature' => ['pattern' => '/Temperature\s*:\s*(?<temperature>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                                'voltage' => ['pattern' => '/Voltage\s*:\s*(?<voltage>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                                'bias_current' => ['pattern' => '/(?:TxBias|Bias\s*Current)\s*:\s*(?<bias_current>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                                'status' => ['pattern' => '/!\s*Onu\s+\d+\s+is\s+(?<status>offline)/i', 'type' => 'string'],
                            ],
                        ],
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                    ActionKey::OnuReboot->value => [
                        'commands' => [],
                        'parser' => [],
                        'is_write' => true,
                        'cache_ttl' => 0,
                        'status' => ProfileActionStatus::Unsupported->value,
                    ],
                    ActionKey::PonList->value => [
                        'commands' => [],
                        'parser' => [],
                        'is_write' => false,
                        'cache_ttl' => 0,
                        'status' => ProfileActionStatus::Unsupported->value,
                    ],
                    ActionKey::DeviceAlarms->value => [
                        'commands' => [],
                        'parser' => [],
                        'is_write' => false,
                        'cache_ttl' => 0,
                        'status' => ProfileActionStatus::Unsupported->value,
                    ],
                    ActionKey::PortList->value => [
                        'commands' => [],
                        'parser' => [],
                        'is_write' => false,
                        'cache_ttl' => 0,
                        'status' => ProfileActionStatus::Unsupported->value,
                    ],
                ],
            ],
            [
                'name' => 'Tarmoc EPON',
                'vendor' => 'Tarmoc',
                'description' => 'Profile for Tarmoc TMO-4EP-4SX-4G-OLT EPON OLTs (verified against Software V1.03.B13).',
                'timeouts' => [
                    'command' => 35,
                ],
                'login' => [
                    'prompt_pattern' => '/(?:^|\r?\n)[ \t]*(?:<[^\r\n>]+>|\[[^\r\n\]]+\]|[^\r\n]*[>#])[ \t]*$/',
                    'pager_pattern' => '/\.\.press ENTER to next line[^\r\n]*\.\.\s*$/i',
                    'pager_continue' => ' ',
                    'logout_command' => 'quit',
                    'error_pattern' => '/(%\s*Unrecognized command|%\s*Incomplete command|Error:)/i',
                    'post_login' => ['enable'],
                ],
                'actions' => [
                    ActionKey::DeviceInfo->value => [
                        'commands' => ['display version', 'display system'],
                        'parser' => [
                            'type' => 'regex',
                            'fields' => [
                                'hostname' => ['pattern' => '/^\s*system name\s*:[ \t]*(?<hostname>[^\r\n]+?)[ \t]*$/mi', 'type' => 'string'],
                                'model' => ['pattern' => '/^\s*product model\s*:\s*(?<model>.+?)\s*$/mi', 'type' => 'string'],
                                'version' => ['pattern' => '/^(?<version>V\d+\.\d+\.\S+)\s+Release\s+Software/mi', 'type' => 'string'],
                                'serial_number' => ['pattern' => '/^\s*Serial number is\s+(?<serial_number>\S+)/mi', 'type' => 'string'],
                                'uptime' => ['pattern' => '/^\s*Running time is\s+(?<uptime>.+?)\s*$/mi', 'type' => 'string'],
                            ],
                        ],
                        'is_write' => false,
                        'cache_ttl' => 120,
                    ],
                    ActionKey::OnuList->value => [
                        'commands' => ['display onu info', 'display current-config'],
                        'parser' => [
                            'type' => 'regex_table',
                            'skip_patterns' => ['/^ONU\s+Mac Address/i', '/^Total onu/i', '/^onu online/i'],
                            'pattern' => '/^\s*(?<id>(?<pon_port>\d+\/\d+\/\d+):\d+)\s+(?<mac>[0-9a-f:]{17})\s+(?:\d{2}\/\d{2}\/\d{2}\s+\d{2}:\d{2}:\d{2}|-)\s+\S+\s+\S+\s+(?<status>\S+)/mi',
                            'merge_by' => 'id',
                            'enrich_patterns' => [
                                '/^\s*interface\s+onu\s+(?<id>\d+\/\d+\/\d+:\d+)\b(?:(?!^\s*(?:quit|interface)\b)[\s\S])*?\r?\n\s*description\s+(?<name>[^\r\n]+?)\s*$/mi',
                            ],
                        ],
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                    ActionKey::OnuOffline->value => [
                        'commands' => ['display onu offline'],
                        'parser' => [
                            'type' => 'regex_table',
                            'skip_patterns' => ['/^ONU\s+Mac Address/i', '/^Total onu/i'],
                            'pattern' => '/^\s*(?<id>(?<pon_port>\d+\/\d+\/\d+):\d+)\s+(?<mac>[0-9a-f:]{17})\s+(?:\d{2}\/\d{2}\/\d{2}\s+\d{2}:\d{2}:\d{2}|-)\s+(?<reason>.+?)\s*$/mi',
                        ],
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                    ActionKey::OnuFind->value => [
                        'commands' => ['display onu info {query}'],
                        'parser' => [
                            'type' => 'regex_table',
                            'skip_patterns' => ['/^ONU\s+Mac Address/i', '/^Total onu/i', '/^onu online/i'],
                            'pattern' => '/^\s*(?<id>(?<pon_port>\d+\/\d+\/\d+):\d+)\s+(?<mac>[0-9a-f:]{17})\s+(?:\d{2}\/\d{2}\/\d{2}\s+\d{2}:\d{2}:\d{2}|-)\s+\S+\s+\S+\s+(?<status>\S+)/mi',
                        ],
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                    ActionKey::PortList->value => [
                        'commands' => ['display interface'],
                        'parser' => [
                            'type' => 'regex_table',
                            'pattern' => '/^\s*(?:10Gigabit|Gigabit)\s+Ethernet\s+(?<name>\S+)\s+current state:\s+(?<admin_status>[^,\s]+),\s+port link is\s+(?<status>\S+)/mi',
                        ],
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                    ActionKey::OnuOptical->value => [
                        'commands' => ['system-view', 'interface onu {onu_id}', 'display onu opm', 'quit', 'quit'],
                        'parser' => [
                            'type' => 'regex',
                            'fields' => [
                                'temperature' => ['pattern' => '/^\s*Temperature\s*:\s*(?<temperature>-?\d+(?:\.\d+)?)/mi', 'type' => 'float'],
                                'voltage' => ['pattern' => '/^\s*Voltage\s*:\s*(?<voltage>-?\d+(?:\.\d+)?)/mi', 'type' => 'float'],
                                'bias_current' => ['pattern' => '/^\s*Bias\s+Current\s*:\s*(?<bias_current>-?\d+(?:\.\d+)?)/mi', 'type' => 'float'],
                                'tx_power' => ['pattern' => '/^\s*TX\s+Power\s*:\s*[^\r\n(]*\(\s*(?<tx_power>-?\d+(?:\.\d+)?)\s*dBm\s*\)/mi', 'type' => 'float'],
                                'rx_power' => ['pattern' => '/^\s*RX\s+Power\s*:\s*[^\r\n(]*\(\s*(?<rx_power>-?\d+(?:\.\d+)?)\s*dBm\s*\)/mi', 'type' => 'float'],
                            ],
                        ],
                        'sample_output' => "ONU 0/2/4:20 opm information :\n      Temperature         :  49.0 Celsius\n      Voltage             :   3.36 V\n      Bias Current        :   9.0 mA\n      TX Power            :   1.593 mW (2.0238 dBm)\n      RX Power            :   0.015 mW (-17.9860 dBm)",
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                    ActionKey::OnuReboot->value => [
                        'commands' => [],
                        'parser' => [],
                        'is_write' => true,
                        'cache_ttl' => 0,
                        'status' => ProfileActionStatus::Unsupported->value,
                    ],
                    ActionKey::PonList->value => [
                        'commands' => [],
                        'parser' => [],
                        'is_write' => false,
                        'cache_ttl' => 0,
                        'status' => ProfileActionStatus::Unsupported->value,
                    ],
                    ActionKey::DeviceAlarms->value => [
                        'commands' => [],
                        'parser' => [],
                        'is_write' => false,
                        'cache_ttl' => 0,
                        'status' => ProfileActionStatus::Unsupported->value,
                    ],
                ],
            ],
            [
                'name' => 'Hisfocus 2P1G',
                'vendor' => 'Hisfocus',
                'description' => 'Profile for Hisfocus 2P1G EPON OLTs with two-stage Linux + CLI login (verified against v7.86 / v7.91).',
                'login' => [
                    'pre_access_pattern' => '/SN\s*:/i',
                    'pre_access_send' => '',
                    'pre_access_delay_ms' => 500,
                    'access_password_prompt' => '/Access Password:\s*$/i',
                    'enable_prompt' => '/Enable Password:\s*$/i',
                    'pager_pattern' => '/(?:--Press Enter--|-+\s*Press Enter Or Space To Continue\s*-+)\s*$/i',
                    'pager_continue' => ' ',
                    'error_pattern' => '/(%\s*(?:\[[^\]]+\]\s*)?(?:Invalid|Unknown|Command incomplete)|Error:)/i',
                    'post_login' => ['terminal length 0'],
                ],
                'actions' => [
                    ActionKey::DeviceInfo->value => [
                        'commands' => ['show system'],
                        'parser' => [
                            'type' => 'regex',
                            'fields' => [
                                'hostname' => ['pattern' => '/^\s*Hostname\s*:\s*(?<hostname>.+?)\s*$/mi', 'type' => 'string'],
                                'model' => ['pattern' => '/^\s*Chassis\s*:\s*(?<model>.+?)\s*$/mi', 'type' => 'string'],
                                'version' => ['pattern' => '/^\s*AppVersion\s*:\s*(?<version>\S+)/mi', 'type' => 'string'],
                                'serial_number' => ['pattern' => '/^\s*SN\s*:\s*(?<serial_number>\S+)/mi', 'type' => 'string'],
                            ],
                        ],
                        'is_write' => false,
                        'cache_ttl' => 120,
                    ],
                    ActionKey::OnuList->value => [
                        'commands' => ['configure terminal', 'epon', 'show pon 1/1 onu all', 'show pon 1/2 onu all', 'end'],
                        'parser' => [
                            'type' => 'regex_table',
                            'skip_patterns' => ['/^-+/', '/^onuId\s+onuMac/i'],
                            'pattern' => '/^\s*(?<id>(?<pon_port>\d+\/\d+(?:\/\d+)?):\d+)\s+(?<mac>[0-9a-f.:]{14,17})\s+(?<status>\S+)\s+\S+\s+\S+\s+\S+\s+\S+\s+\S+\s+(?<distance>\d+)/mi',
                            'casts' => ['distance' => 'int'],
                        ],
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                    ActionKey::OnuOptical->value => [
                        'commands' => ['configure terminal', 'epon', 'show optical-ddm onu 0/{onu_id}', 'end'],
                        'parser' => [
                            'type' => 'regex',
                            'fields' => [
                                'temperature' => ['pattern' => '/Temperature\s*:\s*(?<temperature>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                                'voltage' => ['pattern' => '/Voltage\s*:\s*(?<voltage>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                                'bias_current' => ['pattern' => '/Current\s*:\s*(?<bias_current>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                                'tx_power' => ['pattern' => '/TxPower\s*:\s*(?<tx_power>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                                'rx_power' => ['pattern' => '/RxPower\s*:\s*(?<rx_power>-?\d+(?:\.\d+)?)/i', 'type' => 'float'],
                            ],
                        ],
                        'is_write' => false,
                        'cache_ttl' => 30,
                    ],
                    ActionKey::OnuReboot->value => [
                        'commands' => [],
                        'parser' => [],
                        'is_write' => true,
                        'cache_ttl' => 0,
                        'status' => ProfileActionStatus::Unsupported->value,
                    ],
                    ActionKey::PonList->value => [
                        'commands' => [],
                        'parser' => [],
                        'is_write' => false,
                        'cache_ttl' => 0,
                        'status' => ProfileActionStatus::Unsupported->value,
                    ],
                    ActionKey::DeviceAlarms->value => [
                        'commands' => [],
                        'parser' => [],
                        'is_write' => false,
                        'cache_ttl' => 0,
                        'status' => ProfileActionStatus::Unsupported->value,
                    ],
                    ActionKey::PortList->value => [
                        'commands' => [],
                        'parser' => [],
                        'is_write' => false,
                        'cache_ttl' => 0,
                        'status' => ProfileActionStatus::Unsupported->value,
                    ],
                ],
            ],
        ];

        foreach ($vendors as $vendorData) {
            $profile = CommandProfile::query()->updateOrCreate(
                ['name' => $vendorData['name']],
                [
                    'extends_id' => $generic->id,
                    'vendor' => $vendorData['vendor'],
                    'description' => $vendorData['description'],
                    'is_system' => false,
                    'login' => $vendorData['login'],
                    'timeouts' => $vendorData['timeouts'] ?? [],
                ],
            );

            $actionStatus = str_contains($vendorData['name'], '(Starter)')
                ? ProfileActionStatus::Unverified->value
                : ProfileActionStatus::Verified->value;

            foreach ($vendorData['actions'] as $actionKey => $definition) {
                ProfileAction::query()->updateOrCreate(
                    [
                        'command_profile_id' => $profile->id,
                        'action_key' => $actionKey,
                    ],
                    [
                        'status' => $definition['status'] ?? $actionStatus,
                        ...$definition,
                    ],
                );
            }
        }
    }
}
