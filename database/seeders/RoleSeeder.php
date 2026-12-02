<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $all = Role::allPermissionKeys();
        $catalog = Role::permissionCatalog();

        $maintenancePanel = [
            'devices.viewAny',
            'devices.view',
            'devices.update',
            'devices.testConnection',
            'profiles.viewAny',
            'profiles.view',
            'telegram-users.viewAny',
            'telegram-users.view',
            'logs.viewAny',
            'logs.view',
        ];

        $maintenanceTelegram = array_values(array_filter(
            array_keys($catalog['telegram_commands']),
            static fn (string $perm): bool => $perm !== 'telegram.cmd.raw',
        ));

        Role::query()->updateOrCreate(
            ['slug' => 'admin'],
            [
                'name' => 'Admin',
                'description' => 'Full administrative access to panel and all Telegram commands.',
                'is_system' => true,
                'permissions' => $all,
            ],
        );

        Role::query()->updateOrCreate(
            ['slug' => 'maintenance'],
            [
                'name' => 'Maintenance',
                'description' => 'Operational & maintenance access to OLTs, diagnostics, and field Telegram commands.',
                'is_system' => true,
                'permissions' => [...$maintenancePanel, ...$maintenanceTelegram],
            ],
        );
    }
}
