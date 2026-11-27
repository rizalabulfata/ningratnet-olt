<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessTelegramUpdateJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $decoded = json_decode($payload, true);

        if (! is_array($decoded) || ! isset($decoded['update_id'])) {
            return response()->json(['ok' => false, 'error' => 'Invalid update payload.'], 400);
        }

        ProcessTelegramUpdateJob::dispatch($payload);

        return response()->json(['ok' => true]);
    }
}
