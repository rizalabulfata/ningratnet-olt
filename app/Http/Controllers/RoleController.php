<?php

namespace App\Http\Controllers;

use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(): Response
    {
        $roles = Role::query()
            ->withCount(['users', 'telegramUsers'])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->map(static fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
                'description' => $role->description,
                'is_system' => $role->is_system,
                'permissions' => $role->permissions ?? [],
                'users_count' => $role->users_count,
                'telegram_users_count' => $role->telegram_users_count,
            ]);

        return Inertia::render('roles/Index', [
            'roles' => $roles,
            'permissionCatalog' => Role::permissionCatalog(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ]);

        $allowed = Role::allPermissionKeys();
        $permissions = array_values(array_intersect(
            is_array($validated['permissions'] ?? null) ? $validated['permissions'] : [],
            $allowed,
        ));

        $slug = Str::slug($validated['name']);
        $baseSlug = $slug !== '' ? $slug : 'role';
        $candidate = $baseSlug;
        $suffix = 2;

        while (Role::query()->where('slug', $candidate)->exists()) {
            $candidate = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        Role::query()->create([
            'name' => $validated['name'],
            'slug' => $candidate,
            'description' => $validated['description'] ?? null,
            'is_system' => false,
            'permissions' => $permissions,
        ]);

        return back()->with('success', "Role '{$validated['name']}' created.");
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($role->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string'],
        ]);

        $allowed = Role::allPermissionKeys();
        $permissions = array_values(array_intersect($validated['permissions'], $allowed));

        $role->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'permissions' => $permissions,
        ]);

        return back()->with('success', "Role '{$role->name}' permissions updated.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        if ($role->is_system) {
            return back()->with('error', 'System roles cannot be deleted.');
        }

        $name = $role->name;
        $role->delete();

        return back()->with('success', "Role '{$name}' deleted.");
    }
}
