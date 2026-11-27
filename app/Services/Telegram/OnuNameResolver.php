<?php

namespace App\Services\Telegram;

use App\Enums\DeviceType;
use App\Models\OnuInventory;
use App\Models\Setting;
use App\Models\TelegramUser;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;

class OnuNameResolver
{
    public function __construct(
        private readonly TelegramAccessGuard $guard = new TelegramAccessGuard,
    ) {}

    /**
     * @return array{
     *   status: 'matched'|'ambiguous'|'too_many'|'not_found'|'na_ambiguous'|'no_devices'|'stale_inventory',
     *   match: OnuInventory|null,
     *   candidates: Collection<int, OnuInventory>,
     *   total: int,
     *   suggestions: array<int, string>,
     *   deviceIds: array<int, int>,
     * }
     */
    public function resolve(TelegramUser $user, string $query): array
    {
        $deviceIds = $this->guard->accessibleDevices($user)
            ->where('type', DeviceType::Olt->value)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($deviceIds === []) {
            return $this->result('no_devices', deviceIds: []);
        }

        $normalized = OnuInventory::normalizeName($query) ?? '';

        if ($normalized === 'na') {
            return $this->result('na_ambiguous', deviceIds: $deviceIds);
        }

        $trimmed = trim($query);

        // 1. Exact match by MAC, SN, or normalized name
        $exactMatches = OnuInventory::query()
            ->with('device:id,name')
            ->whereIn('device_id', $deviceIds)
            ->where(function ($q) use ($normalized, $trimmed): void {
                $q->where('name_normalized', $normalized);

                if ($this->looksLikeMacOrSn($trimmed)) {
                    $lower = mb_strtolower($trimmed);
                    $q->orWhereRaw('LOWER(mac) = ?', [$lower])
                        ->orWhereRaw('LOWER(sn) = ?', [$lower]);
                }
            })
            ->orderBy('name')
            ->get();

        if ($exactMatches->isNotEmpty()) {
            return $this->outcomeFromCollection($exactMatches, $deviceIds);
        }

        // 2. Starts-with match
        $prefixMatches = OnuInventory::query()
            ->with('device:id,name')
            ->whereIn('device_id', $deviceIds)
            ->where('name_normalized', 'like', $this->escapeLike($normalized).'%')
            ->orderBy('name')
            ->limit(25)
            ->get();

        if ($prefixMatches->isNotEmpty()) {
            return $this->outcomeFromCollection($prefixMatches, $deviceIds);
        }

        // 3. Contains match (name, MAC, or SN)
        $containsMatches = OnuInventory::query()
            ->with('device:id,name')
            ->whereIn('device_id', $deviceIds)
            ->where(function ($q) use ($normalized, $trimmed): void {
                $like = '%'.$this->escapeLike($normalized).'%';
                $q->where('name_normalized', 'like', $like);

                if ($this->looksLikeMacOrSn($trimmed)) {
                    $rawLike = '%'.$this->escapeLike(mb_strtolower($trimmed)).'%';
                    $q->orWhereRaw('LOWER(mac) LIKE ?', [$rawLike])
                        ->orWhereRaw('LOWER(sn) LIKE ?', [$rawLike]);
                }
            })
            ->orderBy('name')
            ->limit(25)
            ->get();

        if ($containsMatches->isNotEmpty()) {
            return $this->outcomeFromCollection($containsMatches, $deviceIds);
        }

        if ($this->isInventoryEmptyOrStale($deviceIds)) {
            return $this->result('stale_inventory', deviceIds: $deviceIds);
        }

        return $this->result(
            'not_found',
            suggestions: $this->closestNames($deviceIds, $normalized),
            deviceIds: $deviceIds,
        );
    }

    /**
     * @param  Collection<int, OnuInventory>  $matches
     * @param  array<int, int>  $deviceIds
     * @return array{
     *   status: 'matched'|'ambiguous'|'too_many',
     *   match: OnuInventory|null,
     *   candidates: Collection<int, OnuInventory>,
     *   total: int,
     *   suggestions: array<int, string>,
     *   deviceIds: array<int, int>,
     * }
     */
    private function outcomeFromCollection(Collection $matches, array $deviceIds): array
    {
        $count = $matches->count();

        if ($count === 1) {
            return [
                'status' => 'matched',
                'match' => $matches->first(),
                'candidates' => $matches,
                'total' => 1,
                'suggestions' => [],
                'deviceIds' => $deviceIds,
            ];
        }

        if ($count <= 8) {
            return [
                'status' => 'ambiguous',
                'match' => null,
                'candidates' => $matches,
                'total' => $count,
                'suggestions' => [],
                'deviceIds' => $deviceIds,
            ];
        }

        return [
            'status' => 'too_many',
            'match' => null,
            'candidates' => $matches->take(8),
            'total' => $count,
            'suggestions' => [],
            'deviceIds' => $deviceIds,
        ];
    }

    /**
     * @param  array<int, int>  $deviceIds
     */
    private function isInventoryEmptyOrStale(array $deviceIds): bool
    {
        $staleMinutes = max(1, (int) Setting::get('bot.inventory_stale_minutes', 30));
        $cutoff = Date::now()->subMinutes($staleMinutes);

        $latest = OnuInventory::query()
            ->whereIn('device_id', $deviceIds)
            ->max('synced_at');

        if ($latest === null) {
            return true;
        }

        return Date::parse((string) $latest)->lt($cutoff);
    }

    /**
     * @param  array<int, int>  $deviceIds
     * @return array<int, string>
     */
    private function closestNames(array $deviceIds, string $normalized): array
    {
        if ($normalized === '') {
            return [];
        }

        $firstChar = mb_substr($normalized, 0, 1);

        $pool = OnuInventory::query()
            ->whereIn('device_id', $deviceIds)
            ->whereNotNull('name_normalized')
            ->where('name_normalized', '!=', 'na')
            ->where('name_normalized', 'like', $this->escapeLike($firstChar).'%')
            ->limit(200)
            ->pluck('name', 'name_normalized');

        if ($pool->isEmpty()) {
            return [];
        }

        $scored = [];

        foreach ($pool as $norm => $display) {
            $distance = levenshtein($normalized, (string) $norm);
            $maxAllowed = max(3, (int) ceil(mb_strlen($normalized) * 0.6));

            if ($distance <= $maxAllowed) {
                $scored[(string) $display] = $distance;
            }
        }

        asort($scored);

        return array_slice(array_keys($scored), 0, 3);
    }

    private function looksLikeMacOrSn(string $value): bool
    {
        return preg_match('/^([0-9a-f]{2}[:-]){2,5}[0-9a-f]{2}$/i', $value) === 1
            || preg_match('/^[A-Za-z0-9_-]{8,}$/', $value) === 1;
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * @param  'matched'|'ambiguous'|'too_many'|'not_found'|'na_ambiguous'|'no_devices'|'stale_inventory'  $status
     * @param  array<int, string>  $suggestions
     * @param  array<int, int>  $deviceIds
     * @return array{
     *   status: 'matched'|'ambiguous'|'too_many'|'not_found'|'na_ambiguous'|'no_devices'|'stale_inventory',
     *   match: OnuInventory|null,
     *   candidates: Collection<int, OnuInventory>,
     *   total: int,
     *   suggestions: array<int, string>,
     *   deviceIds: array<int, int>,
     * }
     */
    private function result(string $status, array $suggestions = [], array $deviceIds = []): array
    {
        return [
            'status' => $status,
            'match' => null,
            'candidates' => new Collection,
            'total' => 0,
            'suggestions' => $suggestions,
            'deviceIds' => $deviceIds,
        ];
    }
}
