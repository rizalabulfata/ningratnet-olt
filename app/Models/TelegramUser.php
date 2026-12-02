<?php

namespace App\Models;

use App\Enums\TelegramUserRole;
use App\Enums\TelegramUserStatus;
use Database\Factories\TelegramUserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $telegram_id
 * @property string|null $username
 * @property string $name
 * @property TelegramUserStatus $status
 * @property TelegramUserRole $role
 * @property int|null $role_id
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'telegram_id',
    'username',
    'name',
    'status',
    'role',
    'role_id',
    'last_seen_at',
])]
class TelegramUser extends Model
{
    /** @use HasFactory<TelegramUserFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'telegram_id' => 'integer',
            'status' => TelegramUserStatus::class,
            'role' => TelegramUserRole::class,
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function roleModel(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /**
     * @return BelongsToMany<Device, $this>
     */
    public function devices(): BelongsToMany
    {
        return $this->belongsToMany(Device::class, 'telegram_user_device')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<DeviceGroup, $this>
     */
    public function deviceGroups(): BelongsToMany
    {
        return $this->belongsToMany(DeviceGroup::class, 'telegram_user_device_group')
            ->withTimestamps();
    }

    public function isPending(): bool
    {
        return $this->status === TelegramUserStatus::Pending;
    }

    public function isActive(): bool
    {
        return $this->status === TelegramUserStatus::Active;
    }

    public function isBlocked(): bool
    {
        return $this->status === TelegramUserStatus::Blocked;
    }

    public function isAdmin(): bool
    {
        return $this->role === TelegramUserRole::Admin;
    }

    public function isTechnician(): bool
    {
        return $this->role === TelegramUserRole::Technician;
    }

    public function isViewer(): bool
    {
        return $this->role === TelegramUserRole::Viewer;
    }
}
