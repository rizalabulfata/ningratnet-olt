<?php

namespace App\Telegram\Formatters;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\Alarm;
use App\Domain\Olt\DTO\DeviceInfo;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Domain\Olt\DTO\PonPort;
use App\Domain\Olt\DTO\Port;
use App\Models\Device;

class TelegramMessageFormatter
{
    public const int MAX_LENGTH = 4096;

    public function format(Device $device, ActionResult $result): FormattedMessage
    {
        $title = '<b>'.$this->e($device->name).'</b> — '.$this->e($result->action->label());

        if (! $result->success) {
            $error = $this->e((string) ($result->error ?? 'Unknown error'));

            return new FormattedMessage("{$title}\n\n❌ {$error}");
        }

        $body = match ($result->action) {
            ActionKey::DeviceInfo => $this->formatDeviceInfo($result->data),
            ActionKey::OnuOptical => $this->formatOpticalInfo($result->data),
            ActionKey::PonList => $this->formatPonList($result->data),
            ActionKey::OnuList,
            ActionKey::OnuOffline,
            ActionKey::OnuFind => $this->formatOnuList($result->data),
            ActionKey::PortList => $this->formatPortList($result->data),
            ActionKey::DeviceAlarms => $this->formatAlarms($result->data),
            ActionKey::OnuReboot => '✅ Reboot command executed.',
            ActionKey::Raw => $this->formatRaw($result->rawOutput),
        };

        $footer = '';

        if ($result->partial) {
            $footer .= "\n\n⚠️ <i>Partial parse — some fields could not be extracted.</i>";
        }

        if ($result->cached) {
            $footer .= "\n<i>Cached {$result->ageSeconds}s ago</i>";
        }

        $fullHtml = "{$title}\n\n{$body}{$footer}";

        if (mb_strlen($fullHtml) <= self::MAX_LENGTH) {
            return new FormattedMessage($fullHtml);
        }

        $documentContent = $result->rawOutput !== null && $result->rawOutput !== ''
            ? $result->rawOutput
            : strip_tags($fullHtml);

        $maxBodyLength = self::MAX_LENGTH - mb_strlen($title) - mb_strlen($footer) - 80;
        $truncatedBody = mb_substr(strip_tags($body), 0, max(200, $maxBodyLength));
        $truncatedHtml = "{$title}\n\n<pre>".$this->e($truncatedBody)."</pre>\n<i>Output truncated; full output attached.</i>{$footer}";

        if (mb_strlen($truncatedHtml) > self::MAX_LENGTH) {
            $truncatedHtml = mb_substr($truncatedHtml, 0, self::MAX_LENGTH);
        }

        $filename = strtolower(preg_replace('/[^A-Za-z0-9_-]+/', '-', $device->name) ?? 'device')
            .'-'.str_replace('.', '-', $result->action->value).'.txt';

        return new FormattedMessage(
            html: $truncatedHtml,
            documentContent: $documentContent,
            documentFilename: $filename,
        );
    }

    private function formatDeviceInfo(mixed $data): string
    {
        $info = $data instanceof DeviceInfo
            ? $data
            : (is_array($data) ? DeviceInfo::fromArray($data) : new DeviceInfo);

        $lines = array_filter([
            $info->hostname !== null ? 'Hostname: '.$this->e($info->hostname) : null,
            $info->vendor !== null ? 'Vendor: '.$this->e($info->vendor) : null,
            $info->model !== null ? 'Model: '.$this->e($info->model) : null,
            $info->version !== null ? 'Version: '.$this->e($info->version) : null,
            $info->uptime !== null ? 'Uptime: '.$this->e($info->uptime) : null,
            $info->serialNumber !== null ? 'Serial: '.$this->e($info->serialNumber) : null,
            $info->temperature !== null ? 'Temp: '.$this->e($info->temperature) : null,
        ]);

        return $lines === [] ? '<i>No device info parsed.</i>' : '<pre>'.implode("\n", $lines).'</pre>';
    }

    private function formatOpticalInfo(mixed $data): string
    {
        $optical = $data instanceof OpticalInfo
            ? $data
            : (is_array($data) ? OpticalInfo::fromArray($data) : new OpticalInfo);

        $signalEmoji = match (true) {
            $optical->rxPower === null => '⚪',
            $optical->rxPower >= -25.0 => '🟢',
            $optical->rxPower >= -28.0 => '🟡',
            default => '🔴',
        };

        $lines = array_filter([
            $optical->onu !== null ? 'ONU: '.$this->e($optical->onu) : null,
            $optical->rxPower !== null ? "{$signalEmoji} Rx Power: {$optical->rxPower} dBm" : null,
            $optical->txPower !== null ? "Tx Power: {$optical->txPower} dBm" : null,
            $optical->oltRxPower !== null ? "OLT Rx: {$optical->oltRxPower} dBm" : null,
            $optical->temperature !== null ? "Temp: {$optical->temperature} C" : null,
            $optical->voltage !== null ? "Voltage: {$optical->voltage} V" : null,
            $optical->biasCurrent !== null ? "Bias: {$optical->biasCurrent} mA" : null,
            $optical->status !== null ? 'Status: '.$this->e($optical->status) : null,
            $optical->reason !== null && trim($optical->reason) !== '' ? 'Reason: '.$this->e(trim($optical->reason)) : null,
        ]);

        return $lines === [] ? '<i>No optical metrics parsed.</i>' : '<pre>'.implode("\n", $lines).'</pre>';
    }

    private function formatPonList(mixed $data): string
    {
        if (! is_array($data) || $data === []) {
            return '<i>No PON ports found.</i>';
        }

        $rows = [sprintf('%-10s %-8s %s', 'Port', 'Status', 'ONUs')];
        $rows[] = str_repeat('-', 30);

        foreach ($data as $item) {
            $pon = $item instanceof PonPort ? $item : (is_array($item) ? PonPort::fromArray($item) : null);

            if ($pon === null) {
                continue;
            }

            $emoji = $this->statusEmoji($pon->status);
            $onus = ($pon->onlineOnus ?? '?').'/'.($pon->totalOnus ?? '?');
            $rows[] = sprintf('%-10s %s %-6s %s', $this->e($pon->port), $emoji, $this->e((string) ($pon->status ?? '-')), $onus);
        }

        return '<pre>'.implode("\n", $rows).'</pre>';
    }

    private function formatOnuList(mixed $data): string
    {
        if (! is_array($data) || $data === []) {
            return '<i>No ONUs found.</i>';
        }

        $rows = [sprintf('%-12s %-10s %s', 'ONU', 'Status', 'SN / Name')];
        $rows[] = str_repeat('-', 38);

        foreach ($data as $item) {
            $onu = $item instanceof Onu ? $item : (is_array($item) ? Onu::fromArray($item) : null);

            if ($onu === null) {
                continue;
            }

            $emoji = $this->statusEmoji($onu->status);
            $label = $onu->name ?? $onu->sn ?? $onu->mac ?? '-';

            if ($onu->reason !== null && trim($onu->reason) !== '') {
                $label .= ' ['.trim($onu->reason).']';
            }

            $rows[] = sprintf(
                '%-12s %s %-8s %s',
                $this->e($onu->id),
                $emoji,
                $this->e((string) ($onu->status ?? '-')),
                $this->e(mb_substr($label, 0, 32)),
            );
        }

        return '<pre>'.implode("\n", $rows).'</pre>';
    }

    private function formatPortList(mixed $data): string
    {
        if (! is_array($data) || $data === []) {
            return '<i>No ports found.</i>';
        }

        $rows = [sprintf('%-12s %-8s %-8s %s', 'Port', 'Status', 'Speed', 'VLAN')];
        $rows[] = str_repeat('-', 38);

        foreach ($data as $item) {
            $port = $item instanceof Port ? $item : (is_array($item) ? Port::fromArray($item) : null);

            if ($port === null) {
                continue;
            }

            $emoji = $this->statusEmoji($port->status);
            $rows[] = sprintf(
                '%-12s %s %-6s %-8s %s',
                $this->e($port->name),
                $emoji,
                $this->e((string) ($port->status ?? '-')),
                $this->e((string) ($port->speed ?? '-')),
                $this->e((string) ($port->vlan ?? '-')),
            );
        }

        return '<pre>'.implode("\n", $rows).'</pre>';
    }

    private function formatAlarms(mixed $data): string
    {
        if (! is_array($data) || $data === []) {
            return '🟢 <i>No active alarms.</i>';
        }

        $lines = [];

        foreach ($data as $item) {
            $alarm = $item instanceof Alarm ? $item : (is_array($item) ? Alarm::fromArray($item) : null);

            if ($alarm === null) {
                continue;
            }

            $severity = strtolower((string) ($alarm->severity ?? 'info'));
            $emoji = match (true) {
                str_contains($severity, 'crit'), str_contains($severity, 'maj') => '🔴',
                str_contains($severity, 'min'), str_contains($severity, 'warn') => '🟡',
                default => 'ℹ️',
            };

            $source = $alarm->source !== null ? '['.$this->e($alarm->source).'] ' : '';
            $lines[] = "{$emoji} {$source}".$this->e($alarm->message);
        }

        return implode("\n", $lines);
    }

    private function formatRaw(?string $rawOutput): string
    {
        if ($rawOutput === null || trim($rawOutput) === '') {
            return '<i>(empty output)</i>';
        }

        return '<pre>'.$this->e($rawOutput).'</pre>';
    }

    private function statusEmoji(?string $status): string
    {
        $normalized = strtolower((string) $status);

        return match (true) {
            in_array($normalized, ['up', 'online', 'working', 'active', 'normal'], true) => '🟢',
            in_array($normalized, ['down', 'offline', 'los', 'dyinggasp', 'disable'], true) => '🔴',
            default => '🟡',
        };
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
