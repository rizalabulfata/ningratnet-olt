<?php

namespace App\Http\Middleware;

use App\Models\OpsAuditLog;
use App\Services\Ops\SecretRedactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyOpsReadOnlyToken
{
    public function __construct(
        private readonly SecretRedactor $redactor = new SecretRedactor,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('ops.enabled')) {
            abort(404);
        }

        /** @var array<int, string> $allowedIps */
        $allowedIps = config('ops.allowed_ips', []);

        if ($allowedIps !== [] && ! in_array($request->ip(), $allowedIps, true)) {
            abort(403, 'IP address not allowed.');
        }

        $expected = (string) config('ops.token', '');
        $provided = (string) $request->bearerToken();

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            abort(401, 'Invalid ops inspector token.');
        }

        $start = hrtime(true);
        $statusCode = 500;

        try {
            $response = $next($request);
            $statusCode = $response->getStatusCode();

            return $response;
        } finally {
            $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);
            $query = $this->redactor->redactArray($request->query());

            OpsAuditLog::query()->create([
                'token_label' => substr(hash('sha256', $provided), 0, 12),
                'ip' => $request->ip(),
                'method' => $request->method(),
                'path' => mb_substr($request->path(), 0, 255),
                'query_params' => $query !== [] ? $query : null,
                'status_code' => $statusCode,
                'duration_ms' => $durationMs,
            ]);
        }
    }
}
