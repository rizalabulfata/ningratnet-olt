<?php

namespace App\Providers;

use App\Listeners\SendHorizonTelegramAlert;
use App\Models\CommandLog;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Models\Setting;
use App\Models\TelegramUser;
use App\Policies\CommandLogPolicy;
use App\Policies\CommandProfilePolicy;
use App\Policies\DevicePolicy;
use App\Policies\SettingPolicy;
use App\Policies\TelegramUserPolicy;
use App\Services\Telegram\BotTokenResolver;
use Carbon\CarbonImmutable;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Horizon\Events\LongWaitDetected;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->registerGates();
        $this->configureTelegramToken();

        Event::listen(LongWaitDetected::class, [SendHorizonTelegramAlert::class, 'handleLongWait']);
        Event::listen(JobFailed::class, [SendHorizonTelegramAlert::class, 'handleJobFailed']);
    }

    protected function configureTelegramToken(): void
    {
        $token = app(BotTokenResolver::class)->resolveToken();

        if ($token !== null) {
            config(['nutgram.token' => $token]);
        }
    }

    protected function registerGates(): void
    {
        Gate::policy(Device::class, DevicePolicy::class);
        Gate::policy(CommandProfile::class, CommandProfilePolicy::class);
        Gate::policy(TelegramUser::class, TelegramUserPolicy::class);
        Gate::policy(CommandLog::class, CommandLogPolicy::class);
        Gate::policy(Setting::class, SettingPolicy::class);

        Gate::define('devices.viewAny', [DevicePolicy::class, 'viewAny']);
        Gate::define('devices.view', [DevicePolicy::class, 'view']);
        Gate::define('devices.create', [DevicePolicy::class, 'create']);
        Gate::define('devices.update', [DevicePolicy::class, 'update']);
        Gate::define('devices.delete', [DevicePolicy::class, 'delete']);
        Gate::define('devices.testConnection', [DevicePolicy::class, 'testConnection']);

        Gate::define('profiles.viewAny', [CommandProfilePolicy::class, 'viewAny']);
        Gate::define('profiles.view', [CommandProfilePolicy::class, 'view']);
        Gate::define('profiles.create', [CommandProfilePolicy::class, 'create']);
        Gate::define('profiles.update', [CommandProfilePolicy::class, 'update']);
        Gate::define('profiles.delete', [CommandProfilePolicy::class, 'delete']);

        Gate::define('telegram-users.viewAny', [TelegramUserPolicy::class, 'viewAny']);
        Gate::define('telegram-users.view', [TelegramUserPolicy::class, 'view']);
        Gate::define('telegram-users.update', [TelegramUserPolicy::class, 'update']);
        Gate::define('telegram-users.moderate', [TelegramUserPolicy::class, 'moderate']);
        Gate::define('telegram-users.delete', [TelegramUserPolicy::class, 'delete']);

        Gate::define('logs.viewAny', [CommandLogPolicy::class, 'viewAny']);
        Gate::define('logs.view', [CommandLogPolicy::class, 'view']);
        Gate::define('logs.export', [CommandLogPolicy::class, 'export']);

        Gate::define('settings.viewAny', [SettingPolicy::class, 'viewAny']);
        Gate::define('settings.update', [SettingPolicy::class, 'update']);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
