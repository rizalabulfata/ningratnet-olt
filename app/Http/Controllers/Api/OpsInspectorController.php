<?php

namespace App\Http\Controllers\Api;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\Parsers\DtoMapper;
use App\Domain\Olt\Parsers\ParserFactory;
use App\Domain\Olt\Profiles\ProfileResolver;
use App\Http\Controllers\Controller;
use App\Models\CommandProfile;
use App\Models\Device;
use App\Services\Ops\OpsInspectorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Throwable;

class OpsInspectorController extends Controller
{
    public function health(OpsInspectorService $inspector): JsonResponse
    {
        return response()->json($inspector->health());
    }

    public function devices(Request $request, OpsInspectorService $inspector): JsonResponse
    {
        $filter = is_string($request->query('device')) ? $request->query('device') : null;

        return response()->json(['devices' => $inspector->devices($filter)]);
    }

    public function deviceDetail(Device $device, OpsInspectorService $inspector): JsonResponse
    {
        return response()->json($inspector->deviceDetail($device));
    }

    public function commandLogs(Request $request, OpsInspectorService $inspector): JsonResponse
    {
        $deviceId = $request->query('device_id') !== null ? (int) $request->query('device_id') : null;
        $status = is_string($request->query('status')) ? $request->query('status') : null;
        $action = is_string($request->query('action')) ? $request->query('action') : null;
        $limit = $request->query('limit') !== null ? (int) $request->query('limit') : 50;

        return response()->json([
            'logs' => $inspector->commandLogs($deviceId, $status, $action, $limit),
        ]);
    }

    public function failedJobs(Request $request, OpsInspectorService $inspector): JsonResponse
    {
        $limit = $request->query('limit') !== null ? (int) $request->query('limit') : 20;

        return response()->json($inspector->queueInspect($limit));
    }

    public function appLogs(Request $request, OpsInspectorService $inspector): JsonResponse
    {
        $lines = $request->query('lines') !== null ? (int) $request->query('lines') : 100;
        $level = is_string($request->query('level')) ? $request->query('level') : null;
        $grep = is_string($request->query('grep')) ? $request->query('grep') : null;

        return response()->json($inspector->appLogs($lines, $level, $grep));
    }

    public function diagnose(Request $request, Device $device, OpsInspectorService $inspector): JsonResponse
    {
        if (! config('ops.allow_live_diagnose', true)) {
            return response()->json(['ok' => false, 'error' => 'Live diagnostics are disabled.'], 403);
        }

        $validated = $request->validate([
            'action' => ['nullable', 'string'],
            'params' => ['nullable', 'array'],
        ]);

        $actionValue = (string) ($validated['action'] ?? ActionKey::DeviceInfo->value);
        $action = ActionKey::tryFrom($actionValue);

        if ($action === null) {
            return response()->json(['ok' => false, 'error' => "Invalid action '{$actionValue}'."], 422);
        }

        if ($action->isWrite() || $action === ActionKey::Raw) {
            return response()->json(['ok' => false, 'error' => "Action '{$action->value}' is blocked in read-only mode."], 403);
        }

        /** @var array<string, scalar|null> $params */
        $params = is_array($validated['params'] ?? null) ? $validated['params'] : [];

        try {
            return response()->json($inspector->diagnoseDevice($device, $action, $params));
        } catch (InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 403);
        }
    }

    public function testFixtures(
        CommandProfile $commandProfile,
        ProfileResolver $resolver,
        ParserFactory $parserFactory,
        DtoMapper $dtoMapper,
    ): JsonResponse {
        $resolved = $resolver->resolve($commandProfile);
        $results = [];
        $passed = 0;
        $failed = 0;

        foreach ($resolved->actions as $action) {
            $sample = $action->sample_output;

            if (! is_string($sample) || trim($sample) === '') {
                continue;
            }

            $actionKey = ActionKey::tryFrom($action->action_key);

            if ($actionKey === null) {
                continue;
            }

            try {
                $parsed = is_array($action->parser) && $action->parser !== []
                    ? $parserFactory->parse($sample, $action->parser)
                    : [];

                $mapped = $dtoMapper->map($actionKey, $parsed, $sample);
                $ok = $mapped->success && ! $mapped->partial;
                $ok ? $passed++ : $failed++;

                $results[] = [
                    'action_key' => $action->action_key,
                    'passed' => $ok,
                    'partial' => $mapped->partial,
                    'count' => is_array($mapped->data) ? count($mapped->data) : null,
                    'error' => $mapped->error,
                ];
            } catch (Throwable $e) {
                $failed++;
                $results[] = [
                    'action_key' => $action->action_key,
                    'passed' => false,
                    'partial' => false,
                    'count' => null,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return response()->json([
            'passed' => $passed,
            'failed' => $failed,
            'results' => $results,
        ]);
    }

    public function simulateTelegram(Request $request, OpsInspectorService $inspector): JsonResponse
    {
        $validated = $request->validate([
            'telegram_id' => ['required', 'integer'],
            'text' => ['required', 'string', 'max:500'],
        ]);

        return response()->json($inspector->simulateTelegramCommand(
            (int) $validated['telegram_id'],
            (string) $validated['text'],
        ));
    }
}
