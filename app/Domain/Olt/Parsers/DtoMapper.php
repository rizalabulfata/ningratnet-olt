<?php

namespace App\Domain\Olt\Parsers;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\DTO\ActionResult;
use App\Domain\Olt\DTO\Alarm;
use App\Domain\Olt\DTO\DeviceInfo;
use App\Domain\Olt\DTO\Onu;
use App\Domain\Olt\DTO\OpticalInfo;
use App\Domain\Olt\DTO\PonPort;
use App\Domain\Olt\DTO\Port;

class DtoMapper
{
    /**
     * @param  array<int|string, mixed>  $parsed
     * @param  array<string, scalar|null>  $params
     */
    public function map(ActionKey $action, array $parsed, string $rawOutput = '', int $durationMs = 0, array $params = []): ActionResult
    {
        return match ($action) {
            ActionKey::DeviceInfo => $this->mapDeviceInfo($parsed, $rawOutput, $durationMs),
            ActionKey::OnuOptical => $this->mapOpticalInfo($parsed, $rawOutput, $durationMs, $params),
            ActionKey::PonList => $this->mapList($action, $parsed, $rawOutput, $durationMs, static fn (array $row): PonPort => PonPort::fromArray($row), 'port'),
            ActionKey::OnuList,
            ActionKey::OnuOffline,
            ActionKey::OnuFind => $this->mapList($action, $parsed, $rawOutput, $durationMs, static fn (array $row): Onu => Onu::fromArray($row), 'id'),
            ActionKey::PortList => $this->mapList($action, $parsed, $rawOutput, $durationMs, static fn (array $row): Port => Port::fromArray($row), 'name'),
            ActionKey::DeviceAlarms => $this->mapList($action, $parsed, $rawOutput, $durationMs, static fn (array $row): Alarm => Alarm::fromArray($row), 'message'),
            ActionKey::OnuReboot,
            ActionKey::Raw => new ActionResult(
                action: $action,
                success: true,
                data: $parsed,
                partial: false,
                rawOutput: $rawOutput,
                durationMs: $durationMs,
            ),
        };
    }

    /**
     * @param  array<int|string, mixed>  $parsed
     */
    private function mapDeviceInfo(array $parsed, string $rawOutput, int $durationMs): ActionResult
    {
        /** @var array<string, mixed> $assoc */
        $assoc = $this->firstAssociativeRow($parsed);
        $dto = DeviceInfo::fromArray($assoc);

        $partial = $dto->hostname === null && $dto->model === null && $dto->version === null;

        return new ActionResult(
            action: ActionKey::DeviceInfo,
            success: true,
            data: $dto,
            partial: $partial,
            rawOutput: $partial ? $rawOutput : null,
            durationMs: $durationMs,
        );
    }

    /**
     * @param  array<int|string, mixed>  $parsed
     * @param  array<string, scalar|null>  $params
     */
    private function mapOpticalInfo(array $parsed, string $rawOutput, int $durationMs, array $params = []): ActionResult
    {
        /** @var array<string, mixed> $assoc */
        $assoc = $this->findOpticalRow($parsed, $params);
        $dto = OpticalInfo::fromArray($assoc);

        $partial = $dto->rxPower === null && $dto->txPower === null;

        return new ActionResult(
            action: ActionKey::OnuOptical,
            success: true,
            data: $dto,
            partial: $partial,
            rawOutput: $partial ? $rawOutput : null,
            durationMs: $durationMs,
        );
    }

    /**
     * @template TDto
     *
     * @param  array<int|string, mixed>  $parsed
     * @param  callable(array<string, mixed>): TDto  $factory
     */
    private function mapList(
        ActionKey $action,
        array $parsed,
        string $rawOutput,
        int $durationMs,
        callable $factory,
        string $requiredField,
    ): ActionResult {
        $items = [];
        $partial = false;

        foreach ($parsed as $row) {
            if (! is_array($row)) {
                $partial = true;

                continue;
            }

            /** @var array<string, mixed> $assoc */
            $assoc = $row;

            if ($action === ActionKey::OnuOffline && (! isset($assoc['status']) || trim((string) $assoc['status']) === '')) {
                $assoc['status'] = 'Offline';
            }

            $value = $assoc[$requiredField] ?? null;

            if (! is_scalar($value) || trim((string) $value) === '') {
                $partial = true;

                continue;
            }

            $items[] = $factory($assoc);
        }

        if ($items === [] && trim($rawOutput) !== '') {
            $partial = true;
        }

        return new ActionResult(
            action: $action,
            success: true,
            data: $items,
            partial: $partial,
            rawOutput: $partial ? $rawOutput : null,
            durationMs: $durationMs,
        );
    }

    /**
     * @param  array<int|string, mixed>  $parsed
     * @param  array<string, scalar|null>  $params
     * @return array<string, mixed>
     */
    private function findOpticalRow(array $parsed, array $params): array
    {
        $target = isset($params['onu_id']) && is_scalar($params['onu_id']) && (string) $params['onu_id'] !== ''
            ? (string) $params['onu_id']
            : (isset($params['onu']) && is_scalar($params['onu']) ? (string) $params['onu'] : null);

        if ($target !== null && isset($parsed[0]) && is_array($parsed[0])) {
            foreach ($parsed as $row) {
                if (is_array($row) && isset($row['onu']) && (string) $row['onu'] === $target) {
                    /** @var array<string, mixed> $row */
                    return $row;
                }
            }

            return [];
        }

        return $this->firstAssociativeRow($parsed);
    }

    /**
     * @param  array<int|string, mixed>  $parsed
     * @return array<string, mixed>
     */
    private function firstAssociativeRow(array $parsed): array
    {
        if (isset($parsed[0]) && is_array($parsed[0])) {
            /** @var array<string, mixed> $first */
            $first = $parsed[0];

            return $first;
        }

        /** @var array<string, mixed> $parsed */
        return $parsed;
    }
}
