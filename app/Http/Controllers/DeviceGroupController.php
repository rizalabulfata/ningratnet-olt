<?php

namespace App\Http\Controllers;

use App\Models\DeviceGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeviceGroupController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:device_groups,name'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        DeviceGroup::query()->create($validated);

        return back()->with('success', 'Device group created.');
    }

    public function update(Request $request, DeviceGroup $group): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('device_groups', 'name')->ignore($group->id)],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $group->update($validated);

        return back()->with('success', 'Device group updated.');
    }

    public function destroy(DeviceGroup $group): RedirectResponse
    {
        $group->delete();

        return back()->with('success', 'Device group deleted.');
    }
}
