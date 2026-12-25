<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $locale = HandleLocale::apply($request);

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => $locale,
            'auth' => [
                'user' => $user,
                'can' => $user ? [
                    'devices' => [
                        'viewAny' => Gate::forUser($user)->allows('devices.viewAny'),
                        'create' => Gate::forUser($user)->allows('devices.create'),
                        'update' => Gate::forUser($user)->allows('devices.update'),
                        'delete' => Gate::forUser($user)->allows('devices.delete'),
                    ],
                    'profiles' => [
                        'viewAny' => Gate::forUser($user)->allows('profiles.viewAny'),
                        'create' => Gate::forUser($user)->allows('profiles.create'),
                        'update' => Gate::forUser($user)->allows('profiles.update'),
                        'delete' => Gate::forUser($user)->allows('profiles.delete'),
                    ],
                    'telegramUsers' => [
                        'viewAny' => Gate::forUser($user)->allows('telegram-users.viewAny'),
                        'moderate' => Gate::forUser($user)->allows('telegram-users.moderate'),
                    ],
                    'logs' => [
                        'viewAny' => Gate::forUser($user)->allows('logs.viewAny'),
                        'export' => Gate::forUser($user)->allows('logs.export'),
                    ],
                    'settings' => [
                        'viewAny' => Gate::forUser($user)->allows('settings.viewAny'),
                        'update' => Gate::forUser($user)->allows('settings.update'),
                    ],
                    'users' => [
                        'manage' => Gate::forUser($user)->allows('users.manage'),
                    ],
                    'roles' => [
                        'manage' => Gate::forUser($user)->allows('roles.manage'),
                    ],
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
