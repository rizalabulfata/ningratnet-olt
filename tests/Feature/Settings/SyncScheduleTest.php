<?php

use App\Enums\DeviceType;
use App\Jobs\SyncOnuInventoryJob;
use App\Models\Device;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Ops\OnuSyncSchedule;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected from sync schedule settings', function () {
    $this->get(route('sync-schedule.edit'))->assertRedirect(route('login'));
    $this->patch(route('sync-schedule.update'), ['interval' => '15'])->assertRedirect(route('login'));
});

test('super admin can view sync schedule settings with defaults and OLT metrics', function () {
    $admin = User::factory()->superAdmin()->create();

    Device::factory()->create([
        'type' => DeviceType::Olt,
        'is_active' => true,
        'last_sync_duration_ms' => 12_000,
    ]);
    Device::factory()->create([
        'type' => DeviceType::Olt,
        'is_active' => true,
        'last_sync_duration_ms' => 18_000,
    ]);
    Device::factory()->create([
        'type' => DeviceType::Olt,
        'is_active' => false,
        'last_sync_duration_ms' => 99_000,
    ]);

    $this->actingAs($admin)
        ->get(route('sync-schedule.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/SyncSchedule')
            ->where('interval', '10')
            ->where('defaultInterval', '10')
            ->where('cronExpression', '*/10 * * * *')
            ->where('overlapLockMinutes', 15)
            ->where('queueName', 'telnet-bulk')
            ->where('metrics.activeOltCount', 2)
            ->where('metrics.totalEstimatedCycleMs', 30_000)
            ->where('metrics.avgSyncDurationMs', 15_000)
            ->where('metrics.maxSyncDurationMs', 18_000)
            ->has('options', 6));
});

test('users without settings permissions are forbidden from viewing or updating sync schedule', function (string $factoryMethod) {
    $user = User::factory()->{$factoryMethod}()->create();

    $this->actingAs($user)
        ->get(route('sync-schedule.edit'))
        ->assertForbidden();

    $this->actingAs($user)
        ->patch(route('sync-schedule.update'), ['interval' => '15'])
        ->assertForbidden();
})->with(['operator', 'viewer']);

test('user with settings.viewAny but without settings.update can view but cannot update', function () {
    $role = Role::create([
        'name' => 'Schedule Auditor',
        'slug' => 'schedule-auditor',
        'permissions' => ['settings.viewAny'],
    ]);
    $user = User::factory()->create(['role_id' => $role->id]);

    $this->actingAs($user)
        ->get(route('sync-schedule.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/SyncSchedule')
            ->where('auth.can.settings.viewAny', true)
            ->where('auth.can.settings.update', false));

    $this->actingAs($user)
        ->patch(route('sync-schedule.update'), ['interval' => '30'])
        ->assertForbidden();
});

test('super admin can update sync schedule to every allowed interval preset', function (string $interval, ?string $expectedCron) {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->patch(route('sync-schedule.update'), ['interval' => $interval])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('sync-schedule.edit'));

    expect(OnuSyncSchedule::currentInterval())->toBe($interval);
    expect(OnuSyncSchedule::cronExpression())->toBe($expectedCron);
})->with([
    'disabled' => ['disabled', null],
    '5 minutes' => ['5', '*/5 * * * *'],
    '10 minutes' => ['10', '*/10 * * * *'],
    '15 minutes' => ['15', '*/15 * * * *'],
    '30 minutes' => ['30', '*/30 * * * *'],
    '60 minutes' => ['60', '0 * * * *'],
]);

test('unsafe sub-5-minute and invalid intervals are rejected', function (string $invalidInterval) {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->from(route('sync-schedule.edit'))
        ->patch(route('sync-schedule.update'), ['interval' => $invalidInterval])
        ->assertSessionHasErrors('interval')
        ->assertRedirect(route('sync-schedule.edit'));

    expect(OnuSyncSchedule::currentInterval())->toBe(OnuSyncSchedule::DEFAULT_INTERVAL);
})->with(['0', '1', '2', '3', '4', '-5', '120', '* * * * *', 'everyMinute', '']);

test('dynamic schedule registration uses configured interval with withoutOverlapping', function () {
    Setting::set(OnuSyncSchedule::SETTING_KEY, '15');

    $event = OnuSyncSchedule::register();

    expect($event)->not->toBeNull();
    expect($event->expression)->toBe('*/15 * * * *');
    expect($event->withoutOverlapping)->toBeTrue();
    expect($event->expiresAt)->toBe(15);
    expect($event->description)->toBe(SyncOnuInventoryJob::class);
});

test('dynamic schedule registration skips scheduling when disabled', function () {
    Setting::set(OnuSyncSchedule::SETTING_KEY, 'disabled');

    $schedule = app(Schedule::class);
    $beforeCount = count($schedule->events());

    $event = OnuSyncSchedule::register();

    expect($event)->toBeNull();
    expect(count($schedule->events()))->toBe($beforeCount);
});

test('schedule falls back to default interval gracefully when settings table is missing', function () {
    Cache::flush();
    Schema::drop('settings');

    expect(OnuSyncSchedule::currentInterval())->toBe('10');
    expect(OnuSyncSchedule::cronExpression())->toBe('*/10 * * * *');
});
