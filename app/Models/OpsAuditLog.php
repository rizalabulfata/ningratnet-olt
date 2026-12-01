<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $token_label
 * @property string|null $ip
 * @property string $method
 * @property string $path
 * @property array<string, mixed>|null $query_params
 * @property int $status_code
 * @property int $duration_ms
 * @property Carbon|null $created_at
 */
#[Fillable([
    'token_label',
    'ip',
    'method',
    'path',
    'query_params',
    'status_code',
    'duration_ms',
    'created_at',
])]
class OpsAuditLog extends Model
{
    public const ?string UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'query_params' => 'array',
            'status_code' => 'integer',
            'duration_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
