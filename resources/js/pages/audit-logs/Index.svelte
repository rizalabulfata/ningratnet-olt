<script module lang="ts">
    import { index as auditLogsIndex } from '@/routes/audit-logs';

    export const layout = {
        breadcrumbs: [
            {
                title: 'Audit Logs',
                href: auditLogsIndex(),
            },
        ],
    };
</script>

<script lang="ts">
    import { page, router } from '@inertiajs/svelte';
    import Download from '@lucide/svelte/icons/download';
    import AppHead from '@/components/AppHead.svelte';
    import DataTable from '@/components/DataTable.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import StatusBadge from '@/components/StatusBadge.svelte';
    import { Button } from '@/components/ui/button';
    import type { ColumnDef, PaginatedMeta, SortDirection } from '@/lib/table';
    import { buildTableQuery, hasActiveFilters } from '@/lib/table';
    import { toUrl } from '@/lib/utils';
    import {
        exportMethod as auditLogsExport,
        index as auditLogsRoute,
    } from '@/routes/audit-logs';

    type LogRow = {
        id: number;
        device: { id: number; name: string; host: string } | null;
        actor_type: string | null;
        actor_id: number | null;
        action_key: string;
        status: string;
        duration_ms: number;
        error: string | null;
        created_at: string | null;
    };

    let {
        logs,
        devices,
        actionKeys,
        statuses,
        filters: queryFilters,
    }: {
        logs: PaginatedMeta & { data: LogRow[] };
        devices: Array<{ id: number; name: string }>;
        actionKeys: Array<{ value: string; label: string }>;
        statuses: Array<{ value: string; label: string }>;
        filters: {
            search: string;
            device_id: string;
            action_key: string;
            status: string;
            date_from: string;
            date_to: string;
            sort: string;
            direction: SortDirection;
        };
    } = $props();

    const can = $derived(page.props.auth?.can);

    let search = $state('');
    let deviceFilter = $state('');
    let actionFilter = $state('');
    let statusFilter = $state('');
    let dateFrom = $state('');
    let dateTo = $state('');
    let loading = $state(false);

    $effect(() => {
        search = queryFilters.search ?? '';
        deviceFilter = queryFilters.device_id ?? '';
        actionFilter = queryFilters.action_key ?? '';
        statusFilter = queryFilters.status ?? '';
        dateFrom = queryFilters.date_from ?? '';
        dateTo = queryFilters.date_to ?? '';
    });

    const columns: ColumnDef[] = [
        { key: 'device', label: 'Device' },
        { key: 'action_key', label: 'Action', sortable: true },
        { key: 'status', label: 'Status', sortable: true },
        { key: 'duration_ms', label: 'Duration', sortable: true, class: 'text-right' },
        { key: 'error', label: 'Error' },
        { key: 'created_at', label: 'Executed At', sortable: true },
    ];

    function navigate(next: {
        search?: string;
        sort?: string;
        direction?: SortDirection;
        page?: number;
    }) {
        loading = true;
        router.get(
            toUrl(auditLogsRoute()),
            buildTableQuery({
                search: next.search ?? search,
                sort: next.sort ?? queryFilters.sort,
                direction: next.direction ?? queryFilters.direction,
                page: next.page ?? 1,
                filters: {
                    device_id: deviceFilter,
                    action_key: actionFilter,
                    status: statusFilter,
                    date_from: dateFrom,
                    date_to: dateTo,
                },
            }),
            {
                preserveState: true,
                replace: true,
                onFinish: () => (loading = false),
            },
        );
    }

    function resetFilters() {
        search = '';
        deviceFilter = '';
        actionFilter = '';
        statusFilter = '';
        dateFrom = '';
        dateTo = '';
        navigate({ search: '', page: 1 });
    }

    const activeFilters = $derived(
        hasActiveFilters({
            search,
            filters: {
                device_id: deviceFilter,
                action_key: actionFilter,
                status: statusFilter,
                date_from: dateFrom,
                date_to: dateTo,
            },
        }),
    );

    function formatDuration(ms: number): string {
        if (ms < 1000) return `${ms}ms`;
        return `${(ms / 1000).toFixed(1)}s`;
    }

    function formatDate(iso: string | null): string {
        if (!iso) return '—';
        return new Date(iso).toLocaleString();
    }

    const exportHref = $derived(
        toUrl(
            auditLogsExport({
                query: Object.fromEntries(
                    Object.entries({
                        search,
                        device_id: deviceFilter,
                        action_key: actionFilter,
                        status: statusFilter,
                        date_from: dateFrom,
                        date_to: dateTo,
                    }).filter(([, v]) => v !== ''),
                ),
            }),
        ),
    );
</script>

<AppHead title="Audit Logs" />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title="Audit Logs"
        description="Inspect commands executed across devices by bot and panel users."
    >
        {#snippet actions()}
            {#if can?.logs?.export}
                <Button asChild variant="outline" size="sm">
                    {#snippet children(props)}
                        <a {...props} href={exportHref} target="_blank" rel="noopener">
                            <Download class="mr-2 size-4" />
                            Export CSV
                        </a>
                    {/snippet}
                </Button>
            {/if}
        {/snippet}
    </PageHeader>

    <DataTable
        items={logs.data}
        {columns}
        meta={{
            current_page: logs.current_page,
            last_page: logs.last_page,
            per_page: logs.per_page,
            total: logs.total,
        }}
        bind:search
        sort={queryFilters.sort}
        direction={queryFilters.direction}
        {loading}
        searchPlaceholder="Search action, device, error…"
        emptyTitle="No command logs yet"
        emptyDescription="Commands executed via the bot or admin panel will appear here."
        onQueryChange={navigate}
        onResetFilters={resetFilters}
        hasFilters={activeFilters}
    >
        {#snippet filters()}
            <select
                bind:value={deviceFilter}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                aria-label="Filter by device"
            >
                <option value="">All Devices</option>
                {#each devices as device (device.id)}
                    <option value={String(device.id)}>{device.name}</option>
                {/each}
            </select>

            <select
                bind:value={actionFilter}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                aria-label="Filter by action"
            >
                <option value="">All Actions</option>
                {#each actionKeys as ak (ak.value)}
                    <option value={ak.value}>{ak.label}</option>
                {/each}
            </select>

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

            <input
                type="date"
                bind:value={dateFrom}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm focus:outline-none focus:ring-2 focus:ring-ring"
                aria-label="From date"
            />
            <input
                type="date"
                bind:value={dateTo}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm focus:outline-none focus:ring-2 focus:ring-ring"
                aria-label="To date"
            />
        {/snippet}

        {#snippet row(log)}
            <td class="px-4 py-3 text-sm">
                {#if log.device}
                    <div class="font-medium">{log.device.name}</div>
                    <div class="text-xs text-muted-foreground">{log.device.host}</div>
                {:else}
                    <span class="text-muted-foreground">—</span>
                {/if}
            </td>
            <td class="px-4 py-3 font-mono text-xs">{log.action_key}</td>
            <td class="px-4 py-3">
                <StatusBadge status={log.status} />
            </td>
            <td class="px-4 py-3 text-right text-sm tabular-nums text-muted-foreground">
                {formatDuration(log.duration_ms)}
            </td>
            <td class="max-w-xs px-4 py-3 text-sm text-muted-foreground">
                {#if log.error}
                    <span class="line-clamp-2 font-mono text-xs text-destructive" title={log.error}>
                        {log.error}
                    </span>
                {:else}
                    —
                {/if}
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-sm text-muted-foreground">
                {formatDate(log.created_at)}
            </td>
        {/snippet}
    </DataTable>
</div>
