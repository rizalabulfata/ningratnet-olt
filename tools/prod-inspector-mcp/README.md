# Production Inspector MCP Server (`ningrat-olt`)

Zero-dependency Node.js (>= 20) MCP server that exposes read-only production diagnostics from `/api/ops/*` to AI coding agents.

## 1. Enable on Production Server

Add to production `.env`:

```env
OPS_INSPECTOR_ENABLED=true
OPS_INSPECTOR_TOKEN=<64-char-random-hex>
OPS_INSPECTOR_ALLOWED_IPS=<your-office-or-vpn-ip>
```

Run `php artisan migrate --force` and `php artisan config:cache`.

## 2. Register in Your Local MCP Config

Add to `~/.gemini/antigravity-cli/mcp_config.json` (or your MCP client config):

```json
{
  "mcpServers": {
    "ningrat-olt-prod": {
      "command": "node",
      "args": ["/large-file/Developer/PHP/Laravel/ningrat-olt/tools/prod-inspector-mcp/server.mjs"],
      "env": {
        "PROD_OPS_URL": "https://your-production-domain.example",
        "PROD_OPS_TOKEN": "<64-char-random-hex>"
      }
    }
  }
}
```
