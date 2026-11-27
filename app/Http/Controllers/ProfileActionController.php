<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileActionRequest;
use App\Models\CommandProfile;
use App\Models\ProfileAction;
use App\Services\ProfileVersioningService;
use Illuminate\Http\RedirectResponse;

class ProfileActionController extends Controller
{
    public function upsert(
        ProfileActionRequest $request,
        CommandProfile $commandProfile,
        ProfileVersioningService $versioning,
    ): RedirectResponse {
        if ($commandProfile->is_system) {
            abort(403, 'System profiles cannot be modified.');
        }

        $validated = $request->validated();

        ProfileAction::query()->updateOrCreate(
            [
                'command_profile_id' => $commandProfile->id,
                'action_key' => $validated['action_key'],
            ],
            [
                'commands' => $validated['commands'],
                'parser' => $validated['parser'] ?? [],
                'is_write' => (bool) ($validated['is_write'] ?? false),
                'cache_ttl' => (int) $validated['cache_ttl'],
            ],
        );

        $versioning->snapshot($commandProfile, $request->user());

        return back()->with('success', "Action '{$validated['action_key']}' saved.");
    }

    public function revert(
        CommandProfile $commandProfile,
        string $actionKey,
        ProfileVersioningService $versioning,
    ): RedirectResponse {
        if ($commandProfile->is_system) {
            abort(403, 'System profiles cannot be modified.');
        }

        $commandProfile->actions()->where('action_key', $actionKey)->delete();
        $versioning->snapshot($commandProfile, request()->user());

        return back()->with('success', "Action '{$actionKey}' reverted to inherited.");
    }
}
