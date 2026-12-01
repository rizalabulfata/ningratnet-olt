<?php

use App\Http\Controllers\Api\OpsInspectorController;
use App\Http\Middleware\VerifyOpsReadOnlyToken;
use Illuminate\Support\Facades\Route;

Route::prefix('ops')
    ->middleware([VerifyOpsReadOnlyToken::class, 'throttle:60,1'])
    ->name('api.ops.')
    ->group(function (): void {
        Route::get('health', [OpsInspectorController::class, 'health'])->name('health');
        Route::get('devices', [OpsInspectorController::class, 'devices'])->name('devices');
        Route::get('devices/{device}', [OpsInspectorController::class, 'deviceDetail'])->name('devices.show');
        Route::get('command-logs', [OpsInspectorController::class, 'commandLogs'])->name('command-logs');
        Route::get('failed-jobs', [OpsInspectorController::class, 'failedJobs'])->name('failed-jobs');
        Route::get('app-logs', [OpsInspectorController::class, 'appLogs'])->name('app-logs');
        Route::post('devices/{device}/diagnose', [OpsInspectorController::class, 'diagnose'])->name('devices.diagnose');
        Route::post('profiles/{commandProfile}/test-fixtures', [OpsInspectorController::class, 'testFixtures'])->name('profiles.test-fixtures');
        Route::post('telegram/simulate', [OpsInspectorController::class, 'simulateTelegram'])->name('telegram.simulate');
    });
