<?php

namespace App\Services;

use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\DeviceGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DeviceCsvImportService
{
    /**
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     errors: array<int, array{row: int, errors: array<int, string>}>,
     *     valid_count: int
     * }
     */
    public function preview(string $csvContent): array
    {
        $lines = preg_split('/\r?\n/', trim($csvContent)) ?: [];

        if (count($lines) < 2) {
            return [
                'rows' => [],
                'errors' => [['row' => 1, 'errors' => ['CSV must include a header row and at least one data row.']]],
                'valid_count' => 0,
            ];
        }

        $header = str_getcsv((string) array_shift($lines));
        $header = array_map(static fn (?string $col): string => strtolower(trim((string) $col)), $header);

        $existingNames = Device::query()->pluck('name')->map(static fn (string $n): string => strtolower($n))->all();
        $existingHosts = Device::query()
            ->get(['host', 'port'])
            ->map(static fn (Device $d): string => strtolower($d->host).':'.$d->port)
            ->all();

        $seenNames = [];
        $seenHosts = [];
        $rows = [];
        $errors = [];
        $validCount = 0;

        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }

            $rowNumber = $index + 2;
            $values = str_getcsv($line);
            $assoc = [];

            foreach ($header as $colIndex => $colName) {
                if ($colName !== '') {
                    $assoc[$colName] = isset($values[$colIndex]) ? trim((string) $values[$colIndex]) : '';
                }
            }

            $port = ($assoc['port'] ?? '') !== '' ? (int) $assoc['port'] : 23;
            $type = ($assoc['type'] ?? '') !== '' ? strtolower((string) $assoc['type']) : DeviceType::Olt->value;
            $maxSessions = ($assoc['max_sessions'] ?? '') !== '' ? (int) $assoc['max_sessions'] : 1;

            $normalized = [
                'name' => (string) ($assoc['name'] ?? ''),
                'host' => (string) ($assoc['host'] ?? ''),
                'port' => $port,
                'type' => $type,
                'vendor' => ($assoc['vendor'] ?? '') !== '' ? (string) $assoc['vendor'] : null,
                'model' => ($assoc['model'] ?? '') !== '' ? (string) $assoc['model'] : null,
                'username' => (string) ($assoc['username'] ?? ''),
                'password' => (string) ($assoc['password'] ?? ''),
                'enable_password' => ($assoc['enable_password'] ?? '') !== '' ? (string) $assoc['enable_password'] : null,
                'group' => ($assoc['group'] ?? '') !== '' ? (string) $assoc['group'] : null,
                'max_sessions' => $maxSessions,
            ];

            $validator = Validator::make($normalized, [
                'name' => ['required', 'string', 'max:120'],
                'host' => ['required', 'string', 'max:255'],
                'port' => ['required', 'integer', 'min:1', 'max:65535'],
                'type' => ['required', Rule::enum(DeviceType::class)],
                'username' => ['required', 'string', 'max:120'],
                'password' => ['required', 'string', 'max:255'],
                'max_sessions' => ['required', 'integer', 'min:1', 'max:20'],
            ]);

            $rowErrors = $validator->errors()->all();
            $nameKey = strtolower($normalized['name']);
            $hostKey = strtolower($normalized['host']).':'.$normalized['port'];

            if ($nameKey !== '' && (in_array($nameKey, $existingNames, true) || in_array($nameKey, $seenNames, true))) {
                $rowErrors[] = "Duplicate device name '{$normalized['name']}'.";
            }

            if ($normalized['host'] !== '' && (in_array($hostKey, $existingHosts, true) || in_array($hostKey, $seenHosts, true))) {
                $rowErrors[] = "Duplicate host '{$hostKey}'.";
            }

            $seenNames[] = $nameKey;
            $seenHosts[] = $hostKey;

            if ($rowErrors !== []) {
                $errors[] = ['row' => $rowNumber, 'errors' => $rowErrors];
            } else {
                $validCount++;
            }

            $rows[] = [
                'row' => $rowNumber,
                'name' => $normalized['name'],
                'host' => $normalized['host'],
                'port' => $normalized['port'],
                'type' => $normalized['type'],
                'vendor' => $normalized['vendor'],
                'model' => $normalized['model'],
                'username' => $normalized['username'],
                'password' => $normalized['password'],
                'enable_password' => $normalized['enable_password'],
                'group' => $normalized['group'],
                'max_sessions' => $normalized['max_sessions'],
                'valid' => $rowErrors === [],
                'errors' => $rowErrors,
            ];
        }

        return [
            'rows' => $rows,
            'errors' => $errors,
            'valid_count' => $validCount,
        ];
    }

    public function commit(string $csvContent): int
    {
        $preview = $this->preview($csvContent);

        if ($preview['errors'] !== []) {
            throw ValidationException::withMessages([
                'csv' => 'CSV contains validation errors. Fix all row errors before importing.',
            ]);
        }

        return DB::transaction(static function () use ($preview): int {
            $count = 0;

            foreach ($preview['rows'] as $row) {
                $groupId = null;

                if (is_string($row['group']) && $row['group'] !== '') {
                    $group = DeviceGroup::query()->firstOrCreate(['name' => $row['group']]);
                    $groupId = $group->id;
                }

                Device::query()->create([
                    'group_id' => $groupId,
                    'name' => $row['name'],
                    'host' => $row['host'],
                    'port' => $row['port'],
                    'type' => $row['type'],
                    'vendor' => $row['vendor'],
                    'model' => $row['model'],
                    'username' => $row['username'],
                    'password' => $row['password'],
                    'enable_password' => $row['enable_password'],
                    'max_sessions' => $row['max_sessions'],
                    'is_active' => true,
                ]);

                $count++;
            }

            return $count;
        });
    }
}
