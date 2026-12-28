<?php

namespace App\Domain\Olt\Drivers;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\DeviceInfo;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Models\Device;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class HisfocusWebDriver implements OltDriver
{
    private const int ROW_STRIDE_2P1G = 18;

    private const int ROW_STRIDE_4P1GM = 22;

    /** @var array<int, string> */
    private const array OFF_REASONS_4P1GM = [
        0 => 'Other',
        1 => 'TIMEOUT',
        2 => 'ONU-init',
        3 => 'OLT-init',
        4 => 'RejectByBlackList',
        5 => 'RejectByWhiteList',
    ];

    public function supports(Device $device, ActionKey $action): bool
    {
        return in_array($action, [
            ActionKey::DeviceInfo,
            ActionKey::OnuList,
            ActionKey::OnuOffline,
            ActionKey::OnuFind,
            ActionKey::OnuOptical,
        ], true);
    }

    /**
     * @param  array<string, scalar|null>  $params
     */
    public function execute(Device $device, ActionKey $action, array $params = []): ActionResult
    {
        if (! $this->supports($device, $action)) {
            throw new ActionNotSupportedException("Action '{$action->value}' is not supported by HisfocusWebDriver.");
        }

        $start = hrtime(true);

        if ($action === ActionKey::DeviceInfo) {
            $body = $this->fetchPage($device, '/system.asp');
            $info = $this->parseDeviceInfo($device, $body);

            return new ActionResult(
                action: ActionKey::DeviceInfo,
                success: true,
                data: $info,
                durationMs: $this->elapsedMs($start),
            );
        }

        $rows = $this->fetchOnuTable($device, useCache: $action !== ActionKey::OnuList);

        $data = match ($action) {
            ActionKey::OnuList => array_map(fn (array $row): Onu => $this->toOnuDto($row), $rows),
            ActionKey::OnuOffline => array_values(array_map(
                fn (array $row): Onu => $this->toOnuDto($row),
                array_filter($rows, static fn (array $row): bool => strtolower($row['status']) !== 'up'),
            )),
            ActionKey::OnuFind => $this->filterOnus($rows, (string) ($params['query'] ?? '')),
            ActionKey::OnuOptical => $this->findOpticalInfo($rows, $params),
            default => [],
        };

        return new ActionResult(
            action: $action,
            success: true,
            data: $data,
            durationMs: $this->elapsedMs($start),
        );
    }

    private function fetchPage(Device $device, string $path): string
    {
        $url = $this->buildUrl($device, $path);
        $username = ($device->web_username !== null && $device->web_username !== '')
            ? $device->web_username
            : $device->username;
        $password = ($device->web_password !== null && $device->web_password !== '')
            ? $device->web_password
            : $device->password;

        $response = Http::timeout(10)
            ->withBasicAuth($username, $password)
            ->get($url);

        if ($response->status() === 401) {
            $response = Http::timeout(10)
                ->withBasicAuth($username, $password)
                ->get($url);
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new RuntimeException("Web authentication failed (HTTP {$response->status()}) on {$device->name}.");
        }

        if (! $response->successful()) {
            throw new RuntimeException("Web request failed (HTTP {$response->status()}) on {$device->name} for {$path}.");
        }

        return $response->body();
    }

    private function buildUrl(Device $device, string $path): string
    {
        $host = trim($device->host);
        $normalizedPath = '/'.ltrim($path, '/');

        if (str_contains($host, '://')) {
            return rtrim($host, '/').$normalizedPath;
        }

        if (str_contains($host, ':')) {
            return "http://{$host}{$normalizedPath}";
        }

        $port = $device->web_port ?? 80;

        return $port === 80
            ? "http://{$host}{$normalizedPath}"
            : "http://{$host}:{$port}{$normalizedPath}";
    }

    private function parseDeviceInfo(Device $device, string $html): DeviceInfo
    {
        if (preg_match('/var\s+sysInfo\s*=\s*new\s+Array\s*\((.*?)\)\s*;/s', $html, $matches) !== 1) {
            return new DeviceInfo(
                hostname: $device->name,
                vendor: $device->vendor ?? 'Hisfocus',
                model: $device->model,
            );
        }

        $tokens = $this->parseJsArrayTokens($matches[1]);
        $rawHostname = $this->nonEmpty($tokens[0] ?? null);
        $hostname = ($rawHostname !== null && strtolower($rawHostname) !== 'unknown')
            ? $rawHostname
            : $device->name;

        $mapped = [];

        if (preg_match('/var\s+rowName\s*=\s*new\s+Array\s*\((.*?)\)\s*;/s', $html, $rowMatches) === 1) {
            $labels = $this->parseJsArrayTokens($rowMatches[1]);

            foreach ($labels as $index => $label) {
                $key = strtolower(trim($label));
                $mapped[$key] = $this->nonEmpty($tokens[3 + $index] ?? null);
            }

            return new DeviceInfo(
                hostname: $hostname,
                vendor: $device->vendor ?? 'Hisfocus',
                model: $mapped['device model'] ?? $device->model,
                version: $mapped['software version'] ?? null,
                uptime: $mapped['run time'] ?? null,
                serialNumber: $mapped['serial number'] ?? $mapped['sn'] ?? null,
            );
        }

        return new DeviceInfo(
            hostname: $hostname,
            vendor: $device->vendor ?? 'Hisfocus',
            model: $this->nonEmpty($tokens[3] ?? null) ?? $device->model,
            version: $this->nonEmpty($tokens[4] ?? null),
            uptime: $this->nonEmpty($tokens[9] ?? null),
            serialNumber: $this->nonEmpty($tokens[7] ?? null),
        );
    }

    /**
     * @return list<array{
     *     id: string,
     *     pon_port: string,
     *     name: ?string,
     *     mac: ?string,
     *     status: string,
     *     temperature: ?float,
     *     voltage: ?float,
     *     bias_current: ?float,
     *     tx_power: ?float,
     *     rx_power: ?float,
     *     reason: ?string,
     *     distance: ?int,
     * }>
     */
    private function fetchOnuTable(Device $device, bool $useCache): array
    {
        $cacheKey = "olt:web:onutable:{$device->id}";

        if ($useCache) {
            $cached = Cache::get($cacheKey);

            if (is_array($cached)) {
                /** @var list<array{id: string, pon_port: string, name: ?string, mac: ?string, status: string, temperature: ?float, voltage: ?float, bias_current: ?float, tx_power: ?float, rx_power: ?float, reason: ?string, distance: ?int}> $cached */
                return $cached;
            }
        }

        $html = $this->fetchPage($device, '/onuAllPonOnuList.asp');
        $rows = $this->parseOnuTable($html);

        Cache::put($cacheKey, $rows, 5);

        return $rows;
    }

    /**
     * @return list<array{
     *     id: string,
     *     pon_port: string,
     *     name: ?string,
     *     mac: ?string,
     *     status: string,
     *     temperature: ?float,
     *     voltage: ?float,
     *     bias_current: ?float,
     *     tx_power: ?float,
     *     rx_power: ?float,
     *     reason: ?string,
     *     distance: ?int,
     * }>
     */
    private function parseOnuTable(string $html): array
    {
        if (preg_match('/var\s+onutable\s*=\s*new\s+Array\s*\((.*?)\)\s*;/s', $html, $matches) !== 1) {
            return [];
        }

        $tokens = $this->parseJsArrayTokens($matches[1]);
        $stride = $this->detectRowStride($html, $tokens);
        $count = count($tokens);
        $rows = [];

        for ($i = 0; $i + $stride - 1 < $count; $i += $stride) {
            $id = trim((string) ($tokens[$i] ?? ''));

            if ($id === '') {
                continue;
            }

            $ponPort = str_contains($id, ':') ? explode(':', $id, 2)[0] : $id;
            $status = trim((string) ($tokens[$i + 3] ?? ''));
            $isUp = strtolower($status) === 'up';

            if ($stride === self::ROW_STRIDE_4P1GM) {
                $rawName = $this->nonEmpty($tokens[$i + 1] ?? null);
                $name = ($rawName !== null && strtoupper($rawName) !== 'NA') ? $rawName : null;
                $rtt = $this->parseNullableFloat($tokens[$i + 10] ?? null);
                $distance = null;

                if ($rtt !== null && $rtt > 0) {
                    $calc = $rtt * 1.6393 - 157.0;
                    $distance = (int) round($calc > 157.0 ? $calc - 157.0 : 1.0);
                }

                $dyingGaspFlag = (int) ($tokens[$i + 21] ?? 0);
                $offReasonCode = (int) ($tokens[$i + 18] ?? 0);
                $reason = null;

                if (! $isUp) {
                    $reason = $dyingGaspFlag === 1
                        ? 'Dying_gasp'
                        : (self::OFF_REASONS_4P1GM[$offReasonCode] ?? (string) $offReasonCode);
                }

                $rows[] = [
                    'id' => $id,
                    'pon_port' => $ponPort,
                    'name' => $name,
                    'mac' => $this->nonEmpty($tokens[$i + 2] ?? null),
                    'status' => $status !== '' ? $status : 'unknown',
                    'temperature' => $this->parseNullableFloat($tokens[$i + 11] ?? null),
                    'voltage' => $this->parseNullableFloat($tokens[$i + 12] ?? null),
                    'bias_current' => $this->parseNullableFloat($tokens[$i + 13] ?? null),
                    'tx_power' => $this->parseNullableFloat($tokens[$i + 14] ?? null),
                    'rx_power' => $this->parseNullableFloat($tokens[$i + 15] ?? null),
                    'reason' => $reason,
                    'distance' => $distance,
                ];

                continue;
            }

            $dyingGaspFlag = (int) ($tokens[$i + 14] ?? 0);

            $rows[] = [
                'id' => $id,
                'pon_port' => $ponPort,
                'name' => $this->nonEmpty($tokens[$i + 1] ?? null),
                'mac' => $this->nonEmpty($tokens[$i + 2] ?? null),
                'status' => $status !== '' ? $status : 'unknown',
                'temperature' => $this->parseNullableFloat($tokens[$i + 7] ?? null),
                'voltage' => $this->parseNullableFloat($tokens[$i + 8] ?? null),
                'bias_current' => $this->parseNullableFloat($tokens[$i + 9] ?? null),
                'tx_power' => $this->parseNullableFloat($tokens[$i + 10] ?? null),
                'rx_power' => $this->parseNullableFloat($tokens[$i + 11] ?? null),
                'reason' => $isUp ? null : ($dyingGaspFlag === 1 ? 'Dying_gasp' : 'Timeout'),
                'distance' => $this->parseNullableInt($tokens[$i + 15] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * @param  list<string>  $tokens
     */
    private function detectRowStride(string $html, array $tokens): int
    {
        if (preg_match('/onutable\.length\s*\)?\s*\/\s*(18|22)\b/', $html, $matches) === 1) {
            return (int) $matches[1];
        }

        if (isset($tokens[22]) && preg_match('/^\d+\/\d+(?:\/\d+)?:\d+$/', $tokens[22]) === 1) {
            return self::ROW_STRIDE_4P1GM;
        }

        $count = count($tokens);

        if ($count >= self::ROW_STRIDE_4P1GM && $count % self::ROW_STRIDE_4P1GM === 0 && $count % self::ROW_STRIDE_2P1G !== 0) {
            return self::ROW_STRIDE_4P1GM;
        }

        return self::ROW_STRIDE_2P1G;
    }

    /**
     * @return list<string>
     */
    private function parseJsArrayTokens(string $raw): array
    {
        preg_match_all("/'((?:\\\\'|[^'])*)'|\"((?:\\\\\"|[^\"])*)\"|([^,\s][^,]*)/", $raw, $matches, PREG_SET_ORDER);

        $tokens = [];

        foreach ($matches as $match) {
            if ($match[1] !== '' || str_starts_with($match[0], "'")) {
                $tokens[] = str_replace("\\'", "'", $match[1]);
            } elseif (isset($match[2]) && ($match[2] !== '' || str_starts_with($match[0], '"'))) {
                $tokens[] = str_replace('\\"', '"', $match[2]);
            } else {
                $tokens[] = trim($match[3] ?? '');
            }
        }

        return $tokens;
    }

    /**
     * @param  array{id: string, pon_port: string, name: ?string, mac: ?string, status: string, temperature: ?float, voltage: ?float, bias_current: ?float, tx_power: ?float, rx_power: ?float, reason: ?string, distance: ?int}  $row
     */
    private function toOnuDto(array $row): Onu
    {
        return new Onu(
            id: $row['id'],
            ponPort: $row['pon_port'],
            mac: $row['mac'],
            name: $row['name'],
            status: $row['status'],
            rxPower: $row['rx_power'],
            txPower: $row['tx_power'],
            distance: $row['distance'],
            reason: $row['reason'],
        );
    }

    /**
     * @param  list<array{id: string, pon_port: string, name: ?string, mac: ?string, status: string, temperature: ?float, voltage: ?float, bias_current: ?float, tx_power: ?float, rx_power: ?float, reason: ?string, distance: ?int}>  $rows
     * @return list<Onu>
     */
    private function filterOnus(array $rows, string $query): array
    {
        $needle = mb_strtolower(trim($query));

        if ($needle === '') {
            return array_map(fn (array $row): Onu => $this->toOnuDto($row), $rows);
        }

        $matched = [];

        foreach ($rows as $row) {
            $haystack = mb_strtolower(implode(' ', array_filter([
                $row['id'],
                $row['name'] ?? '',
                $row['mac'] ?? '',
            ])));

            if (str_contains($haystack, $needle)) {
                $matched[] = $this->toOnuDto($row);
            }
        }

        return $matched;
    }

    /**
     * @param  list<array{id: string, pon_port: string, name: ?string, mac: ?string, status: string, temperature: ?float, voltage: ?float, bias_current: ?float, tx_power: ?float, rx_power: ?float, reason: ?string, distance: ?int}>  $rows
     * @param  array<string, scalar|null>  $params
     */
    private function findOpticalInfo(array $rows, array $params): OpticalInfo
    {
        $target = isset($params['onu_id']) && is_scalar($params['onu_id']) && (string) $params['onu_id'] !== ''
            ? (string) $params['onu_id']
            : (isset($params['onu']) && is_scalar($params['onu']) ? (string) $params['onu'] : '');

        foreach ($rows as $row) {
            if ($target !== '' && $row['id'] === $target) {
                return new OpticalInfo(
                    onu: $row['id'],
                    rxPower: $row['rx_power'],
                    txPower: $row['tx_power'],
                    temperature: $row['temperature'],
                    voltage: $row['voltage'],
                    biasCurrent: $row['bias_current'],
                    status: $row['status'],
                    reason: $row['reason'],
                );
            }
        }

        return new OpticalInfo(onu: $target !== '' ? $target : null);
    }

    private function nonEmpty(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return ($trimmed === '' || $trimmed === '--') ? null : $trimmed;
    }

    private function parseNullableFloat(?string $value): ?float
    {
        $clean = $this->nonEmpty($value);

        return ($clean !== null && is_numeric($clean)) ? (float) $clean : null;
    }

    private function parseNullableInt(?string $value): ?int
    {
        $clean = $this->nonEmpty($value);

        return ($clean !== null && is_numeric($clean)) ? (int) $clean : null;
    }

    private function elapsedMs(int $startNs): int
    {
        return (int) round((hrtime(true) - $startNs) / 1_000_000);
    }
}
