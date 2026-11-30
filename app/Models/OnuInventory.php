<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $device_id
 * @property string $onu_id
 * @property string|null $pon_port
 * @property string|null $sn
 * @property string|null $mac
 * @property string|null $name
 * @property string|null $name_normalized
 * @property string|null $status
 * @property float|null $rx_power
 * @property float|null $tx_power
 * @property int|null $distance
 * @property string|null $reason
 * @property Carbon|null $synced_at
 * @property Carbon|null $missing_since
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'device_id',
    'onu_id',
    'pon_port',
    'sn',
    'mac',
    'name',
    'name_normalized',
    'status',
    'rx_power',
    'tx_power',
    'distance',
    'reason',
    'synced_at',
    'missing_since',
])]
class OnuInventory extends Model
{
    protected $table = 'onu_inventory';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rx_power' => 'float',
            'tx_power' => 'float',
            'distance' => 'integer',
            'synced_at' => 'datetime',
            'missing_since' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $model): void {
            $model->name_normalized = self::normalizeName($model->name);
        });
    }

    public static function normalizeName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        $collapsed = trim(preg_replace('/\s+/', ' ', $name) ?? '');

        return $collapsed === '' ? null : mb_strtolower($collapsed);
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id');
    }
}
