<script module lang="ts">
    import { edit as aiSettingsEdit } from '@/routes/ai-settings';

    export const layout = {
        breadcrumbs: [
            {
                title: 'AI & MCP Settings',
                href: aiSettingsEdit(),
            },
        ],
    };
</script>

<script lang="ts">
    import { page, useForm } from '@inertiajs/svelte';
    import Check from '@lucide/svelte/icons/check';
    import Copy from '@lucide/svelte/icons/copy';
    import Plug from '@lucide/svelte/icons/plug';
    import ShieldExclamationPoint from '@lucide/svelte/icons/shield-exclamation-point';
    import Terminal from '@lucide/svelte/icons/terminal';
    import TriangleExclamationPoint from '@lucide/svelte/icons/triangle-exclamation-point';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import FormField from '@/components/FormField.svelte';
    import Heading from '@/components/Heading.svelte';
    import PasswordInput from '@/components/PasswordInput.svelte';
    import { Button } from '@/components/ui/button';
    import { Checkbox } from '@/components/ui/checkbox';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { Separator } from '@/components/ui/separator';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import { test as aiSettingsTest, update as aiSettingsUpdate } from '@/routes/ai-settings';

    type ProviderOption = {
        value: string;
        label: string;
        default_base_url: string;
        default_model: string;
        preset_models: string[];
        requires_api_key: boolean;
    };

    let {
        config,
        providers,
        mcp,
    }: {
        config: {
            provider: string;
            base_url: string;
            model: string;
            temperature: number;
            max_tokens: number;
            system_prompt: string;
            include_context: boolean;
            has_key: boolean;
            key_origins: Record<string, string>;
            insecure_transport_warning: boolean;
            load_warning: string | null;
            default_system_prompt: string;
        };
        providers: ProviderOption[];
        mcp: {
            server_name: string;
            version: string;
            protocol_version: string;
            command: string;
            args: string[];
            tools: Array<{ name: string; description: string }>;
            config_snippet: string;
        };
    } = $props();

    const canUpdate = $derived(page.props.auth?.can?.settings.update ?? false);

    const form = useForm(
        untrack(() => ({
            provider: config.provider,
            base_url: config.base_url,
            model: config.model,
            temperature: config.temperature,
            max_tokens: config.max_tokens,
            system_prompt: config.system_prompt,
            include_context: config.include_context,
            api_key: '',
            remove_key: false,
        })),
    );

    let testing = $state(false);
    let testResult = $state<{ ok: boolean; model: string; latency_ms: number; message: string } | null>(null);
    let copiedMcp = $state(false);

    const activeProvider = $derived(
        providers.find((p) => p.value === form.provider) ?? providers[0],
    );

    const storedOriginForActive = $derived(config.key_origins[form.provider] ?? null);

    function getXsrfToken(): string {
        const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

        return match ? decodeURIComponent(match[1]) : '';
    }

    function handleProviderChange(value: string) {
        form.provider = value;
        const opt = providers.find((p) => p.value === value);

        if (opt) {
            form.base_url = opt.default_base_url;
            form.model = opt.default_model;
        }

        form.api_key = '';
        form.remove_key = false;
        testResult = null;
    }

    function submit(e: SubmitEvent) {
        e.preventDefault();
        form.put(toUrl(aiSettingsUpdate()), {
            preserveScroll: true,
            onSuccess: () => {
                form.api_key = '';
                form.remove_key = false;
            },
            onError: () => notify.error('Please check the AI settings form.'),
        });
    }

    async function runTestConnection() {
        testing = true;
        testResult = null;

        try {
            const res = await fetch(toUrl(aiSettingsTest()), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': getXsrfToken(),
                },
                body: JSON.stringify({
                    provider: form.provider,
                    base_url: form.base_url,
                    model: form.model,
                    temperature: form.temperature,
                    max_tokens: form.max_tokens,
                    system_prompt: form.system_prompt,
                    include_context: form.include_context,
                    api_key: form.api_key || undefined,
                    remove_key: form.remove_key,
                }),
            });

            testResult = (await res.json()) as {
                ok: boolean;
                model: string;
                latency_ms: number;
                message: string;
            };
        } catch {
            testResult = {
                ok: false,
                model: form.model,
                latency_ms: 0,
                message: 'Network error while testing AI provider connection.',
            };
        } finally {
            testing = false;
        }
    }

    function copyMcpSnippet() {
        navigator.clipboard?.writeText(mcp.config_snippet);
        copiedMcp = true;
        notify.success('MCP configuration copied.');
        setTimeout(() => (copiedMcp = false), 1500);
    }
</script>

<AppHead title="AI & MCP Settings" />

<div class="space-y-8">
    <div class="space-y-4">
        <Heading
            variant="small"
            title="AI Assistant"
            description="Bring your own API key (encrypted at rest, origin-bound per provider). Requests are sent strictly from the server backend."
        />

        {#if config.load_warning}
            <div class="flex items-start gap-2 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-800 dark:text-amber-200">
                <TriangleExclamationPoint class="mt-0.5 size-4 shrink-0" />
                <span>{config.load_warning}</span>
            </div>
        {/if}

        {#if config.insecure_transport_warning}
            <div class="flex items-start gap-2 rounded-lg border border-red-500/30 bg-red-500/10 p-3 text-xs text-red-700 dark:text-red-300">
                <ShieldExclamationPoint class="mt-0.5 size-4 shrink-0" />
                <span>
                    Warning: Your base URL uses plain HTTP to a non-loopback host. API keys sent over unencrypted HTTP can be intercepted.
                </span>
            </div>
        {/if}

        <form onsubmit={submit} class="grid gap-4 rounded-xl border border-border bg-card p-5">
            <FormField label="Provider" forId="ai_provider" error={form.errors.provider}>
                <select
                    id="ai_provider"
                    value={form.provider}
                    disabled={!canUpdate}
                    onchange={(e) => handleProviderChange((e.currentTarget as HTMLSelectElement).value)}
                    class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                >
                    {#each providers as p (p.value)}
                        <option value={p.value}>{p.label}</option>
                    {/each}
                </select>
            </FormField>

            <FormField label="Base URL" forId="ai_base_url" error={form.errors.base_url}>
                <Input
                    id="ai_base_url"
                    bind:value={form.base_url}
                    disabled={!canUpdate}
                    placeholder={activeProvider?.default_base_url || 'https://api.example.com/v1'}
                />
            </FormField>

            <FormField label="Model" forId="ai_model" error={form.errors.model}>
                <Input
                    id="ai_model"
                    bind:value={form.model}
                    disabled={!canUpdate}
                    placeholder={activeProvider?.default_model || 'model-name'}
                />
                {#if activeProvider && activeProvider.preset_models.length > 0}
                    <div class="mt-1.5 flex flex-wrap gap-1">
                        {#each activeProvider.preset_models as preset (preset)}
                            <button
                                type="button"
                                disabled={!canUpdate}
                                class={`rounded border px-2 py-0.5 font-mono text-[11px] transition ${
                                    form.model === preset
                                        ? 'border-primary bg-primary/10 text-primary'
                                        : 'border-border bg-muted/40 text-muted-foreground hover:text-foreground'
                                }`}
                                onclick={() => (form.model = preset)}
                            >
                                {preset}
                            </button>
                        {/each}
                    </div>
                {/if}
            </FormField>

            <FormField
                label="API Key"
                forId="ai_api_key"
                error={form.errors.api_key}
                hint={
                    storedOriginForActive
                        ? `Stored key bound to ${storedOriginForActive}. Leave blank to keep it.`
                        : activeProvider?.requires_api_key
                          ? 'Required for this provider. Never echoed back after saving.'
                          : 'Optional for local/custom endpoints.'
                }
            >
                <PasswordInput
                    id="ai_api_key"
                    value={form.api_key}
                    disabled={!canUpdate || form.remove_key}
                    oninput={(e: Event) =>
                        (form.api_key = (e.currentTarget as HTMLInputElement).value)}
                    autocomplete="new-password"
                    placeholder={storedOriginForActive ? '••••••••' : ''}
                />
            </FormField>

            {#if storedOriginForActive && canUpdate}
                <div class="flex items-center gap-2">
                    <Checkbox
                        id="ai_remove_key"
                        checked={form.remove_key}
                        onCheckedChange={(v) => {
                            form.remove_key = Boolean(v);
                            if (form.remove_key) {
                                form.api_key = '';
                            }
                        }}
                    />
                    <Label for="ai_remove_key">Remove stored API key for {activeProvider?.label}</Label>
                </div>
            {/if}

            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Temperature" forId="ai_temperature" error={form.errors.temperature}>
                    <Input
                        id="ai_temperature"
                        type="number"
                        step="0.1"
                        min={0}
                        max={2}
                        disabled={!canUpdate}
                        bind:value={form.temperature}
                    />
                </FormField>

                <FormField label="Max Tokens" forId="ai_max_tokens" error={form.errors.max_tokens}>
                    <Input
                        id="ai_max_tokens"
                        type="number"
                        min={256}
                        max={32768}
                        disabled={!canUpdate}
                        bind:value={form.max_tokens}
                    />
                </FormField>
            </div>

            <FormField
                label="System Prompt (Optional)"
                forId="ai_system_prompt"
                error={form.errors.system_prompt}
                hint="Leave blank to use the built-in Ningrat OLT analyst prompt."
            >
                <textarea
                    id="ai_system_prompt"
                    bind:value={form.system_prompt}
                    disabled={!canUpdate}
                    rows={4}
                    placeholder={config.default_system_prompt}
                    class="w-full rounded-md border border-input bg-background px-3 py-2 text-xs outline-none focus:border-primary"
                ></textarea>
            </FormField>

            <div class="flex items-center gap-2">
                <Checkbox
                    id="ai_include_context"
                    checked={form.include_context}
                    disabled={!canUpdate}
                    onCheckedChange={(v) => (form.include_context = Boolean(v))}
                />
                <Label for="ai_include_context">
                    Attach sanitized live OLT context by default
                </Label>
            </div>

            {#if testResult}
                <div
                    class={`rounded-lg border p-3 text-xs ${
                        testResult.ok
                            ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                            : 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-300'
                    }`}
                >
                    <p class="font-medium">
                        {testResult.ok ? 'Connected' : 'Connection failed'} · {testResult.latency_ms} ms
                    </p>
                    <p class="mt-0.5 break-words">{testResult.message}</p>
                </div>
            {/if}

            {#if canUpdate}
                <div class="flex flex-wrap items-center gap-2 pt-2">
                    <Button type="submit" disabled={form.processing}>
                        Save Settings
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={testing}
                        onclick={runTestConnection}
                    >
                        <Plug class="mr-1.5 size-3.5" />
                        {testing ? 'Testing…' : 'Test Connection'}
                    </Button>
                </div>
            {/if}
        </form>
    </div>

    <Separator />

    <!-- Companion MCP Server Card -->
    <div class="space-y-4">
        <Heading
            variant="small"
            title="Companion MCP Server"
            description="Connect external AI agents (Claude Code, Cursor, Antigravity) to Ningrat OLT via read-only stdio JSON-RPC 2.0."
        />

        <div class="space-y-4 rounded-xl border border-border bg-card p-5">
            <div class="flex items-center justify-between gap-2 text-xs">
                <div class="flex items-center gap-2">
                    <Terminal class="size-4 text-primary" />
                    <span class="font-mono font-semibold">{mcp.server_name}</span>
                    <span class="text-muted-foreground">v{mcp.version} · protocol {mcp.protocol_version}</span>
                </div>
                <Button type="button" variant="outline" size="sm" onclick={copyMcpSnippet}>
                    {#if copiedMcp}
                        <Check class="mr-1.5 size-3.5 text-emerald-500" />
                        Copied
                    {:else}
                        <Copy class="mr-1.5 size-3.5" />
                        Copy JSON
                    {/if}
                </Button>
            </div>

            <pre class="overflow-x-auto rounded-lg border border-border bg-muted/50 p-3 font-mono text-xs">{mcp.config_snippet}</pre>

            <div class="space-y-2">
                <p class="text-xs font-medium text-muted-foreground">
                    Available Read-Only Tools ({mcp.tools.length})
                </p>
                <div class="grid gap-2 sm:grid-cols-2">
                    {#each mcp.tools as tool (tool.name)}
                        <div class="rounded-lg border border-border bg-muted/30 p-2.5">
                            <p class="font-mono text-xs font-medium text-foreground">{tool.name}</p>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">{tool.description}</p>
                        </div>
                    {/each}
                </div>
            </div>
        </div>
    </div>
</div>
