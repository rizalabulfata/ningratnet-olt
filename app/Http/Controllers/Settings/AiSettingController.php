<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AiProvider;
use App\Http\Controllers\Controller;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiConfigService;
use App\Services\Mcp\McpServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class AiSettingController extends Controller
{
    public function edit(AiConfigService $configService, McpServer $mcpServer): Response
    {
        return Inertia::render('settings/Ai', [
            'config' => $configService->toView(),
            'providers' => AiProvider::options(),
            'mcp' => $mcpServer->discoveryInfo(),
        ]);
    }

    public function update(Request $request, AiConfigService $configService): RedirectResponse
    {
        $validated = $request->validate([
            'provider' => ['required', Rule::enum(AiProvider::class)],
            'base_url' => ['nullable', 'string', 'max:500'],
            'model' => ['nullable', 'string', 'max:160'],
            'temperature' => ['required', 'numeric', 'min:0', 'max:2'],
            'max_tokens' => ['required', 'integer', 'min:256', 'max:32768'],
            'system_prompt' => ['nullable', 'string', 'max:8000'],
            'include_context' => ['boolean'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'remove_key' => ['nullable', 'boolean'],
        ]);

        try {
            $configService->save($validated);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['api_key' => $e->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('AI assistant settings saved.'),
        ]);

        return back();
    }

    public function test(Request $request, AiConfigService $configService, AiClient $client): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['required', Rule::enum(AiProvider::class)],
            'base_url' => ['nullable', 'string', 'max:500'],
            'model' => ['nullable', 'string', 'max:160'],
            'temperature' => ['nullable', 'numeric', 'min:0', 'max:2'],
            'max_tokens' => ['nullable', 'integer', 'min:256', 'max:32768'],
            'system_prompt' => ['nullable', 'string', 'max:8000'],
            'include_context' => ['nullable', 'boolean'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'remove_key' => ['nullable', 'boolean'],
        ]);

        try {
            $runtime = $configService->resolveRuntimeConfig($validated);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'ok' => false,
                'model' => (string) ($validated['model'] ?? ''),
                'latency_ms' => 0,
                'message' => $e->getMessage(),
            ], 422);
        }

        $result = $client->testConnection($runtime);

        return response()->json($result, $result['ok'] ? 200 : 502);
    }
}
