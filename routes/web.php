<?php

use App\Http\Controllers\AiAssistantController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BotSettingController;
use App\Http\Controllers\CommandProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceConnectionTestController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\DeviceGroupController;
use App\Http\Controllers\DeviceHealthController;
use App\Http\Controllers\DeviceImportController;
use App\Http\Controllers\OnuInventoryController;
use App\Http\Controllers\ParserTesterController;
use App\Http\Controllers\ProfileActionController;
use App\Http\Controllers\QuickSearchController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\TelegramUserController;
use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\UserManagementController;
use App\Http\Middleware\VerifyTelegramWebhookSecret;
use Illuminate\Support\Facades\Route;

Route::get('/', static fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'))->name('home');

Route::post('telegram/webhook', TelegramWebhookController::class)
    ->middleware(VerifyTelegramWebhookSecret::class)
    ->name('telegram.webhook');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('devices', [DeviceController::class, 'index'])
        ->middleware('can:devices.viewAny')
        ->name('devices.index');

    Route::get('device-health', [DeviceHealthController::class, 'index'])
        ->middleware('can:devices.viewAny')
        ->name('device-health.index');

    Route::get('devices/create', [DeviceController::class, 'create'])
        ->middleware('can:devices.create')
        ->name('devices.create');

    Route::get('devices/{device}', [DeviceController::class, 'show'])
        ->middleware('can:devices.view')
        ->name('devices.show');

    Route::post('devices', [DeviceController::class, 'store'])
        ->middleware('can:devices.create')
        ->name('devices.store');

    Route::get('devices/{device}/edit', [DeviceController::class, 'edit'])
        ->middleware('can:devices.update')
        ->name('devices.edit');

    Route::put('devices/{device}', [DeviceController::class, 'update'])
        ->middleware('can:devices.update')
        ->name('devices.update');

    Route::delete('devices/{device}', [DeviceController::class, 'destroy'])
        ->middleware('can:devices.delete')
        ->name('devices.destroy');

    Route::post('devices/bulk-status', [DeviceController::class, 'bulkStatus'])
        ->middleware('can:devices.update')
        ->name('devices.bulk-status');

    Route::post('devices/import/preview', [DeviceImportController::class, 'preview'])
        ->middleware('can:devices.create')
        ->name('devices.import.preview');

    Route::post('devices/import/commit', [DeviceImportController::class, 'commit'])
        ->middleware('can:devices.create')
        ->name('devices.import.commit');

    Route::post('device-groups', [DeviceGroupController::class, 'store'])
        ->middleware('can:devices.create')
        ->name('device-groups.store');

    Route::put('device-groups/{group}', [DeviceGroupController::class, 'update'])
        ->middleware('can:devices.update')
        ->name('device-groups.update');

    Route::delete('device-groups/{group}', [DeviceGroupController::class, 'destroy'])
        ->middleware('can:devices.delete')
        ->name('device-groups.destroy');

    Route::post('devices/{device}/test-connection', DeviceConnectionTestController::class)
        ->middleware('can:devices.testConnection')
        ->name('devices.test-connection');

    Route::post('devices/{device}/reset-breaker', [DeviceController::class, 'resetBreaker'])
        ->middleware('can:devices.update')
        ->name('devices.reset-breaker');

    Route::get('command-profiles', [CommandProfileController::class, 'index'])
        ->middleware('can:profiles.viewAny')
        ->name('command-profiles.index');

    Route::get('command-profiles/create', [CommandProfileController::class, 'create'])
        ->middleware('can:profiles.create')
        ->name('command-profiles.create');

    Route::post('command-profiles', [CommandProfileController::class, 'store'])
        ->middleware('can:profiles.create')
        ->name('command-profiles.store');

    Route::get('command-profiles/{commandProfile}/edit', [CommandProfileController::class, 'edit'])
        ->middleware('can:profiles.update')
        ->name('command-profiles.edit');

    Route::post('command-profiles/{commandProfile}/test-fixtures', [CommandProfileController::class, 'testFixtures'])
        ->middleware('can:profiles.viewAny')
        ->name('command-profiles.test-fixtures');

    Route::put('command-profiles/{commandProfile}', [CommandProfileController::class, 'update'])
        ->middleware('can:profiles.update')
        ->name('command-profiles.update');

    Route::post('command-profiles/{commandProfile}/clone', [CommandProfileController::class, 'clone'])
        ->middleware('can:profiles.create')
        ->name('command-profiles.clone');

    Route::delete('command-profiles/{commandProfile}', [CommandProfileController::class, 'destroy'])
        ->middleware('can:profiles.delete')
        ->name('command-profiles.destroy');

    Route::put('command-profiles/{commandProfile}/actions', [ProfileActionController::class, 'upsert'])
        ->middleware('can:profiles.update')
        ->name('command-profiles.actions.upsert');

    Route::delete('command-profiles/{commandProfile}/actions/{actionKey}', [ProfileActionController::class, 'revert'])
        ->middleware('can:profiles.update')
        ->name('command-profiles.actions.revert');

    Route::post('command-profiles/test-parser', ParserTesterController::class)
        ->middleware('can:profiles.viewAny')
        ->name('command-profiles.test-parser');

    Route::post('command-profiles/{commandProfile}/versions/{version}/rollback', [CommandProfileController::class, 'rollback'])
        ->middleware('can:profiles.update')
        ->name('command-profiles.versions.rollback');

    Route::get('telegram-users', [TelegramUserController::class, 'index'])
        ->middleware('can:telegram-users.viewAny')
        ->name('telegram-users.index');

    Route::post('telegram-users/{telegramUser}/moderate', [TelegramUserController::class, 'moderate'])
        ->middleware('can:telegram-users.moderate')
        ->name('telegram-users.moderate');

    Route::get('telegram-users/{telegramUser}/edit', [TelegramUserController::class, 'edit'])
        ->middleware('can:telegram-users.update')
        ->name('telegram-users.edit');

    Route::put('telegram-users/{telegramUser}', [TelegramUserController::class, 'update'])
        ->middleware('can:telegram-users.update')
        ->name('telegram-users.update');

    Route::get('audit-logs', [AuditLogController::class, 'index'])
        ->middleware('can:logs.viewAny')
        ->name('audit-logs.index');

    Route::get('audit-logs/export', [AuditLogController::class, 'export'])
        ->middleware('can:logs.export')
        ->name('audit-logs.export');

    Route::get('bot-settings', [BotSettingController::class, 'index'])
        ->middleware('can:settings.viewAny')
        ->name('bot-settings.index');

    Route::put('bot-settings', [BotSettingController::class, 'update'])
        ->middleware('can:settings.update')
        ->name('bot-settings.update');

    Route::post('bot-settings/test-webhook', [BotSettingController::class, 'testWebhook'])
        ->middleware('can:settings.viewAny')
        ->name('bot-settings.test-webhook');

    Route::get('users', [UserManagementController::class, 'index'])
        ->middleware('can:users.manage')
        ->name('users.index');

    Route::post('users', [UserManagementController::class, 'store'])
        ->middleware('can:users.manage')
        ->name('users.store');

    Route::put('users/{user}', [UserManagementController::class, 'update'])
        ->middleware('can:users.manage')
        ->name('users.update');

    Route::delete('users/{user}', [UserManagementController::class, 'destroy'])
        ->middleware('can:users.manage')
        ->name('users.destroy');

    Route::get('roles', [RoleController::class, 'index'])
        ->middleware('can:roles.manage')
        ->name('roles.index');

    Route::post('roles', [RoleController::class, 'store'])
        ->middleware('can:roles.manage')
        ->name('roles.store');

    Route::put('roles/{role}', [RoleController::class, 'update'])
        ->middleware('can:roles.manage')
        ->name('roles.update');

    Route::delete('roles/{role}', [RoleController::class, 'destroy'])
        ->middleware('can:roles.manage')
        ->name('roles.destroy');

    Route::get('onu-inventory', [OnuInventoryController::class, 'index'])
        ->middleware('can:devices.viewAny')
        ->name('onu-inventory.index');

    Route::post('onu-inventory/sync', [OnuInventoryController::class, 'sync'])
        ->middleware('can:devices.update')
        ->name('onu-inventory.sync');

    Route::get('onu-inventory/export', [OnuInventoryController::class, 'export'])
        ->middleware('can:devices.viewAny')
        ->name('onu-inventory.export');

    Route::post('onu-inventory/{onuInventory}/check', [OnuInventoryController::class, 'check'])
        ->middleware('can:devices.viewAny')
        ->name('onu-inventory.check');

    Route::post('onu-inventory/{onuInventory}/restart', [OnuInventoryController::class, 'restart'])
        ->middleware('can:devices.update')
        ->name('onu-inventory.restart');

    Route::get('quick-search', QuickSearchController::class)
        ->middleware('can:devices.viewAny')
        ->name('quick-search');

    Route::get('ai-assistant', [AiAssistantController::class, 'index'])
        ->middleware('can:devices.viewAny')
        ->name('ai-assistant.index');

    Route::post('ai-assistant/stream', [AiAssistantController::class, 'stream'])
        ->middleware('can:devices.viewAny')
        ->name('ai-assistant.stream');

    Route::post('ai-assistant/export', [AiAssistantController::class, 'export'])
        ->middleware('can:devices.viewAny')
        ->name('ai-assistant.export');
});

require __DIR__.'/settings.php';
