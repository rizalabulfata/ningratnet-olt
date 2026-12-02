<?php

namespace App\Http\Controllers;

use App\Enums\TelegramUserRole;
use App\Enums\TelegramUserStatus;
use App\Jobs\SendTelegramNotificationJob;
use App\Models\Device;
use App\Models\DeviceGroup;
use App\Models\Role;
use App\Models\TelegramUser;
use App\Services\Telegram\TelegramAccessGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TelegramUserController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $role = (string) $request->query('role', '');

        $users = TelegramUser::query()
            ->withCount(['devices', 'deviceGroups'])
            ->when($search !== '', static function ($query) use ($search): void {
                $like = '%'.strtolower($search).'%';
                $query->where(static function ($inner) use ($like): void {
                    $inner->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(username) LIKE ?', [$like])
                        ->orWhere('telegram_id', 'like', $like);
                });
            })
            ->when($status !== '', static fn ($query) => $query->where('status', $status))
            ->when($role !== '', static fn ($query) => $query->where('role', $role))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'active' THEN 1 ELSE 2 END")
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(static fn (TelegramUser $user): array => [
                'id' => $user->id,
                'telegram_id' => $user->telegram_id,
                'username' => $user->username,
                'name' => $user->name,
                'status' => $user->status->value,
                'role' => $user->role->value,
                'last_seen_at' => $user->last_seen_at?->toIso8601String(),
                'devices_count' => $user->devices_count,
                'device_groups_count' => $user->device_groups_count,
            ]);

        return Inertia::render('telegram-users/Index', [
            'users' => $users,
            'statuses' => array_map(static fn (TelegramUserStatus $s): array => ['value' => $s->value, 'label' => $s->label()], TelegramUserStatus::cases()),
            'roles' => array_map(static fn (TelegramUserRole $r): array => ['value' => $r->value, 'label' => $r->label()], TelegramUserRole::cases()),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'role' => $role,
            ],
        ]);
    }

    public function moderate(Request $request, TelegramUser $telegramUser): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:approve,reject,block,unblock'],
        ]);

        $action = $validated['action'];

        $newStatus = match ($action) {
            'approve', 'unblock' => TelegramUserStatus::Active,
            'reject', 'block' => TelegramUserStatus::Blocked,
            default => abort(422, 'Invalid moderation action.'),
        };

        $telegramUser->update(['status' => $newStatus]);

        if ($action === 'approve') {
            SendTelegramNotificationJob::dispatch(
                $telegramUser->telegram_id,
                '✅ Your account has been approved! Send /help to see available commands.',
            );
        }

        return back()->with('success', "User '{$telegramUser->name}' updated ({$newStatus->label()}).");
    }

    public function edit(TelegramUser $telegramUser, TelegramAccessGuard $guard): Response
    {
        $telegramUser->load(['devices:id', 'deviceGroups:id']);

        return Inertia::render('telegram-users/Edit', [
            'telegramUser' => [
                'id' => $telegramUser->id,
                'telegram_id' => $telegramUser->telegram_id,
                'username' => $telegramUser->username,
                'name' => $telegramUser->name,
                'status' => $telegramUser->status->value,
                'role' => $telegramUser->role->value,
                'role_id' => $telegramUser->role_id,
                'device_ids' => $telegramUser->devices->pluck('id')->values()->all(),
                'device_group_ids' => $telegramUser->deviceGroups->pluck('id')->values()->all(),
            ],
            'roles' => array_map(
                static fn (TelegramUserRole $r): array => ['value' => $r->value, 'label' => $r->label()],
                TelegramUserRole::cases(),
            ),
            'policyRoles' => Role::query()->orderBy('name')->get(['id', 'name', 'slug']),
            'devices' => Device::query()->orderBy('name')->get(['id', 'name', 'host', 'group_id', 'is_active']),
            'groups' => DeviceGroup::query()->orderBy('name')->get(['id', 'name']),
            'effectiveCount' => $guard->accessibleDevices($telegramUser)->count(),
        ]);
    }

    public function update(
        Request $request,
        TelegramUser $telegramUser,
        TelegramAccessGuard $guard,
    ): RedirectResponse {
        $validated = $request->validate([
            'role' => ['required', Rule::enum(TelegramUserRole::class)],
            'role_id' => ['nullable', 'integer', 'exists:roles,id'],
            'device_ids' => ['nullable', 'array'],
            'device_ids.*' => ['integer', 'exists:devices,id'],
            'device_group_ids' => ['nullable', 'array'],
            'device_group_ids.*' => ['integer', 'exists:device_groups,id'],
        ]);

        $telegramUser->update([
            'role' => $validated['role'],
            'role_id' => $validated['role_id'] ?? $telegramUser->role_id,
        ]);

        $telegramUser->devices()->sync($validated['device_ids'] ?? []);
        $telegramUser->deviceGroups()->sync($validated['device_group_ids'] ?? []);

        $guard->invalidateCache($telegramUser);

        return back()->with('success', "Updated role and scopes for '{$telegramUser->name}'.");
    }
}
