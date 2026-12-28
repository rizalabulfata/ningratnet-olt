<?php

use App\Http\Controllers\Settings\AiSettingController;
use App\Http\Controllers\Settings\AlertSettingController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\SyncScheduleController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');

    Route::get('settings/sync-schedule', [SyncScheduleController::class, 'edit'])
        ->middleware('can:settings.viewAny')
        ->name('sync-schedule.edit');

    Route::patch('settings/sync-schedule', [SyncScheduleController::class, 'update'])
        ->middleware('can:settings.update')
        ->name('sync-schedule.update');

    Route::get('settings/alerts', [AlertSettingController::class, 'edit'])
        ->middleware('can:settings.viewAny')
        ->name('alerts.edit');

    Route::put('settings/alerts', [AlertSettingController::class, 'update'])
        ->middleware('can:settings.update')
        ->name('alerts.update');

    Route::post('settings/alerts/test', [AlertSettingController::class, 'test'])
        ->middleware('can:settings.update')
        ->name('alerts.test');

    Route::get('settings/ai', [AiSettingController::class, 'edit'])
        ->middleware('can:settings.viewAny')
        ->name('ai-settings.edit');

    Route::put('settings/ai', [AiSettingController::class, 'update'])
        ->middleware('can:settings.update')
        ->name('ai-settings.update');

    Route::post('settings/ai/test', [AiSettingController::class, 'test'])
        ->middleware('can:settings.update')
        ->name('ai-settings.test');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');

Route::post('settings/locale', function (Request $request) {
    $validated = $request->validate([
        'locale' => ['required', 'string', 'in:en,id'],
    ]);

    $locale = $validated['locale'];
    $request->session()->put('locale', $locale);

    $cookie = cookie('locale', $locale, 60 * 24 * 365, '/', null, null, false, false, 'lax');

    if ($request->expectsJson()) {
        return response()->json(['locale' => $locale])->withCookie($cookie);
    }

    return back()->withCookie($cookie);
})->name('locale.update');
