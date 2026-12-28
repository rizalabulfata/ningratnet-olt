<?php

namespace App\Console\Commands;

use App\Services\Mcp\McpServer;
use Illuminate\Console\Command;
use Throwable;

class McpServeCommand extends Command
{
    protected $signature = 'mcp:serve';

    protected $description = 'Run the read-only Ningrat OLT MCP server over stdio (JSON-RPC 2.0)';

    public function handle(McpServer $server): int
    {
        while (($line = fgets(STDIN)) !== false) {
            $trimmed = trim($line);

            if ($trimmed === '') {
                continue;
            }

            $decoded = json_decode($trimmed, true);

            if (! is_array($decoded)) {
                $this->writeStdout([
                    'jsonrpc' => '2.0',
                    'id' => null,
                    'error' => [
                        'code' => -32700,
                        'message' => 'Parse error',
                    ],
                ]);

                continue;
            }

            try {
                $response = $server->handleMessage($decoded);

                if ($response !== null) {
                    $this->writeStdout($response);
                }
            } catch (Throwable $e) {
                fwrite(STDERR, '[ningrat-olt-mcp] '.$e->getMessage()."\n");
                $this->writeStdout([
                    'jsonrpc' => '2.0',
                    'id' => $decoded['id'] ?? null,
                    'error' => [
                        'code' => -32603,
                        'message' => 'Internal server error',
                    ],
                ]);
            }
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writeStdout(array $payload): void
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES);

        if ($encoded === false) {
            return;
        }

        fwrite(STDOUT, $encoded."\n");
        fflush(STDOUT);
    }
}
