<?php

namespace App\Models;

use Database\Factories\CommandProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $extends_id
 * @property string $name
 * @property string|null $vendor
 * @property string|null $description
 * @property bool $is_system
 * @property array<string, mixed>|null $login
 * @property array<string, mixed>|null $timeouts
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'extends_id',
    'name',
    'vendor',
    'description',
    'is_system',
    'login',
    'timeouts',
])]
class CommandProfile extends Model
{
    /** @use HasFactory<CommandProfileFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'login' => 'array',
            'timeouts' => 'array',
        ];
    }

    /**
     * @return BelongsTo<CommandProfile, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'extends_id');
    }

    /**
     * @return HasMany<CommandProfile, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'extends_id');
    }

    /**
     * @return HasMany<ProfileAction, $this>
     */
    public function actions(): HasMany
    {
        return $this->hasMany(ProfileAction::class, 'command_profile_id');
    }

    /**
     * @return HasMany<ProfileVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ProfileVersion::class, 'command_profile_id');
    }

    /**
     * @return HasMany<Device, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class, 'command_profile_id');
    }
}
