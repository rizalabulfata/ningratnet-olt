<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property bool $is_system
 * @property array<int, string> $permissions
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'slug', 'description', 'is_system', 'permissions'])]
class Role extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'permissions' => 'array',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role_id');
    }

    /**
     * @return HasMany<TelegramUser, $this>
     */
    public function telegramUsers(): HasMany
    {
        return $this->hasMany(TelegramUser::class, 'role_id');
    }

    public function hasPermission(string $permission): bool
    {
        $permissions = is_array($this->permissions) ? $this->permissions : [];

        return in_array($permission, $permissions, true);
    }

    /**
     * @return array{
     *   panel: array<string, string>,
     *   telegram_commands: array<string, string>
     * }
     */
    public static function permissionCatalog(): array
    {
        return [
            'panel' => [
                'devices.viewAny' => 'View Devices & Device Health',
                'devices.view' => 'View Device Details',
                'devices.create' => 'Create / Import Devices',
                'devices.update' => 'Edit Devices & Reset Breaker',
                'devices.delete' => 'Delete Devices',
                'devices.testConnection' => 'Test Device Telnet Connection',
                'profiles.viewAny' => 'View Command Profiles',
                'profiles.view' => 'View Profile Details',
                'profiles.create' => 'Create Command Profiles',
                'profiles.update' => 'Edit Command Profiles',
                'profiles.delete' => 'Delete Command Profiles',
                'telegram-users.viewAny' => 'View Telegram Users',
                'telegram-users.view' => 'View Telegram User Details',
                'telegram-users.update' => 'Edit Telegram Users',
                'telegram-users.moderate' => 'Approve / Block Telegram Users',
                'telegram-users.delete' => 'Delete Telegram Users',
                'logs.viewAny' => 'View Audit Logs',
                'logs.view' => 'View Audit Log Details',
                'logs.export' => 'Export Audit Logs',
                'settings.viewAny' => 'View Bot Settings',
                'settings.update' => 'Update Bot Settings',
                'users.manage' => 'Manage Panel Users',
                'roles.manage' => 'Manage Roles & Permission Policies',
            ],
            'telegram_commands' => [
                'telegram.cmd.start' => '/start — Start & status',
                'telegram.cmd.help' => '/help — Help menu',
                'telegram.cmd.olts' => '/olts — List accessible OLTs',
                'telegram.cmd.olt' => '/olt — Device summary & actions',
                'telegram.cmd.offline' => '/offline — List offline ONUs',
                'telegram.cmd.onustatus' => '/onustatus — List ONUs on PON port',
                'telegram.cmd.optic' => '/optic — Check optical power by ONU ID',
                'telegram.cmd.ports' => '/ports — List switch ports',
                'telegram.cmd.alarms' => '/alarms — Show device alarms',
                'telegram.cmd.onu' => '/onu — Search ONU across OLTs',
                'telegram.cmd.cek' => '/cek — Quick check ONU by name',
                'telegram.cmd.restart' => '/restart — Restart ONU by name',
                'telegram.cmd.list' => '/list — Paginated ONU list',
                'telegram.cmd.reboot' => '/reboot — Reboot ONU by ID',
                'telegram.cmd.raw' => '/raw — Execute raw CLI command',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function allPermissionKeys(): array
    {
        $catalog = self::permissionCatalog();

        return [
            ...array_keys($catalog['panel']),
            ...array_keys($catalog['telegram_commands']),
        ];
    }
}
