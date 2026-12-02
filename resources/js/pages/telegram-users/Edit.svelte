<script module lang="ts">
    import { index as telegramUsersIndex } from '@/routes/telegram-users';

    export const layout = {
        breadcrumbs: [
            { title: 'Telegram Users', href: telegramUsersIndex() },
            { title: 'Role & Scope', href: telegramUsersIndex() },
        ],
    };
</script>

<script lang="ts">
    import { Link, useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import FormField from '@/components/FormField.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import StatusBadge from '@/components/StatusBadge.svelte';
    import { Button } from '@/components/ui/button';
    import { Checkbox } from '@/components/ui/checkbox';
    import { Input } from '@/components/ui/input';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import {
        index as usersIndex,
        update as usersUpdate,
    } from '@/routes/telegram-users';

    let {
        telegramUser,
        roles,
        policyRoles = [],
        devices,
        groups,
    }: {
        telegramUser: {
            id: number;
            telegram_id: number;
            username: string | null;
            name: string;
            status: string;
            role: string;
            role_id: number | null;
            device_ids: number[];
            device_group_ids: number[];
        };
        roles: Array<{ value: string; label: string }>;
        policyRoles?: Array<{ id: number; name: string; slug: string }>;
        devices: Array<{
            id: number;
            name: string;
            host: string;
            group_id: number | null;
            is_active: boolean;
        }>;
        groups: Array<{ id: number; name: string }>;
    } = $props();

    let scopeSearch = $state('');

    const form = useForm(
        untrack(() => ({
            role: telegramUser.role,
            role_id: telegramUser.role_id,
            device_ids: [...telegramUser.device_ids],
            device_group_ids: [...telegramUser.device_group_ids],
        })),
    );

    const filteredGroups = $derived(
        groups.filter((g) =>
            g.name.toLowerCase().includes(scopeSearch.trim().toLowerCase()),
        ),
    );

    const filteredDevices = $derived(
        devices.filter(
            (d) =>
                d.name.toLowerCase().includes(scopeSearch.trim().toLowerCase()) ||
                d.host.toLowerCase().includes(scopeSearch.trim().toLowerCase()),
        ),
    );

    const effectiveDevices = $derived(
        devices.filter(
            (d) =>
                d.is_active &&
                (form.device_ids.includes(d.id) ||
                    (d.group_id !== null &&
                        form.device_group_ids.includes(d.group_id))),
        ),
    );

    function toggleId(list: number[], id: number, checked: boolean): number[] {
        return checked
            ? [...new Set([...list, id])]
            : list.filter((item) => item !== id);
    }

    function submit(e: SubmitEvent) {
        e.preventDefault();
        form.put(toUrl(usersUpdate(telegramUser.id)), {
            preserveScroll: true,
            onSuccess: () => notify.success('Role and scopes saved.'),
            onError: () => notify.error('Failed to update user scopes.'),
        });
    }
</script>

<AppHead title={`Edit ${telegramUser.name}`} />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title={telegramUser.name}
        description={`Telegram ID ${telegramUser.telegram_id}${telegramUser.username ? ` • @${telegramUser.username}` : ''}`}
    >
        {#snippet actions()}
            <StatusBadge status={telegramUser.status} />
        {/snippet}
    </PageHeader>

    <form onsubmit={submit} class="grid max-w-4xl gap-6">
        <div class="grid gap-4 rounded-xl border border-border bg-card p-6 sm:grid-cols-2">
            <FormField label="Bot Role" forId="role" error={form.errors.role} required>
                <select
                    id="role"
                    bind:value={form.role}
                    class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                >
                    {#each roles as r (r.value)}
                        <option value={r.value}>{r.label}</option>
                    {/each}
                </select>
            </FormField>

            {#if policyRoles.length > 0}
                <FormField label="Permission Policy Role" forId="role_id" error={form.errors.role_id}>
                    <select
                        id="role_id"
                        bind:value={form.role_id}
                        class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option value={null}>Use legacy Bot Role</option>
                        {#each policyRoles as pr (pr.id)}
                            <option value={pr.id}>{pr.name}</option>
                        {/each}
                    </select>
                </FormField>
            {/if}
        </div>

        <div class="grid gap-4 rounded-xl border border-border bg-card p-6">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-medium">Device & Group Scope</h2>
                    <p class="text-xs text-muted-foreground">
                        Select device groups and/or individual devices this user can access.
                    </p>
                </div>
                <Input
                    bind:value={scopeSearch}
                    placeholder="Filter devices or groups…"
                    class="sm:max-w-xs"
                    aria-label="Filter devices or groups"
                />
            </div>

            <div class="grid gap-6 md:grid-cols-2">
                <div>
                    <h3 class="mb-2 text-xs font-semibold uppercase text-muted-foreground">
                        Device Groups ({form.device_group_ids.length} selected)
                    </h3>
                    <div class="max-h-64 divide-y divide-border overflow-y-auto rounded-md border border-border p-2">
                        {#each filteredGroups as g (g.id)}
                            <label class="flex cursor-pointer items-center gap-2 py-1.5 text-sm">
                                <Checkbox
                                    checked={form.device_group_ids.includes(g.id)}
                                    onCheckedChange={(v) =>
                                        (form.device_group_ids = toggleId(
                                            form.device_group_ids,
                                            g.id,
                                            Boolean(v),
                                        ))}
                                />
                                <span>{g.name}</span>
                            </label>
                        {/each}
                    </div>
                </div>

                <div>
                    <h3 class="mb-2 text-xs font-semibold uppercase text-muted-foreground">
                        Direct Devices ({form.device_ids.length} selected)
                    </h3>
                    <div class="max-h-64 divide-y divide-border overflow-y-auto rounded-md border border-border p-2">
                        {#each filteredDevices as d (d.id)}
                            <label class="flex cursor-pointer items-center justify-between gap-2 py-1.5 text-sm">
                                <span class="flex items-center gap-2">
                                    <Checkbox
                                        checked={form.device_ids.includes(d.id)}
                                        onCheckedChange={(v) =>
                                            (form.device_ids = toggleId(
                                                form.device_ids,
                                                d.id,
                                                Boolean(v),
                                            ))}
                                    />
                                    <span>{d.name}</span>
                                </span>
                                <span class="font-mono text-xs text-muted-foreground">
                                    {d.host}
                                </span>
                            </label>
                        {/each}
                    </div>
                </div>
            </div>

            <div class="rounded-md bg-muted/40 p-3 text-xs">
                <strong>Effective Access Summary:</strong>
                {effectiveDevices.length} active device(s)
                {#if effectiveDevices.length > 0}
                    — {effectiveDevices.map((d) => d.name).join(', ')}
                {/if}
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <Button asChild variant="outline">
                {#snippet children(props)}
                    <Link {...props} href={toUrl(usersIndex())}>Back</Link>
                {/snippet}
            </Button>
            <Button type="submit" disabled={form.processing}>
                {form.processing ? 'Saving…' : 'Save Role & Scope'}
            </Button>
        </div>
    </form>
</div>
