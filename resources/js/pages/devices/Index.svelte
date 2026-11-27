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
    import Plus from '@lucide/svelte/icons/plus';
    import AppHead from '@/components/AppHead.svelte';
    import DataTable from '@/components/DataTable.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import StatusBadge from '@/components/StatusBadge.svelte';
    import { Button } from '@/components/ui/button';
    import { Checkbox } from '@/components/ui/checkbox';
    import type { ColumnDef, PaginatedMeta, SortDirection } from '@/lib/table';
    import { buildTableQuery, hasActiveFilters } from '@/lib/table';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import { bulkStatus as devicesBulkStatus, index as devicesRoute } from '@/routes/devices';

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
