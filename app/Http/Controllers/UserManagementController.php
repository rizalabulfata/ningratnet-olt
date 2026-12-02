<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\TelegramUser;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserManagementController extends Controller
{
    public function index(): Response
    {
        $users = User::query()
            ->with('roleModel:id,name,slug')
            ->orderBy('name')
            ->get()
            ->map(static fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role->value,
                'role_id' => $u->role_id,
                'role_name' => $u->roleModel?->name ?? $u->role->label(),
                'telegram_id' => $u->telegram_id,
                'created_at' => $u->created_at?->toIso8601String(),
            ]);

        $roles = Role::query()
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        $telegramUsers = TelegramUser::query()
            ->orderBy('name')
            ->get(['id', 'telegram_id', 'name', 'username']);

        return Inertia::render('users/Index', [
            'users' => $users,
            'roles' => $roles,
            'telegramUsers' => $telegramUsers,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'telegram_id' => ['nullable', 'integer'],
        ]);

        /** @var Role $role */
        $role = Role::query()->findOrFail($validated['role_id']);

        User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role_id' => $role->id,
            'role' => $role->slug === 'admin' ? UserRole::SuperAdmin : UserRole::Operator,
            'telegram_id' => $validated['telegram_id'] ?? null,
            'email_verified_at' => now(),
        ]);

        return back()->with('success', "User '{$validated['name']}' created.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:8'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'telegram_id' => ['nullable', 'integer'],
        ]);

        /** @var Role $role */
        $role = Role::query()->findOrFail($validated['role_id']);

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role_id' => $role->id,
            'role' => $role->slug === 'admin' ? UserRole::SuperAdmin : UserRole::Operator,
            'telegram_id' => $validated['telegram_id'] ?? null,
        ];

        if (is_string($validated['password'] ?? null) && $validated['password'] !== '') {
            $data['password'] = Hash::make($validated['password']);
        }

        $user->update($data);

        return back()->with('success', "User '{$user->name}' updated.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($request->user()?->id === $user->id) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        $name = $user->name;
        $user->delete();

        return back()->with('success', "User '{$name}' deleted.");
    }
}
