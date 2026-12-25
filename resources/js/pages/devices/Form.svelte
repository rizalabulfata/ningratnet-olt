<script lang="ts">
    import { Link, page, useForm } from '@inertiajs/svelte';
    import Wifi from '@lucide/svelte/icons/wifi';
    import { untrack } from 'svelte';
    import FormField from '@/components/FormField.svelte';
    import PasswordInput from '@/components/PasswordInput.svelte';
    import { Button } from '@/components/ui/button';
    import { Checkbox } from '@/components/ui/checkbox';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { t } from '@/lib/i18n.svelte';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import {
        index as devicesIndex,
        store as devicesStore,
        testConnection as deviceTestConnection,
        update as devicesUpdate,
    } from '@/routes/devices';

    export type DeviceFormModel = {
        id: number;
        name: string;
        host: string;
        port: number;
        transport: string;
        web_port: number | null;
        type: string;
        vendor: string | null;
        model: string | null;
        command_profile_id: number | null;
        group_id: number | null;
        driver: string | null;
        username: string;
        has_enable_password: boolean;
        web_username: string | null;
        has_web_password: boolean;
        max_sessions: number;
        is_active: boolean;
        tags: string[];
    };

    let {
        device = null,
        groups,
        profiles,
        types,
        transports,
        drivers,
    }: {
        device?: DeviceFormModel | null;
        groups: Array<{ id: number; name: string }>;
        profiles: Array<{ id: number; name: string; vendor: string | null }>;
        types: Array<{ value: string; label: string }>;
        transports: Array<{ value: string; label: string }>;
        drivers: Array<{ value: string; label: string }>;
    } = $props();

    const isEdit = $derived(device !== null);
    const can = $derived(page.props.auth?.can);

    let tagsInput = $state(untrack(() => device?.tags.join(', ') ?? ''));
    let testingConnection = $state(false);
    let testResult = $state<{
        success: boolean;
        message: string;
        latency_ms: number;
    } | null>(null);

    const form = useForm(
        untrack(() => ({
            name: device?.name ?? '',
            host: device?.host ?? '',
            port: device?.port ?? 23,
            transport: device?.transport ?? 'telnet',
            web_port: device?.web_port ?? 80,
            type: device?.type ?? 'olt',
            vendor: device?.vendor ?? '',
            model: device?.model ?? '',
            command_profile_id: device?.command_profile_id
                ? String(device.command_profile_id)
                : '',
            group_id: device?.group_id ? String(device.group_id) : '',
            driver: device?.driver ?? '',
            username: device?.username ?? '',
            password: '',
            enable_password: '',
            clear_enable_password: false,
            web_username: device?.web_username ?? '',
            web_password: '',
            clear_web_password: false,
            max_sessions: device?.max_sessions ?? 1,
            is_active: device?.is_active ?? true,
            tags: device?.tags ?? [],
        })),
    );

    function submit(e: SubmitEvent) {
        e.preventDefault();

        form.tags = tagsInput
            .split(',')
            .map((t) => t.trim())
            .filter((t) => t !== '');

        const payloadTransform = (data: {
            command_profile_id: string;
            group_id: string;
            driver: string;
            vendor: string;
            model: string;
            [key: string]: unknown;
        }) => ({
            ...data,
            command_profile_id: data.command_profile_id
                ? Number(data.command_profile_id)
                : null,
            group_id: data.group_id ? Number(data.group_id) : null,
            driver: data.driver || null,
            vendor: data.vendor || null,
            model: data.model || null,
        });

        if (isEdit && device) {
            form.transform(payloadTransform).put(toUrl(devicesUpdate(device.id)), {
                preserveScroll: true,
                onSuccess: () => {
                    form.password = '';
                    form.enable_password = '';
                    notify.success(t('devices.toast.updated'));
                },
                onError: () => notify.error(t('devices.toast.fix_form')),
            });
        } else {
            form.transform(payloadTransform).post(toUrl(devicesStore()), {
                onError: () => notify.error(t('devices.toast.fix_form')),
            });
        }
    }

    async function runConnectionTest() {
        if (!device) {
            return;
        }

        testingConnection = true;
        testResult = null;

        try {
            const csrf =
                document
                    .querySelector('meta[name="csrf-token"]')
                    ?.getAttribute('content') ?? '';
            const res = await fetch(toUrl(deviceTestConnection(device.id)), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
            });

            if (res.ok) {
                testResult = (await res.json()) as {
                    success: boolean;
                    message: string;
                    latency_ms: number;
                };
            } else {
                testResult = {
                    success: false,
                    message: t('common.http_error', { status: res.status }),
                    latency_ms: 0,
                };
            }
        } catch {
            testResult = {
                success: false,
                message: t('devices.form.test_network_error'),
                latency_ms: 0,
            };
        } finally {
            testingConnection = false;
        }
    }
</script>

<form onsubmit={submit} class="grid max-w-3xl gap-6">
    <div class="grid gap-4 rounded-xl border border-border bg-card p-6 sm:grid-cols-2">
        <FormField label={t('devices.form.name')} forId="name" error={form.errors.name} required>
            <Input id="name" bind:value={form.name} placeholder="OLT-CORE-01" />
        </FormField>

        <FormField label={t('common.type')} forId="type" error={form.errors.type} required>
            <select
                id="type"
                bind:value={form.type}
                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
            >
                {#each types as typ (typ.value)}
                    <option value={typ.value}>{typ.label}</option>
                {/each}
            </select>
        </FormField>

        <FormField label={t('devices.form.host')} forId="host" error={form.errors.host} required>
            <Input id="host" bind:value={form.host} placeholder="10.10.1.10" />
        </FormField>

        <FormField label={t('devices.form.port')} forId="port" error={form.errors.port} required>
            <Input id="port" type="number" min={1} max={65535} bind:value={form.port} />
        </FormField>

        <FormField label={t('devices.form.transport')} forId="transport" error={form.errors.transport} required>
            <select
                id="transport"
                bind:value={form.transport}
                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
            >
                {#each transports as tr (tr.value)}
                    <option value={tr.value}>{tr.label}</option>
                {/each}
            </select>
        </FormField>

        <FormField label={t('common.vendor')} forId="vendor" error={form.errors.vendor}>
            <Input id="vendor" bind:value={form.vendor} placeholder="ZTE" />
        </FormField>

        <FormField label={t('devices.form.model')} forId="model" error={form.errors.model}>
            <Input id="model" bind:value={form.model} placeholder="C320" />
        </FormField>

        <FormField
            label={t('devices.form.command_profile')}
            forId="command_profile_id"
            error={form.errors.command_profile_id}
        >
            <select
                id="command_profile_id"
                bind:value={form.command_profile_id}
                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
            >
                <option value="">{t('common.none')}</option>
                {#each profiles as p (p.id)}
                    <option value={String(p.id)}>
                        {p.name}{p.vendor ? ` (${p.vendor})` : ''}
                    </option>
                {/each}
            </select>
        </FormField>

        <FormField label={t('devices.form.device_group')} forId="group_id" error={form.errors.group_id}>
            <select
                id="group_id"
                bind:value={form.group_id}
                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
            >
                <option value="">{t('devices.show.ungrouped')}</option>
                {#each groups as g (g.id)}
                    <option value={String(g.id)}>{g.name}</option>
                {/each}
            </select>
        </FormField>

        <FormField label={t('devices.form.driver')} forId="driver" error={form.errors.driver}>
            <select
                id="driver"
                bind:value={form.driver}
                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
            >
                {#each drivers as d (d.value)}
                    <option value={d.value}>{d.label}</option>
                {/each}
            </select>
        </FormField>

        <FormField
            label={t('devices.form.max_sessions')}
            forId="max_sessions"
            error={form.errors.max_sessions}
            required
        >
            <Input id="max_sessions" type="number" min={1} max={20} bind:value={form.max_sessions} />
        </FormField>

        <div class="sm:col-span-2">
            <FormField
                label={t('devices.form.tags')}
                forId="tags"
                error={form.errors.tags}
                hint={t('devices.form.tags_hint')}
            >
                <Input id="tags" bind:value={tagsInput} placeholder="core, gpon" />
            </FormField>
        </div>

        <div class="flex items-center gap-2 sm:col-span-2">
            <Checkbox
                id="is_active"
                checked={form.is_active}
                onCheckedChange={(v) => (form.is_active = Boolean(v))}
            />
            <Label for="is_active">{t('devices.form.is_active')}</Label>
        </div>
    </div>

    <div class="grid gap-4 rounded-xl border border-border bg-card p-6 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <h2 class="text-base font-medium">{t('devices.form.telnet_creds')}</h2>
            <p class="text-xs text-muted-foreground">
                {t('devices.form.telnet_creds_hint')}
            </p>
        </div>

        <FormField label={t('devices.form.username')} forId="username" error={form.errors.username} required>
            <Input id="username" bind:value={form.username} autocomplete="off" />
        </FormField>

        <FormField
            label={t('devices.form.password')}
            forId="password"
            error={form.errors.password}
            required={!isEdit}
            hint={isEdit ? t('devices.form.password_keep_hint') : undefined}
        >
            <PasswordInput
                id="password"
                value={form.password}
                oninput={(e: Event) =>
                    (form.password = (e.currentTarget as HTMLInputElement).value)}
                autocomplete="new-password"
                placeholder={isEdit ? '••••••••' : ''}
            />
        </FormField>

        <FormField
            label={t('devices.form.enable_password')}
            forId="enable_password"
            error={form.errors.enable_password}
            hint={
                isEdit && device?.has_enable_password
                    ? t('devices.form.configured_keep_hint')
                    : undefined
            }
        >
            <PasswordInput
                id="enable_password"
                value={form.enable_password}
                oninput={(e: Event) =>
                    (form.enable_password = (
                        e.currentTarget as HTMLInputElement
                    ).value)}
                autocomplete="new-password"
            />
        </FormField>

        {#if isEdit && device?.has_enable_password}
            <div class="flex items-center gap-2 self-end pb-2">
                <Checkbox
                    id="clear_enable_password"
                    checked={form.clear_enable_password}
                    onCheckedChange={(v) => (form.clear_enable_password = Boolean(v))}
                />
                <Label for="clear_enable_password">{t('devices.form.clear_enable_password')}</Label>
            </div>
        {/if}
    </div>

    {#if form.transport === 'web'}
        <div class="grid gap-4 rounded-xl border border-border bg-card p-6 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <h2 class="text-base font-medium">{t('devices.form.web_creds')}</h2>
                <p class="text-xs text-muted-foreground">
                    {t('devices.form.web_creds_hint')}
                </p>
            </div>

            <FormField label={t('devices.form.web_port')} forId="web_port" error={form.errors.web_port}>
                <Input id="web_port" type="number" min={1} max={65535} bind:value={form.web_port} placeholder="80" />
            </FormField>

            <FormField label={t('devices.form.web_username')} forId="web_username" error={form.errors.web_username}>
                <Input id="web_username" bind:value={form.web_username} placeholder="admin" autocomplete="off" />
            </FormField>

            <FormField
                label={t('devices.form.web_password')}
                forId="web_password"
                error={form.errors.web_password}
                hint={
                    isEdit && device?.has_web_password
                        ? t('devices.form.configured_keep_hint')
                        : undefined
                }
            >
                <PasswordInput
                    id="web_password"
                    value={form.web_password}
                    oninput={(e: Event) =>
                        (form.web_password = (
                            e.currentTarget as HTMLInputElement
                        ).value)}
                    autocomplete="new-password"
                    placeholder={isEdit && device?.has_web_password ? '••••••••' : ''}
                />
            </FormField>

            {#if isEdit && device?.has_web_password}
                <div class="flex items-center gap-2 self-end pb-2">
                    <Checkbox
                        id="clear_web_password"
                        checked={form.clear_web_password}
                        onCheckedChange={(v) => (form.clear_web_password = Boolean(v))}
                    />
                    <Label for="clear_web_password">{t('devices.form.clear_web_password')}</Label>
                </div>
            {/if}
        </div>
    {/if}

    {#if isEdit && can?.devices.update}
        <div class="flex flex-col gap-3 rounded-xl border border-border bg-card p-4">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h3 class="text-sm font-medium">{t('devices.form.connection_check')}</h3>
                    <p class="text-xs text-muted-foreground">
                        {t('devices.form.connection_check_hint')}
                    </p>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={testingConnection}
                    onclick={runConnectionTest}
                >
                    <Wifi class="mr-1.5 size-4" />
                    {testingConnection ? t('devices.form.testing') : t('devices.form.test_connection')}
                </Button>
            </div>

            {#if testResult}
                <div
                    class={`rounded-md border px-3 py-2 text-xs ${
                        testResult.success
                            ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'
                            : 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400'
                    }`}
                    role="status"
                >
                    <strong>{testResult.success ? t('common.success') : t('common.failed')}</strong>
                    ({testResult.latency_ms} ms): {testResult.message}
                </div>
            {/if}
        </div>
    {/if}

    <div class="flex items-center justify-end gap-3">
        <Button asChild variant="outline">
            {#snippet children(props)}
                <Link {...props} href={toUrl(devicesIndex())}>{t('common.cancel')}</Link>
            {/snippet}
        </Button>
        <Button type="submit" disabled={form.processing}>
            {form.processing
                ? t('common.saving')
                : isEdit
                  ? t('devices.form.save_changes')
                  : t('devices.form.create_device')}
        </Button>
    </div>
</form>
