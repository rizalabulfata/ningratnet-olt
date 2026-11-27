<?php

namespace App\Models;

use Database\Factories\ProfileVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $command_profile_id
 * @property int $version
 * @property array<string, mixed> $snapshot
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
#[Fillable([
    'command_profile_id',
    'version',
    'snapshot',
    'created_by',
    'created_at',
])]
class ProfileVersion extends Model
{
    /** @use HasFactory<ProfileVersionFactory> */
    use HasFactory;

    public const ?string UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'snapshot' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CommandProfile, $this>
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(CommandProfile::class, 'command_profile_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
