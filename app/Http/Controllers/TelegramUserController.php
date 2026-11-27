<?php

namespace App\Http\Controllers;

use App\Enums\TelegramUserRole;
use App\Enums\TelegramUserStatus;
use App\Jobs\SendTelegramNotificationJob;
use App\Models\TelegramUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
}
