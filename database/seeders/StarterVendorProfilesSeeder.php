<?php

namespace Database\Seeders;

use App\Domain\Olt\ActionKey;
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
                    'timeouts' => [],
                ],
            );

            foreach ($vendorData['actions'] as $actionKey => $definition) {
                ProfileAction::query()->updateOrCreate(
                    [
                        'command_profile_id' => $profile->id,
                        'action_key' => $actionKey,
                    ],
                    $definition,
                );
            }
        }
    }
}
