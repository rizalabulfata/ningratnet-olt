<?php

namespace App\Http\Controllers;

use App\Domain\Olt\ActionKey;
use App\Domain\Olt\ActionService;
use App\Domain\Olt\Parsers\DtoMapper;
use App\Domain\Olt\Parsers\ParserFactory;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class ParserTesterController extends Controller
{
    public function __invoke(
        Request $request,
        ParserFactory $parserFactory,
        DtoMapper $dtoMapper,
        ActionService $actionService,
    ): JsonResponse {
        $validated = $request->validate([
            'action_key' => ['required', Rule::enum(ActionKey::class)],
            'parser' => ['required', 'array'],
            'parser.type' => ['required', 'string', Rule::in($parserFactory->supportedTypes())],
            'parser.*' => ['nullable'],
            'raw_output' => ['nullable', 'string', 'max:131072'],
            'device_id' => ['nullable', 'integer', 'exists:devices,id'],
            'params' => ['nullable', 'array'],
        ]);

        $action = ActionKey::from((string) $validated['action_key']);
        $rawOutput = (string) ($validated['raw_output'] ?? '');

        if (isset($validated['device_id'])) {
            if ($action->isWrite() || $action === ActionKey::Raw) {
                return response()->json([
                    'message' => 'Live parser testing is only allowed for read-only actions.',
                ], 422);
            }

            /** @var Device $device */
            $device = Device::query()->findOrFail($validated['device_id']);

            /** @var array<string, scalar|null> $params */
            $params = is_array($validated['params'] ?? null) ? $validated['params'] : [];
            $liveResult = $actionService->run($device, $action, $params, $request->user(), forceFresh: true);
            $rawOutput = (string) ($liveResult->rawOutput ?? '');
        }

        try {
            /** @var array<string, mixed> $parserConfig */
            $parserConfig = $validated['parser'];
            $parsed = $parserFactory->parse($rawOutput, $parserConfig);
            $mapped = $dtoMapper->map($action, $parsed, $rawOutput);
            $serialized = $mapped->toArray();

            $unmatched = [];
            if (is_array($serialized['data']) && ! array_is_list($serialized['data'])) {
                foreach ($serialized['data'] as $field => $val) {
                    if ($val === null) {
                        $unmatched[] = $field;
                    }
                }
            }

            return response()->json([
                'parsed' => $parsed,
                'dto' => $serialized['data'],
                'partial' => $mapped->partial,
                'unmatched_fields' => $unmatched,
                'raw_output' => $rawOutput,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
