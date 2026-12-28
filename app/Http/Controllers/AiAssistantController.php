<?php

namespace App\Http\Controllers;

use App\Services\Ai\AiClient;
use App\Services\Ai\AiConfigService;
use App\Services\Ai\AiLiveContextBuilder;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AiAssistantController extends Controller
{
    public function index(AiConfigService $configService, AiLiveContextBuilder $contextBuilder): Response
    {
        return Inertia::render('ai-assistant/Index', [
            'aiConfig' => $configService->toView(),
            'contextSummary' => $contextBuilder->summaryCounts(),
        ]);
    }

    public function stream(
        Request $request,
        AiConfigService $configService,
        AiLiveContextBuilder $contextBuilder,
        AiClient $client,
    ): StreamedResponse {
        $validated = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:50'],
            'messages.*.role' => ['required', 'string', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:32000'],
            'include_context' => ['nullable', 'boolean'],
        ]);

        /** @var list<array{role: string, content: string}> $messages */
        $messages = array_values(array_map(static fn (array $m): array => [
            'role' => (string) $m['role'],
            'content' => (string) $m['content'],
        ], $validated['messages']));

        return response()->stream(function () use ($configService, $contextBuilder, $client, $messages, $validated): void {
            @set_time_limit(0);

            echo ": connected\n\n";

            if (ob_get_level() > 0) {
                @ob_flush();
            }

            flush();

            $emit = static function (array $event): void {
                echo 'data: '.json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n\n";

                if (ob_get_level() > 0) {
                    @ob_flush();
                }

                flush();
            };

            $model = '';

            try {
                $runtime = $configService->resolveRuntimeConfig();
                $model = $runtime['model'];
                $includeContext = array_key_exists('include_context', $validated) && $validated['include_context'] !== null
                    ? (bool) $validated['include_context']
                    : $runtime['include_context'];

                if ($includeContext) {
                    for ($i = count($messages) - 1; $i >= 0; $i--) {
                        if ($messages[$i]['role'] === 'user') {
                            $messages[$i]['content'] = $contextBuilder->wrapForUserMessage($messages[$i]['content']);

                            break;
                        }
                    }
                }

                $client->streamChat($runtime, $messages, $emit);
            } catch (InvalidArgumentException $e) {
                $emit(['type' => 'error', 'message' => $e->getMessage()]);
            } catch (Throwable $e) {
                $emit(['type' => 'error', 'message' => $client->formatTransportError($e, $model)]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function export(Request $request, AiClient $client): HttpResponse
    {
        $validated = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:200'],
            'messages.*.role' => ['required', 'string', 'in:user,assistant,system'],
            'messages.*.content' => ['required', 'string', 'max:64000'],
        ]);

        /** @var list<array{role: string, content: string}> $messages */
        $messages = array_values(array_map(static fn (array $m): array => [
            'role' => (string) $m['role'],
            'content' => (string) $m['content'],
        ], $validated['messages']));

        $markdown = $client->exportMarkdown($messages);
        $filename = 'ningrat-olt-ai-'.now()->format('Ymd-His').'.md';

        return response($markdown, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
