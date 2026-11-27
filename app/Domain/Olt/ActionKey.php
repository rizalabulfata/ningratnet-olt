<?php

namespace App\Domain\Olt;

enum ActionKey: string
{
    case DeviceInfo = 'device.info';
    case DeviceAlarms = 'device.alarms';
    case PonList = 'pon.list';
    case OnuList = 'onu.list';
    case OnuOffline = 'onu.offline';
    case OnuOptical = 'onu.optical';
    case OnuFind = 'onu.find';
    case OnuReboot = 'onu.reboot';
    case PortList = 'port.list';
    case Raw = 'raw';

    public function isWrite(): bool
    {
        return match ($this) {
            self::OnuReboot => true,
            default => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::DeviceInfo => 'Device Info',
            self::DeviceAlarms => 'Device Alarms',
            self::PonList => 'PON Ports',
            self::OnuList => 'ONU List',
            self::OnuOffline => 'Offline ONUs',
            self::OnuOptical => 'ONU Optical Power',
            self::OnuFind => 'Find ONU',
            self::OnuReboot => 'Reboot ONU',
            self::PortList => 'Switch Ports',
            self::Raw => 'Raw Command',
        };
    }
}
