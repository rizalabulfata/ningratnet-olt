<?php

namespace App\Models;

use App\Enums\DeviceStatus;
use App\Enums\DeviceType;
use Database\Factories\DeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $group_id
 * @property int|null $command_profile_id
 * @property string $name
 * @property string $host
 * @property int $port
 * @property DeviceType $type
 * @property string|null $vendor
 * @property string|null $model
 * @property string $username
 * @property string $password
 * @property string|null $enable_password
 * @property string|null $driver
 * @property int $max_sessions
 * @property DeviceStatus $status
 * @property bool $is_active
 * @property bool $allow_unverified
 * @property int|null $inventory_sync_minutes
 * @property string|null $inventory_status
 * @property int|null $last_sync_duration_ms
 * @property string|null $last_sync_error
 * @property array<int, string>|null $tags
 * @property Carbon|null $last_seen_at
 * @property string|null $last_error
 * @property Carbon|null $last_synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'group_id',
    'command_profile_id',
    'name',
    'host',
    'port',
    'type',
    'vendor',
    'model',
    'username',
    'password',
    'enable_password',
    'driver',
    'max_sessions',
    'status',
    'is_active',
    'allow_unverified',
    'inventory_sync_minutes',
    'inventory_status',
    'last_sync_duration_ms',
    'last_sync_error',
    'tags',
    'last_seen_at',
    'last_error',
    'last_synced_at',
])]
#[Hidden(['password', 'enable_password'])]
class Device extends Model
{
    /** @use HasFactory<DeviceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'enable_password' => 'encrypted',
            'type' => DeviceType::class,
            'status' => DeviceStatus::class,
            'is_active' => 'boolean',
            'allow_unverified' => 'boolean',
            'inventory_sync_minutes' => 'integer',
            'last_sync_duration_ms' => 'integer',
            'port' => 'integer',
            'max_sessions' => 'integer',
            'tags' => 'array',
            'last_seen_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<DeviceGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(DeviceGroup::class, 'group_id');
    }

    /**
     * @return BelongsTo<CommandProfile, $this>
     */
    public function commandProfile(): BelongsTo
    {
        return $this->belongsTo(CommandProfile::class, 'command_profile_id');
    }

    /**
     * @return BelongsToMany<TelegramUser, $this>
     */
    public function telegramUsers(): BelongsToMany
    {
        return $this->belongsToMany(TelegramUser::class, 'telegram_user_device')
            ->withTimestamps();
    }

    /**
     * @return HasMany<OnuInventory, $this>
     */
    public function onuInventories(): HasMany
    {
        return $this->hasMany(OnuInventory::class, 'device_id');
    }
}
