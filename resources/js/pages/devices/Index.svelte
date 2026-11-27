<script module lang="ts">
    import { index as devicesIndex } from '@/routes/devices';

    export const layout = {
        breadcrumbs: [
            {
                title: 'Devices',
                href: devicesIndex(),
            },
        ],
    };
</script>

<script lang="ts">
    import { Link, page, router } from '@inertiajs/svelte';
    import FolderPlus from '@lucide/svelte/icons/folder-plus';
    import Plus from '@lucide/svelte/icons/plus';
    import Trash2 from '@lucide/svelte/icons/trash-2';
    import Upload from '@lucide/svelte/icons/upload';
    import AppHead from '@/components/AppHead.svelte';
    import DataTable from '@/components/DataTable.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import StatusBadge from '@/components/StatusBadge.svelte';
    import { Button } from '@/components/ui/button';
    import { Checkbox } from '@/components/ui/checkbox';
    import {
        Dialog,
        DialogContent,
        DialogDescription,
        DialogTitle,
    } from '@/components/ui/dialog';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import type { ColumnDef, PaginatedMeta, SortDirection } from '@/lib/table';
    import { buildTableQuery, hasActiveFilters } from '@/lib/table';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import {
        destroy as deviceGroupsDestroy,
        store as deviceGroupsStore,
    } from '@/routes/device-groups';
    import {
        bulkStatus as devicesBulkStatus,
        index as devicesRoute,
    } from '@/routes/devices';
    import {
        commit as devicesImportCommit,
        preview as devicesImportPreview,
    } from '@/routes/devices/import';

    type DeviceRow = {
        id: number;
        name: string;
        host: string;
        port: number;
        type: string;
        vendor: string | null;
        model: string | null;
        status: string;
        is_active: boolean;
        last_seen_at: string | null;
        group: { id: number; name: string } | null;
        command_profile: { id: number; name: string } | null;
    };

    type PaginatedDevices = PaginatedMeta & {
        data: DeviceRow[];
    };

    let {
        devices,
        groups,
        vendors,
        statuses,
        types,
        filters: queryFilters,
    }: {
        devices: PaginatedDevices;
        groups: Array<{ id: number; name: string }>;
        vendors: string[];
        statuses: Array<{ value: string; label: string }>;
        types: Array<{ value: string; label: string }>;
        filters: {
            search: string;
            status: string;
            vendor: string;
            group_id: string;
            type: string;
            sort: string;
            direction: SortDirection;
        };
    } = $props();

    const can = $derived(page.props.auth?.can);

    let search = $state('');
    let statusFilter = $state('');
    let vendorFilter = $state('');
    let groupFilter = $state('');
    let typeFilter = $state('');
    let loading = $state(false);
    let selectedIds = $state<number[]>([]);
    let groupsOpen = $state(false);
    let newGroupName = $state('');
    let importOpen = $state(false);
    let csvText = $state(
        'name,host,port,type,vendor,username,password,group,max_sessions\n',
    );
    let previewLoading = $state(false);
    let previewData = $state<{
        rows: Array<{
            row: number;
            name: string;
            host: string;
            port: number;
            valid: boolean;
            errors: string[];
        }>;
        errors: Array<{ row: number; errors: string[] }>;
        valid_count: number;
    } | null>(null);

    $effect(() => {
        search = queryFilters.search ?? '';
        statusFilter = queryFilters.status ?? '';
        vendorFilter = queryFilters.vendor ?? '';
        groupFilter = queryFilters.group_id ?? '';
        typeFilter = queryFilters.type ?? '';
    });

    const columns: ColumnDef[] = [
        { key: 'select', label: '' },
        { key: 'name', label: 'Device', sortable: true },
        { key: 'host', label: 'Host', sortable: true },
        { key: 'type', label: 'Type', sortable: true },
        { key: 'vendor', label: 'Vendor', sortable: true },
        { key: 'group', label: 'Group' },
        { key: 'status', label: 'Status', sortable: true },
        { key: 'last_seen_at', label: 'Last Seen', sortable: true },
    ];

    function navigate(next: {
        search?: string;
        sort?: string;
        direction?: SortDirection;
        page?: number;
    }) {
        const query = buildTableQuery({
            search: next.search ?? search,
            sort: next.sort ?? queryFilters.sort,
            direction: next.direction ?? queryFilters.direction,
            page: next.page ?? 1,
            filters: {
                status: statusFilter,
                vendor: vendorFilter,
                group_id: groupFilter,
                type: typeFilter,
            },
        });

        loading = true;
        router.get(toUrl(devicesRoute()), query, {
            preserveState: true,
            replace: true,
            onFinish: () => {
                loading = false;
            },
            onError: () => {
                notify.error('Failed to load devices.');
            },
        });
    }

    function resetFilters() {
        search = '';
        statusFilter = '';
        vendorFilter = '';
        groupFilter = '';
        typeFilter = '';
        navigate({ search: '', page: 1 });
    }

    function toggleSelect(id: number, checked: boolean) {
        if (checked) {
            selectedIds = [...new Set([...selectedIds, id])];
        } else {
            selectedIds = selectedIds.filter((item) => item !== id);
        }
    }

    function submitBulkStatus(isActive: boolean) {
        if (selectedIds.length === 0) {
            return;
        }

        router.post(
            toUrl(devicesBulkStatus()),
            { ids: selectedIds, is_active: isActive },
            {
                preserveScroll: true,
                onSuccess: () => {
                    selectedIds = [];
                    notify.success(
                        isActive ? 'Devices activated.' : 'Devices deactivated.',
                    );
                },
                onError: () => {
                    notify.error('Failed to update device status.');
                },
            },
        );
    }

    function createGroup(e: SubmitEvent) {
        e.preventDefault();
        if (newGroupName.trim() === '') {
            return;
        }
        router.post(
            toUrl(deviceGroupsStore()),
            { name: newGroupName.trim() },
            {
                preserveScroll: true,
                onSuccess: () => {
                    newGroupName = '';
                    notify.success('Group created.');
                },
                onError: () => notify.error('Failed to create group.'),
            },
        );
    }

    function deleteGroup(id: number) {
        router.delete(toUrl(deviceGroupsDestroy(id)), {
            preserveScroll: true,
            onSuccess: () => notify.success('Group deleted.'),
        });
    }

    async function previewCsv() {
        previewLoading = true;
        try {
            const csrf =
                document
                    .querySelector('meta[name="csrf-token"]')
                    ?.getAttribute('content') ?? '';
            const res = await fetch(toUrl(devicesImportPreview()), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ csv: csvText }),
            });
            if (res.ok) {
                previewData = await res.json();
            } else {
                notify.error('Failed to preview CSV.');
            }
        } finally {
            previewLoading = false;
        }
    }

    function commitCsv() {
        router.post(
            toUrl(devicesImportCommit()),
            { csv: csvText },
            {
                preserveScroll: true,
                onSuccess: () => {
                    importOpen = false;
                    previewData = null;
                    notify.success('Devices imported.');
                },
                onError: () => notify.error('Fix CSV errors before importing.'),
            },
        );
    }

    const activeFilters = $derived(
        hasActiveFilters({
            search,
            filters: {
                status: statusFilter,
                vendor: vendorFilter,
                group_id: groupFilter,
                type: typeFilter,
            },
        }),
    );
</script>

<AppHead title="Devices" />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title="Devices"
        description="Manage OLTs and switches connected to the Telegram bot."
    >
        {#snippet actions()}
            {#if can?.devices.update && selectedIds.length > 0}
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onclick={() => submitBulkStatus(true)}
                >
                    Activate ({selectedIds.length})
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onclick={() => submitBulkStatus(false)}
                >
                    Deactivate ({selectedIds.length})
                </Button>
            {/if}
            {#if can?.devices.create}
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onclick={() => (groupsOpen = true)}
                >
                    <FolderPlus class="mr-1.5 size-4" />
                    Groups
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onclick={() => (importOpen = true)}
                >
                    <Upload class="mr-1.5 size-4" />
                    Import CSV
                </Button>
                <Button asChild size="sm">
                    {#snippet children(props)}
                        <Link {...props} href={`${toUrl(devicesRoute())}/create`}>
                            <Plus class="mr-1.5 size-4" />
                            Add Device
                        </Link>
                    {/snippet}
                </Button>
            {/if}
        {/snippet}
    </PageHeader>

    <DataTable
        items={devices.data}
        {columns}
        meta={{
            current_page: devices.current_page,
            last_page: devices.last_page,
            per_page: devices.per_page,
            total: devices.total,
        }}
        bind:search
        sort={queryFilters.sort}
        direction={queryFilters.direction}
        {loading}
        hasFilters={activeFilters}
        searchPlaceholder="Search name, host, or vendor…"
        emptyTitle="No devices found"
        emptyDescription="Add an OLT or switch, or adjust your active filters."
        onQueryChange={navigate}
        onResetFilters={resetFilters}
    >
        {#snippet filters()}
            <select
                bind:value={statusFilter}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                aria-label="Filter by status"
            >
                <option value="">All Statuses</option>
                {#each statuses as s (s.value)}
                    <option value={s.value}>{s.label}</option>
                {/each}
            </select>

            <select
                bind:value={typeFilter}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                aria-label="Filter by type"
            >
                <option value="">All Types</option>
                {#each types as t (t.value)}
                    <option value={t.value}>{t.label}</option>
                {/each}
            </select>

            <select
                bind:value={vendorFilter}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                aria-label="Filter by vendor"
            >
                <option value="">All Vendors</option>
                {#each vendors as v (v)}
                    <option value={v}>{v}</option>
                {/each}
            </select>

            <select
                bind:value={groupFilter}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                aria-label="Filter by group"
            >
                <option value="">All Groups</option>
                {#each groups as g (g.id)}
                    <option value={String(g.id)}>{g.name}</option>
                {/each}
            </select>
        {/snippet}

        {#snippet row(device)}
            <td class="px-4 py-3">
                {#if can?.devices.update}
                    <Checkbox
                        checked={selectedIds.includes(device.id)}
                        onCheckedChange={(checked) =>
                            toggleSelect(device.id, Boolean(checked))}
                        aria-label={`Select ${device.name}`}
                    />
                {/if}
            </td>
            <td class="px-4 py-3 font-medium">
                <Link
                    href={`${toUrl(devicesRoute())}/${device.id}`}
                    class="hover:underline"
                >
                    {device.name}
                </Link>
                {#if !device.is_active}
                    <span class="ml-1.5 text-xs text-muted-foreground">(Inactive)</span>
                {/if}
            </td>
            <td class="px-4 py-3 font-mono text-xs text-muted-foreground">
                {device.host}:{device.port}
            </td>
            <td class="px-4 py-3 uppercase text-xs">{device.type}</td>
            <td class="px-4 py-3">{device.vendor ?? '—'}</td>
            <td class="px-4 py-3">{device.group?.name ?? '—'}</td>
            <td class="px-4 py-3">
                <StatusBadge status={device.status} />
            </td>
            <td class="px-4 py-3 text-xs text-muted-foreground">
                {device.last_seen_at
                    ? new Date(device.last_seen_at).toLocaleString()
                    : 'Never'}
            </td>
        {/snippet}
    </DataTable>
</div>

<Dialog bind:open={groupsOpen}>
    <DialogContent class="sm:max-w-md">
        <div class="flex flex-col gap-1.5">
            <DialogTitle>Device Groups</DialogTitle>
            <DialogDescription>
                Organize devices by POP or region for scoped Telegram access.
            </DialogDescription>
        </div>

        <form onsubmit={createGroup} class="mt-2 flex gap-2">
            <Input
                bind:value={newGroupName}
                placeholder="New group name"
                aria-label="New group name"
            />
            <Button type="submit" size="sm">Add</Button>
        </form>

        <div class="mt-3 max-h-60 divide-y divide-border overflow-y-auto">
            {#if groups.length === 0}
                <p class="py-4 text-center text-sm text-muted-foreground">
                    No groups yet.
                </p>
            {:else}
                {#each groups as g (g.id)}
                    <div class="flex items-center justify-between py-2 text-sm">
                        <span>{g.name}</span>
                        {#if can?.devices.delete}
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onclick={() => deleteGroup(g.id)}
                                aria-label={`Delete ${g.name}`}
                            >
                                <Trash2 class="size-4 text-destructive" />
                            </Button>
                        {/if}
                    </div>
                {/each}
            {/if}
        </div>
    </DialogContent>
</Dialog>

<Dialog bind:open={importOpen}>
    <DialogContent class="sm:max-w-2xl">
        <div class="flex flex-col gap-1.5">
            <DialogTitle>Import Devices from CSV</DialogTitle>
            <DialogDescription>
                Paste CSV rows and preview validation before committing.
            </DialogDescription>
        </div>

        <div class="grid gap-3">
            <Label for="csv-import-input">CSV Content</Label>
            <textarea
                id="csv-import-input"
                bind:value={csvText}
                rows={6}
                class="w-full rounded-md border border-input bg-background p-2.5 font-mono text-xs"
            ></textarea>

            <div class="flex justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={previewLoading}
                    onclick={previewCsv}
                >
                    {previewLoading ? 'Validating…' : 'Preview'}
                </Button>
                {#if previewData && previewData.errors.length === 0 && previewData.valid_count > 0}
                    <Button type="button" size="sm" onclick={commitCsv}>
                        Import {previewData.valid_count} Device(s)
                    </Button>
                {/if}
            </div>

            {#if previewData}
                <div class="max-h-52 overflow-y-auto rounded-md border border-border p-2 text-xs">
                    {#each previewData.rows as r (r.row)}
                        <div class="flex items-center justify-between border-b border-border py-1.5 last:border-0">
                            <span>Row {r.row}: {r.name} ({r.host}:{r.port})</span>
                            {#if r.valid}
                                <StatusBadge status="success" label="Valid" />
                            {:else}
                                <span class="text-destructive">{r.errors.join(', ')}</span>
                            {/if}
                        </div>
                    {/each}
                </div>
            {/if}
        </div>
    </DialogContent>
</Dialog>
