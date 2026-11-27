<?php

namespace App\Models;

use Database\Factories\DeviceGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'description'])]
class DeviceGroup extends Model
{
    /** @use HasFactory<DeviceGroupFactory> */
    use HasFactory;

    /**
     * @return HasMany<Device, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class, 'group_id');
    }

    /**
     * @return BelongsToMany<TelegramUser, $this>
     */
    public function telegramUsers(): BelongsToMany
    {
        return $this->belongsToMany(TelegramUser::class, 'telegram_user_device_group')
            ->withTimestamps();
    }
}
