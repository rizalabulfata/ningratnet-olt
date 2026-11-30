<?php

namespace App\Models;

use Database\Factories\CommandLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $actor_type
 * @property int|null $actor_id
 * @property int|null $device_id
 * @property string $action_key
 * @property string $command
 * @property string $status
 * @property int $duration_ms
 * @property string|null $output
 * @property string|null $error
 * @property string|null $error_class
 * @property bool $session_reused
 * @property int|null $connect_ms
 * @property int|null $login_ms
 * @property int|null $exec_ms
 * @property int|null $parse_ms
 * @property Carbon|null $created_at
 */
#[Fillable([
    'actor_type',
    'actor_id',
    'device_id',
    'action_key',
    'command',
    'status',
    'duration_ms',
    'output',
    'error',
    'error_class',
    'session_reused',
    'connect_ms',
    'login_ms',
    'exec_ms',
    'parse_ms',
    'created_at',
])]
class CommandLog extends Model
{
    /** @use HasFactory<CommandLogFactory> */
    use HasFactory;

    public const ?string UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration_ms' => 'integer',
            'session_reused' => 'boolean',
            'connect_ms' => 'integer',
            'login_ms' => 'integer',
            'exec_ms' => 'integer',
            'parse_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id');
    }
}
