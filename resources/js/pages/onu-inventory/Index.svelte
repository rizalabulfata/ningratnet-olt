<script module lang="ts">
    import { index as onuInventoryIndex } from '@/routes/onu-inventory';

    export const layout = {
        breadcrumbs: [
            {
                title: 'ONU Inventory',
                href: onuInventoryIndex(),
            },
        ],
    };
</script>

<script lang="ts">
    import { Link, page, router } from '@inertiajs/svelte';
    import AlertTriangle from '@lucide/svelte/icons/alert-triangle';
    import CheckCircle2 from '@lucide/svelte/icons/check-circle-2';
    import Copy from '@lucide/svelte/icons/copy';
    import Cpu from '@lucide/svelte/icons/cpu';
    import Download from '@lucide/svelte/icons/download';
    import RefreshCw from '@lucide/svelte/icons/refresh-cw';
    import WifiOff from '@lucide/svelte/icons/wifi-off';
    import AppHead from '@/components/AppHead.svelte';
    import DataTable from '@/components/DataTable.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import StatusBadge from '@/components/StatusBadge.svelte';
    import { Button } from '@/components/ui/button';
    import type { ColumnDef, PaginatedMeta, SortDirection } from '@/lib/table';
    import { buildTableQuery, hasActiveFilters } from '@/lib/table';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import { show as devicesShow } from '@/routes/devices';
    import {
        exportMethod as onuInventoryExport,
        index as onuInventoryRoute,
        sync as onuInventorySync,
    } from '@/routes/onu-inventory';

    type OnuRow = {
        id: number;
        device: { id: number; name: string; host: string } | null;
        onu_id: string;
        pon_port: string | null;
        sn: string | null;
        mac: string | null;
        name: string | null;
        status: string | null;
        rx_power: number | null;
        tx_power: number | null;
        distance: number | null;
        reason: string | null;
        synced_at: string | null;
    };

    type OltSummary = {
        id: number;
        name: string;
        host: string;
        is_active: boolean;
        last_synced_at: string | null;
        onu_count: number;
    };

    let {
        onus,
        olts,
        ponPorts,
        rxThreshold,
        stats,
        filters: queryFilters,
    }: {
        onus: PaginatedMeta & { data: OnuRow[] };
        olts: OltSummary[];
        ponPorts: string[];
        rxThreshold: number;
        stats: {
            total: number;
            online: number;
            offline: number;
            weak: number;
        };
        filters: {
            search: string;
            device_id: string;
            pon_port: string;
            status: string;
            signal: string;
            sort: string;
            direction: SortDirection;
        };
    } = $props();

    const can = $derived(page.props.auth?.can);

    let search = $state('');
    let deviceFilter = $state('');
    let ponFilter = $state('');
    let statusFilter = $state('');
    let signalFilter = $state('');
    let loading = $state(false);
    let syncingId = $state<number | 'all' | null>(null);

    $effect(() => {
        search = queryFilters.search ?? '';
        deviceFilter = queryFilters.device_id ?? '';
        ponFilter = queryFilters.pon_port ?? '';
        statusFilter = queryFilters.status ?? '';
        signalFilter = queryFilters.signal ?? '';
    });

    const columns: ColumnDef[] = [
        { key: 'device', label: 'OLT' },
        { key: 'onu_id', label: 'ONU ID', sortable: true },
        { key: 'name', label: 'Name', sortable: true },
        { key: 'mac', label: 'MAC / SN' },
        { key: 'status', label: 'Status', sortable: true },
        { key: 'rx_power', label: 'Rx / Tx (dBm)', sortable: true },
        { key: 'distance', label: 'Distance', sortable: true, class: 'text-right' },
        { key: 'synced_at', label: 'Synced', sortable: true },
    ];

    function navigate(next: {
        search?: string;
        sort?: string;
        direction?: SortDirection;
        page?: number;
    }) {
        loading = true;
        router.get(
            toUrl(onuInventoryRoute()),
            buildTableQuery({
                search: next.search ?? search,
                sort: next.sort ?? queryFilters.sort,
                direction: next.direction ?? queryFilters.direction,
                page: next.page ?? 1,
                filters: {
                    device_id: deviceFilter,
                    pon_port: ponFilter,
                    status: statusFilter,
                    signal: signalFilter,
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
        ponFilter = '';
        statusFilter = '';
        signalFilter = '';
        navigate({ search: '', page: 1 });
    }

    function triggerSync(deviceId: number | null, immediate = false) {
        syncingId = deviceId ?? 'all';
        router.post(
            toUrl(onuInventorySync()),
            {
                ...(deviceId !== null ? { device_id: deviceId } : {}),
                ...(immediate ? { immediate: true } : {}),
            },
            {
                preserveScroll: true,
                onSuccess: (pageProps) => {
                    const flash = (pageProps.props as { flash?: { success?: string; error?: string } })?.flash;
                    if (flash?.error) {
                        notify.error(flash.error);
                    } else if (flash?.success) {
                        notify.success(flash.success);
                    } else {
                        notify.success(
                            immediate
                                ? 'ONU inventory fetched from OLT.'
                                : 'ONU sync queued.',
                        );
                    }
                },
                onError: () => notify.error('Failed to sync ONUs from OLT.'),
                onFinish: () => (syncingId = null),
            },
        );
    }

    function copyText(text: string) {
        navigator.clipboard?.writeText(text);
        notify.success(`Copied ${text}`);
    }

    function formatSignalClass(rx: number | null): string {
        if (rx === null) return 'text-muted-foreground';
        if (rx > 0 || rx < -40) return 'text-amber-600 dark:text-amber-400 font-medium';
        if (rx < rxThreshold) return 'text-red-600 dark:text-red-400 font-medium';
        if (rx < -25) return 'text-amber-600 dark:text-amber-400';
        return 'text-emerald-600 dark:text-emerald-400';
    }

    function formatPower(val: number | null, isTx = false): string {
        if (val === null) return '—';
        if (val < -40 || (!isTx && val > 0) || (isTx && val > 10)) return 'N/A ⚠️';
        return `${val.toFixed(2)}`;
    }

    function formatSyncedAt(iso: string | null): string {
        if (!iso) return 'Never';
        return new Date(iso).toLocaleString();
    }

    const activeFilters = $derived(
        hasActiveFilters({
            search,
            filters: {
                device_id: deviceFilter,
                pon_port: ponFilter,
                status: statusFilter,
                signal: signalFilter,
            },
        }),
    );

    const exportHref = $derived.by(() => {
        const params = new URLSearchParams();
        if (search) params.set('search', search);
        if (deviceFilter) params.set('device_id', deviceFilter);
        if (ponFilter) params.set('pon_port', ponFilter);
        if (statusFilter) params.set('status', statusFilter);
        if (signalFilter) params.set('signal', signalFilter);
        const qs = params.toString();
        const base = toUrl(onuInventoryExport());
        return qs ? `${base}?${qs}` : base;
    });
</script>

<AppHead title="ONU Inventory" />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title="ONU Inventory"
        description="Search, inspect, and sync ONUs across all OLTs."
    >
        {#snippet actions()}
            <Button asChild variant="outline" size="sm">
                {#snippet children(props)}
                    <a {...props} href={exportHref}>
                        <Download class="mr-1.5 size-4" />
                        Export CSV
                    </a>
                {/snippet}
            </Button>
            {#if can?.devices.update}
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={syncingId !== null}
                    onclick={() => triggerSync(deviceFilter ? Number(deviceFilter) : null, false)}
                >
                    <RefreshCw class={`mr-1.5 size-4 ${syncingId !== null ? 'animate-spin' : ''}`} />
                    Queue Sync
                </Button>
                <Button
                    type="button"
                    size="sm"
                    disabled={syncingId !== null}
                    onclick={() => triggerSync(deviceFilter ? Number(deviceFilter) : null, true)}
                >
                    <RefreshCw class={`mr-1.5 size-4 ${syncingId !== null ? 'animate-spin' : ''}`} />
                    {deviceFilter ? 'Fetch from Selected OLT' : 'Fetch from All OLTs'}
                </Button>
            {/if}
        {/snippet}
    </PageHeader>

    <!-- KPI Cards -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <button
            type="button"
            class="flex items-center justify-between rounded-xl border border-border bg-card p-4 text-left transition hover:border-primary/50"
            onclick={() => {
                statusFilter = '';
                signalFilter = '';
                navigate({ page: 1 });
            }}
        >
            <div>
                <p class="text-xs font-medium text-muted-foreground">Total ONUs</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">{stats.total}</p>
            </div>
            <Cpu class="size-5 text-muted-foreground" />
        </button>

        <button
            type="button"
            class={`flex items-center justify-between rounded-xl border bg-card p-4 text-left transition hover:border-emerald-500/50 ${statusFilter === 'online' ? 'border-emerald-500 ring-1 ring-emerald-500/30' : 'border-border'}`}
            onclick={() => {
                statusFilter = statusFilter === 'online' ? '' : 'online';
                signalFilter = '';
                navigate({ page: 1 });
            }}
        >
            <div>
                <p class="text-xs font-medium text-muted-foreground">Online</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums text-emerald-600 dark:text-emerald-400">
                    {stats.online}
                </p>
            </div>
            <CheckCircle2 class="size-5 text-emerald-500" />
        </button>

        <button
            type="button"
            class={`flex items-center justify-between rounded-xl border bg-card p-4 text-left transition hover:border-red-500/50 ${statusFilter === 'offline' ? 'border-red-500 ring-1 ring-red-500/30' : 'border-border'}`}
            onclick={() => {
                statusFilter = statusFilter === 'offline' ? '' : 'offline';
                signalFilter = '';
                navigate({ page: 1 });
            }}
        >
            <div>
                <p class="text-xs font-medium text-muted-foreground">Offline</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums text-red-600 dark:text-red-400">
                    {stats.offline}
                </p>
            </div>
            <WifiOff class="size-5 text-red-500" />
        </button>

        <button
            type="button"
            class={`flex items-center justify-between rounded-xl border bg-card p-4 text-left transition hover:border-amber-500/50 ${signalFilter === 'weak' ? 'border-amber-500 ring-1 ring-amber-500/30' : 'border-border'}`}
            onclick={() => {
                signalFilter = signalFilter === 'weak' ? '' : 'weak';
                statusFilter = '';
                navigate({ page: 1 });
            }}
        >
            <div>
                <p class="text-xs font-medium text-muted-foreground">
                    Weak Signal (&lt; {rxThreshold} dBm)
                </p>
                <p class="mt-1 text-2xl font-semibold tabular-nums text-amber-600 dark:text-amber-400">
                    {stats.weak}
                </p>
            </div>
            <AlertTriangle class="size-5 text-amber-500" />
        </button>
    </div>

    <!-- Per-OLT Sync Strip -->
    {#if olts.length > 0}
        <div class="flex flex-wrap gap-2">
            {#each olts as olt (olt.id)}
                <div
                    class={`flex items-center gap-2 rounded-lg border px-3 py-1.5 text-xs ${String(olt.id) === deviceFilter ? 'border-primary bg-primary/5' : 'border-border bg-card'}`}
                >
                    <button
                        type="button"
                        class="font-medium hover:underline"
                        onclick={() => {
                            deviceFilter = String(olt.id) === deviceFilter ? '' : String(olt.id);
                            ponFilter = '';
                            navigate({ page: 1 });
                        }}
                    >
                        {olt.name}
                    </button>
                    <span class="rounded bg-muted px-1.5 py-0.5 font-mono text-[11px] tabular-nums">
                        {olt.onu_count}
                    </span>
                    <span class="hidden text-muted-foreground sm:inline">
                        {olt.last_synced_at ? `• ${formatSyncedAt(olt.last_synced_at)}` : '• Never synced'}
                    </span>
                    {#if can?.devices.update && olt.is_active}
                        <button
                            type="button"
                            title={`Fetch ONUs from ${olt.name}`}
                            class="ml-1 rounded p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground disabled:opacity-50"
                            disabled={syncingId !== null}
                            onclick={() => triggerSync(olt.id, true)}
                        >
                            <RefreshCw class={`size-3 ${syncingId === olt.id ? 'animate-spin' : ''}`} />
                        </button>
                    {/if}
                </div>
            {/each}
        </div>
    {/if}

    <DataTable
        {columns}
        items={onus.data}
        meta={onus}
        bind:search
        searchPlaceholder="Search by customer name, ONU ID, MAC, SN, or OLT…"
        sort={queryFilters.sort}
        direction={queryFilters.direction}
        {loading}
        hasFilters={activeFilters}
        onQueryChange={navigate}
        onResetFilters={resetFilters}
    >
        {#snippet filters()}
            <select
                aria-label="Filter by OLT"
                class="h-9 rounded-md border border-input bg-background px-2.5 text-sm"
                value={deviceFilter}
                onchange={(e) => {
                    deviceFilter = (e.currentTarget as HTMLSelectElement).value;
                    ponFilter = '';
                    navigate({ page: 1 });
                }}
            >
                <option value="">All OLTs</option>
                {#each olts as olt (olt.id)}
                    <option value={String(olt.id)}>{olt.name}</option>
                {/each}
            </select>

            <select
                aria-label="Filter by PON Port"
                class="h-9 rounded-md border border-input bg-background px-2.5 text-sm"
                value={ponFilter}
                onchange={(e) => {
                    ponFilter = (e.currentTarget as HTMLSelectElement).value;
                    navigate({ page: 1 });
                }}
            >
                <option value="">All PON Ports</option>
                {#each ponPorts as port (port)}
                    <option value={port}>{port}</option>
                {/each}
            </select>

            <select
                aria-label="Filter by Status"
                class="h-9 rounded-md border border-input bg-background px-2.5 text-sm"
                value={statusFilter}
                onchange={(e) => {
                    statusFilter = (e.currentTarget as HTMLSelectElement).value;
                    navigate({ page: 1 });
                }}
            >
                <option value="">All Status</option>
                <option value="online">Online / Up</option>
                <option value="offline">Offline / Down</option>
            </select>

            <select
                aria-label="Filter by Signal"
                class="h-9 rounded-md border border-input bg-background px-2.5 text-sm"
                value={signalFilter}
                onchange={(e) => {
                    signalFilter = (e.currentTarget as HTMLSelectElement).value;
                    navigate({ page: 1 });
                }}
            >
                <option value="">All Signals</option>
                <option value="good">Good (≥ {rxThreshold} dBm)</option>
                <option value="weak">Weak (&lt; {rxThreshold} dBm)</option>
                <option value="unknown">No / Invalid Reading</option>
            </select>
        {/snippet}

        {#snippet row(item)}
            {@const identifier = item.mac ?? item.sn}
            <td class="px-4 py-3">
                    {#if item.device}
                        <Link
                            href={toUrl(devicesShow(item.device.id))}
                            class="font-medium text-foreground hover:underline"
                        >
                            {item.device.name}
                        </Link>
                    {:else}
                        <span class="text-muted-foreground">—</span>
                    {/if}
                </td>
                <td class="px-4 py-3">
                    <span class="font-mono text-xs font-medium">{item.onu_id}</span>
                </td>
                <td class="px-4 py-3">
                    <span class={item.name ? 'font-medium' : 'text-muted-foreground'}>
                        {item.name ?? 'NA'}
                    </span>
                </td>
                <td class="px-4 py-3">
                    {#if identifier}
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 font-mono text-xs text-muted-foreground hover:text-foreground"
                            title="Copy"
                            onclick={() => copyText(identifier)}
                        >
                            {identifier}
                            <Copy class="size-3 opacity-60" />
                        </button>
                    {:else}
                        <span class="text-muted-foreground">—</span>
                    {/if}
                </td>
                <td class="px-4 py-3">
                    <StatusBadge status={item.status ?? 'unknown'} />
                </td>
                <td class="px-4 py-3">
                    <div class="font-mono text-xs tabular-nums">
                        <span class={formatSignalClass(item.rx_power)}>
                            {formatPower(item.rx_power)}
                        </span>
                        <span class="text-muted-foreground"> / {formatPower(item.tx_power, true)}</span>
                    </div>
                </td>
                <td class="px-4 py-3 text-right">
                    <span class="font-mono text-xs tabular-nums text-muted-foreground">
                        {item.distance !== null ? `${item.distance} m` : '—'}
                    </span>
                </td>
                <td class="px-4 py-3">
                    <span class="text-xs text-muted-foreground">
                        {formatSyncedAt(item.synced_at)}
                    </span>
                </td>
        {/snippet}
    </DataTable>
</div>
