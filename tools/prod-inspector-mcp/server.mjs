#!/usr/bin/env node

import readline from 'node:readline';

const baseUrl = (process.env.PROD_OPS_URL || '').replace(/\/+$/, '');
const token = process.env.PROD_OPS_TOKEN || '';

const TOOLS = [
    {
        name: 'prod_health',
        description: 'Inspect production system, DB, Redis, Horizon, circuit breakers, and sync health.',
        inputSchema: { type: 'object', properties: {} },
    },
    {
        name: 'prod_devices',
        description: 'List sanitized production devices with circuit breaker state, active slots, and 24h Telnet metrics.',
        inputSchema: {
            type: 'object',
            properties: {
                device: { type: 'string', description: 'Optional device ID, name, or host filter' },
            },
        },
    },
    {
        name: 'prod_command_logs',
        description: 'Inspect recent redacted OLT command_logs.',
        inputSchema: {
            type: 'object',
            properties: {
                device_id: { type: 'integer' },
                status: { type: 'string', enum: ['success', 'failed', 'cached'] },
                action: { type: 'string' },
                limit: { type: 'integer' },
            },
        },
    },
    {
        name: 'prod_failed_jobs',
        description: 'Inspect Redis queue depths and recent redacted failed_jobs.',
        inputSchema: {
            type: 'object',
            properties: {
                limit: { type: 'integer' },
            },
        },
    },
    {
        name: 'prod_app_logs',
        description: 'Tail and redact storage/logs/laravel.log.',
        inputSchema: {
            type: 'object',
            properties: {
                lines: { type: 'integer' },
                level: { type: 'string' },
                grep: { type: 'string' },
            },
        },
    },
    {
        name: 'prod_diagnose_device',
        description: 'Run a read-only live Telnet diagnostic probe on an OLT and return timings + redacted transcript.',
        inputSchema: {
            type: 'object',
            properties: {
                device_id: { type: 'integer' },
                action: { type: 'string', description: 'Read-only ActionKey (default: device.info)' },
                params: { type: 'object' },
            },
            required: ['device_id'],
        },
    },
    {
        name: 'prod_test_profile_fixtures',
        description: 'Run stored sample_output parser fixtures for a command profile.',
        inputSchema: {
            type: 'object',
            properties: {
                profile_id: { type: 'integer' },
            },
            required: ['profile_id'],
        },
    },
    {
        name: 'prod_simulate_telegram',
        description: 'Dry-run simulate a Telegram bot command without sending messages or running Telnet.',
        inputSchema: {
            type: 'object',
            properties: {
                telegram_id: { type: 'integer' },
                text: { type: 'string' },
            },
            required: ['telegram_id', 'text'],
        },
    },
];

async function callApi(method, path, body = undefined) {
    if (!baseUrl || !token) {
        throw new Error('PROD_OPS_URL and PROD_OPS_TOKEN environment variables must be configured.');
    }

    const res = await fetch(`${baseUrl}${path}`, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            Authorization: `Bearer ${token}`,
        },
        body: body !== undefined ? JSON.stringify(body) : undefined,
    });

    const text = await res.text();
    let data;
    try {
        data = JSON.parse(text);
    } catch {
        data = { raw: text };
    }

    if (!res.ok) {
        throw new Error(`HTTP ${res.status}: ${JSON.stringify(data)}`);
    }

    return data;
}

function toQuery(params) {
    const qs = new URLSearchParams();
    for (const [k, v] of Object.entries(params || {})) {
        if (v !== undefined && v !== null && v !== '') {
            qs.set(k, String(v));
        }
    }
    const str = qs.toString();
    return str ? `?${str}` : '';
}

async function handleToolCall(name, args = {}) {
    switch (name) {
        case 'prod_health':
            return callApi('GET', '/api/ops/health');
        case 'prod_devices':
            return callApi('GET', `/api/ops/devices${toQuery({ device: args.device })}`);
        case 'prod_command_logs':
            return callApi('GET', `/api/ops/command-logs${toQuery(args)}`);
        case 'prod_failed_jobs':
            return callApi('GET', `/api/ops/failed-jobs${toQuery({ limit: args.limit })}`);
        case 'prod_app_logs':
            return callApi('GET', `/api/ops/app-logs${toQuery(args)}`);
        case 'prod_diagnose_device':
            return callApi('POST', `/api/ops/devices/${args.device_id}/diagnose`, {
                action: args.action || 'device.info',
                params: args.params || {},
            });
        case 'prod_test_profile_fixtures':
            return callApi('POST', `/api/ops/profiles/${args.profile_id}/test-fixtures`);
        case 'prod_simulate_telegram':
            return callApi('POST', '/api/ops/telegram/simulate', {
                telegram_id: args.telegram_id,
                text: args.text,
            });
        default:
            throw new Error(`Unknown tool: ${name}`);
    }
}

function send(msg) {
    process.stdout.write(`${JSON.stringify(msg)}\n`);
}

const rl = readline.createInterface({ input: process.stdin, crlfDelay: Infinity });

rl.on('line', async (line) => {
    const trimmed = line.trim();
    if (!trimmed) return;

    let req;
    try {
        req = JSON.parse(trimmed);
    } catch {
        return;
    }

    const { id, method, params } = req;

    try {
        if (method === 'initialize') {
            send({
                jsonrpc: '2.0',
                id,
                result: {
                    protocolVersion: '2024-11-05',
                    capabilities: { tools: {} },
                    serverInfo: { name: 'ningrat-olt-prod-inspector', version: '1.0.0' },
                },
            });
            return;
        }

        if (method === 'notifications/initialized') {
            return;
        }

        if (method === 'tools/list') {
            send({ jsonrpc: '2.0', id, result: { tools: TOOLS } });
            return;
        }

        if (method === 'tools/call') {
            const result = await handleToolCall(params?.name, params?.arguments);
            send({
                jsonrpc: '2.0',
                id,
                result: {
                    content: [{ type: 'text', text: JSON.stringify(result, null, 2) }],
                },
            });
            return;
        }

        if (id !== undefined) {
            send({ jsonrpc: '2.0', id, error: { code: -32601, message: `Method not found: ${method}` } });
        }
    } catch (err) {
        if (id !== undefined) {
            send({
                jsonrpc: '2.0',
                id,
                result: {
                    isError: true,
                    content: [{ type: 'text', text: err instanceof Error ? err.message : String(err) }],
                },
            });
        }
    }
});
