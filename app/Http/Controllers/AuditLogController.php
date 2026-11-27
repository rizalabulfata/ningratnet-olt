<?php

namespace App\Http\Controllers;

use App\Domain\Olt\ActionKey;
use App\Models\CommandLog;
use App\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $deviceId = $request->query('device_id');
        $actionKey = (string) $request->query('action_key', '');
        $status = (string) $request->query('status', '');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');

        $allowedSorts = ['created_at', 'duration_ms', 'status', 'action_key'];
        $sort = in_array((string) $request->query('sort'), $allowedSorts, true)
            ? (string) $request->query('sort')
            : 'created_at';
        $direction = $request->query('direction') === 'asc' ? 'asc' : 'desc';

        $logs = CommandLog::query()
            ->with(['device:id,name,host'])
            ->when($search !== '', static function ($query) use ($search): void {
                $like = '%'.strtolower($search).'%';
                $query->where(static function ($inner) use ($like): void {
                    $inner->whereRaw('LOWER(action_key) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(error) LIKE ?', [$like])
                        ->orWhereHas('device', static fn ($d) => $d->whereRaw('LOWER(name) LIKE ?', [$like]));
                });
            })
            ->when($deviceId !== null && $deviceId !== '', static fn ($q) => $q->where('device_id', (int) $deviceId))
            ->when($actionKey !== '', static fn ($q) => $q->where('action_key', $actionKey))
            ->when($status !== '', static fn ($q) => $q->where('status', $status))
            ->when($dateFrom !== '', static fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo !== '', static fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->orderBy($sort, $direction)
            ->paginate(25)
            ->withQueryString()
            ->through(static fn (CommandLog $log): array => [
                'id' => $log->id,
                'device' => $log->device !== null
                    ? ['id' => $log->device->id, 'name' => $log->device->name, 'host' => $log->device->host]
                    : null,
                'actor_type' => $log->actor_type,
                'actor_id' => $log->actor_id,
                'action_key' => $log->action_key,
                'status' => $log->status,
                'duration_ms' => $log->duration_ms,
                'error' => $log->error !== null ? mb_strimwidth($log->error, 0, 200, '…') : null,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        $devices = Device::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (Device $d): array => ['id' => $d->id, 'name' => $d->name])
            ->all();

        $actionKeys = array_map(
            static fn (ActionKey $key): array => ['value' => $key->value, 'label' => $key->label()],
            ActionKey::cases(),
        );

        return Inertia::render('audit-logs/Index', [
            'logs' => $logs,
            'devices' => $devices,
            'actionKeys' => $actionKeys,
            'statuses' => [
                ['value' => 'success', 'label' => 'Success'],
                ['value' => 'failed', 'label' => 'Failed'],
                ['value' => 'timeout', 'label' => 'Timeout'],
                ['value' => 'cached', 'label' => 'Cached'],
            ],
            'filters' => [
                'search' => $search,
                'device_id' => $deviceId !== null ? (string) $deviceId : '',
                'action_key' => $actionKey,
                'status' => $status,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'sort' => $sort,
                'direction' => $direction,
            ],
        ]);
    }

    public function export(Request $request): HttpResponse
    {
        Gate::authorize('logs.export');

        $search = trim((string) $request->query('search', ''));
        $deviceId = $request->query('device_id');
        $actionKey = (string) $request->query('action_key', '');
        $status = (string) $request->query('status', '');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');

        $logs = CommandLog::query()
            ->with(['device:id,name'])
            ->when($search !== '', static function ($query) use ($search): void {
                $like = '%'.strtolower($search).'%';
                $query->whereRaw('LOWER(action_key) LIKE ?', [$like])
                    ->orWhereHas('device', static fn ($d) => $d->whereRaw('LOWER(name) LIKE ?', [$like]));
            })
            ->when($deviceId !== null && $deviceId !== '', static fn ($q) => $q->where('device_id', (int) $deviceId))
            ->when($actionKey !== '', static fn ($q) => $q->where('action_key', $actionKey))
            ->when($status !== '', static fn ($q) => $q->where('status', $status))
            ->when($dateFrom !== '', static fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo !== '', static fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->orderBy('created_at', 'desc')
            ->limit(10_000)
            ->get();

        $rows = [];
        $rows[] = implode(',', ['ID', 'Device', 'Action', 'Status', 'Duration (ms)', 'Error', 'Executed At']);

        foreach ($logs as $log) {
            $rows[] = implode(',', [
                $log->id,
                '"'.str_replace('"', '""', $log->device !== null ? $log->device->name : '').'"',
                '"'.str_replace('"', '""', $log->action_key).'"',
                $log->status,
                $log->duration_ms,
                '"'.str_replace('"', '""', $log->error ?? '').'"',
                $log->created_at?->toIso8601String() ?? '',
            ]);
        }

        return response(implode("\n", $rows), 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="audit-logs-'.now()->format('Y-m-d').'.csv"',
        ]);
    }
}
