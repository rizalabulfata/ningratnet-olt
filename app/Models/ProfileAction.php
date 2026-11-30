<?php

namespace App\Models;

use App\Enums\ProfileActionStatus;
use Database\Factories\ProfileActionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $command_profile_id
 * @property string $action_key
 * @property array<int, string> $commands
 * @property array<string, mixed>|null $parser
 * @property bool $is_write
 * @property int $cache_ttl
 * @property ProfileActionStatus $status
 * @property string|null $success_pattern
 * @property string|null $failure_pattern
 * @property string|null $sample_output
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'command_profile_id',
    'action_key',
    'commands',
    'parser',
    'is_write',
    'cache_ttl',
    'status',
    'success_pattern',
    'failure_pattern',
    'sample_output',
])]
class ProfileAction extends Model
{
    /** @use HasFactory<ProfileActionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'commands' => 'array',
            'parser' => 'array',
            'is_write' => 'boolean',
            'cache_ttl' => 'integer',
            'status' => ProfileActionStatus::class,
        ];
    }

    /**
     * @return BelongsTo<CommandProfile, $this>
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(CommandProfile::class, 'command_profile_id');
    }
}
