<?php

namespace App\Http\Controllers;

use App\Enums\DeviceStatus;
use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\DeviceGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DeviceController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $vendor = (string) $request->query('vendor', '');
        $groupId = $request->query('group_id');
        $type = (string) $request->query('type', '');

        $allowedSorts = ['name', 'host', 'vendor', 'type', 'status', 'last_seen_at'];
        $sort = in_array((string) $request->query('sort'), $allowedSorts, true)
            ? (string) $request->query('sort')
            : 'name';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        $devices = Device::query()
            ->with(['group:id,name', 'commandProfile:id,name'])
            ->when($search !== '', static function ($query) use ($search): void {
                $like = '%'.strtolower($search).'%';
                $query->where(static function ($inner) use ($like): void {
                    $inner->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(host) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(vendor) LIKE ?', [$like]);
                });
            })
            ->when($status !== '', static fn ($query) => $query->where('status', $status))
            ->when($vendor !== '', static fn ($query) => $query->where('vendor', $vendor))
            ->when($groupId !== null && $groupId !== '', static fn ($query) => $query->where('group_id', (int) $groupId))
            ->when($type !== '', static fn ($query) => $query->where('type', $type))
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString()
            ->through(static fn (Device $device): array => [
                'id' => $device->id,
                'name' => $device->name,
                'host' => $device->host,
                'port' => $device->port,
                'type' => $device->type->value,
                'vendor' => $device->vendor,
                'model' => $device->model,
                'status' => $device->status->value,
                'is_active' => $device->is_active,
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                'group' => $device->group ? [
                    'id' => $device->group->id,
                    'name' => $device->group->name,
                ] : null,
                'command_profile' => $device->commandProfile ? [
                    'id' => $device->commandProfile->id,
                    'name' => $device->commandProfile->name,
                ] : null,
            ]);

        $groups = DeviceGroup::query()->orderBy('name')->get(['id', 'name']);
        $vendors = Device::query()
            ->whereNotNull('vendor')
            ->distinct()
            ->orderBy('vendor')
            ->pluck('vendor')
            ->values();

        return Inertia::render('devices/Index', [
            'devices' => $devices,
            'groups' => $groups,
            'vendors' => $vendors,
            'statuses' => array_map(static fn (DeviceStatus $s): array => ['value' => $s->value, 'label' => $s->label()], DeviceStatus::cases()),
            'types' => array_map(static fn (DeviceType $t): array => ['value' => $t->value, 'label' => $t->label()], DeviceType::cases()),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'vendor' => $vendor,
                'group_id' => $groupId !== null ? (string) $groupId : '',
                'type' => $type,
                'sort' => $sort,
                'direction' => $direction,
            ],
        ]);
    }

    public function bulkStatus(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:devices,id'],
            'is_active' => ['required', 'boolean'],
        ]);

        Device::query()
            ->whereIn('id', $validated['ids'])
            ->update(['is_active' => (bool) $validated['is_active']]);

        $verb = $validated['is_active'] ? 'activated' : 'deactivated';

        return back()->with('success', count($validated['ids'])." device(s) {$verb}.");
    }
}
