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
    import Activity from '@lucide/svelte/icons/activity';
    import AlertTriangle from '@lucide/svelte/icons/alert-triangle';
    import CheckCircle2 from '@lucide/svelte/icons/check-circle-2';
    import Copy from '@lucide/svelte/icons/copy';
    import Cpu from '@lucide/svelte/icons/cpu';
    import Download from '@lucide/svelte/icons/download';
    import Power from '@lucide/svelte/icons/power';
    import RefreshCw from '@lucide/svelte/icons/refresh-cw';
    import SlidersHorizontal from '@lucide/svelte/icons/sliders-horizontal';
    import WifiOff from '@lucide/svelte/icons/wifi-off';
    import AppHead from '@/components/AppHead.svelte';
    import ConfirmDialog from '@/components/ConfirmDialog.svelte';
    import DataTable from '@/components/DataTable.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import StatusBadge from '@/components/StatusBadge.svelte';
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogContent,
        DialogDescription,
        DialogFooter,
        DialogTitle,
    } from '@/components/ui/dialog';
    import type { ColumnDef, PaginatedMeta, SortDirection } from '@/lib/table';
    import { buildTableQuery, hasActiveFilters } from '@/lib/table';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import { show as devicesShow } from '@/routes/devices';
    import {
        check as onuInventoryCheck,
        exportMethod as onuInventoryExport,
        index as onuInventoryRoute,
        restart as onuInventoryRestart,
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
    let filterModalOpen = $state(false);
    let draftDevice = $state('');
    let draftPon = $state('');
    let draftStatus = $state('');
    let draftSignal = $state('');

    type OnuCheckResponse = {
        ok: boolean;
        is_last_known: boolean;
        duration_ms: number;
        error: string | null;
        onu: {
            id: number;
            device_name: string;
            onu_id: string;
            pon_port: string | null;
            name: string | null;
            mac: string | null;
            sn: string | null;
            status: string | null;
            reason: string | null;
            rx_power: number | null;
            tx_power: number | null;
            temperature: number | null;
            voltage: number | null;
            bias_current: number | null;
            distance: number | null;
            synced_at: string | null;
        };
    };

    let checkingId = $state<number | null>(null);
    let checkOpen = $state(false);
    let selectedOnu = $state<OnuRow | null>(null);
    let checkResult = $state<OnuCheckResponse | null>(null);
    let checkError = $state<string | null>(null);
    let restartConfirmOpen = $state(false);
    let restarting = $state(false);
    let restartFeedback = $state<{ ok: boolean; message: string } | null>(null);

    const SCROLL_STORAGE_KEY = 'onu-inventory:scrollY';

    $effect(() => {
        search = queryFilters.search ?? '';
        deviceFilter = queryFilters.device_id ?? '';
        ponFilter = queryFilters.pon_port ?? '';
        statusFilter = queryFilters.status ?? '';
        signalFilter = queryFilters.signal ?? '';
    });

    $effect(() => {
        const saved = sessionStorage.getItem(SCROLL_STORAGE_KEY);
        if (saved !== null) {
            const y = Number(saved);
            if (!Number.isNaN(y) && y > 0) {
                requestAnimationFrame(() => window.scrollTo({ top: y, behavior: 'instant' }));
            }
        }
    });

    const columns: ColumnDef[] = [
        { key: 'onu_id', label: 'OLT / ONU ID', sortable: true },
        { key: 'name', label: 'Name', sortable: true },
        { key: 'mac', label: 'MAC / SN' },
        { key: 'status', label: 'Status', sortable: true },
        { key: 'rx_power', label: 'Rx / Tx (dBm)', sortable: true },
        { key: 'distance', label: 'Distance', sortable: true, class: 'text-right' },
        { key: 'synced_at', label: 'Synced', sortable: true },
        {
            key: 'actions',
            label: 'Action',
            class: 'sticky right-0 z-20 bg-muted text-right shadow-[-1px_0_0_0_var(--border),-8px_0_12px_-8px_rgba(0,0,0,0.22)] md:static md:z-auto md:bg-transparent md:shadow-none',
        },
    ];

    function navigate(next: {
        search?: string;
        sort?: string;
        direction?: SortDirection;
        page?: number;
    }) {
        const scrollY = window.scrollY;
        sessionStorage.setItem(SCROLL_STORAGE_KEY, String(scrollY));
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
                preserveScroll: true,
                replace: true,
                onFinish: () => {
                    loading = false;
                    requestAnimationFrame(() => window.scrollTo({ top: scrollY, behavior: 'instant' }));
                },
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

    function openFilterModal() {
        draftDevice = deviceFilter;
        draftPon = ponFilter;
        draftStatus = statusFilter;
        draftSignal = signalFilter;
        filterModalOpen = true;
    }

    function applyModalFilters() {
        deviceFilter = draftDevice;
        ponFilter = draftPon;
        statusFilter = draftStatus;
        signalFilter = draftSignal;
        filterModalOpen = false;
        navigate({ page: 1 });
    }

    function clearModalFilters() {
        draftDevice = '';
        draftPon = '';
        draftStatus = '';
        draftSignal = '';
        applyModalFilters();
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

    function getXsrfToken(): string {
        const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
        return match ? decodeURIComponent(match[1]) : '';
    }

    async function checkOnu(item: OnuRow) {
        selectedOnu = item;
        checkOpen = true;
        checkResult = null;
        checkError = null;
        restartFeedback = null;
        checkingId = item.id;

        try {
            const xsrf = getXsrfToken();
            const res = await fetch(toUrl(onuInventoryCheck(item.id)), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
                },
                body: JSON.stringify({ force_fresh: true }),
            });

            if (res.ok) {
                const data = (await res.json()) as OnuCheckResponse;
                checkResult = data;

                if (data.ok && !data.is_last_known) {
                    router.reload({ only: ['onus', 'stats'] });
                }
            } else {
                const payload = (await res.json().catch(() => null)) as { error?: string; message?: string } | null;
                checkError = payload?.error ?? payload?.message ?? `HTTP ${res.status} error`;
            }
        } catch {
            checkError = 'Network error while checking ONU optical status.';
        } finally {
            checkingId = null;
        }
    }

    async function confirmRestartOnu() {
        if (!selectedOnu || restarting) return;

        restarting = true;
        restartFeedback = null;

        try {
            const xsrf = getXsrfToken();
            const res = await fetch(toUrl(onuInventoryRestart(selectedOnu.id)), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
                },
            });

            const payload = (await res.json().catch(() => null)) as {
                ok?: boolean;
                message?: string;
                error?: string;
            } | null;

            if (res.ok && payload?.ok) {
                const message =
                    payload.message ??
                    `Restart command sent to ${selectedOnu.name ?? selectedOnu.onu_id}.`;
                restartFeedback = { ok: true, message };
                notify.success(message);
            } else {
                const message =
                    payload?.error ??
                    payload?.message ??
                    `Failed to restart ONU (HTTP ${res.status}).`;
                restartFeedback = { ok: false, message };
                notify.error(message);
            }
        } catch {
            const message = 'Network error while sending ONU restart command.';
            restartFeedback = { ok: false, message };
            notify.error(message);
        } finally {
            restarting = false;
            restartConfirmOpen = false;
        }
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

    const activeFilterCount = $derived(
        [deviceFilter, ponFilter, statusFilter, signalFilter].filter(Boolean).length,
    );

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

<div class="flex w-full min-w-0 max-w-full flex-1 flex-col gap-4 p-3 sm:gap-6 sm:p-4 md:p-6">
    <PageHeader
        title="ONU Inventory"
        description="Search, inspect, and sync ONUs across all OLTs."
    >
        {#snippet actions()}
            <Button asChild variant="outline" size="sm">
                {#snippet children(props)}
                    <a {...props} href={exportHref}>
                        <Download class="mr-1.5 size-4" />
                        <span class="sm:hidden">Export</span>
                        <span class="hidden sm:inline">Export CSV</span>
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
                    <span class="sm:hidden">Sync</span>
                    <span class="hidden sm:inline">Queue Sync</span>
                </Button>
                <Button
                    type="button"
                    size="sm"
                    disabled={syncingId !== null}
                    onclick={() => triggerSync(deviceFilter ? Number(deviceFilter) : null, true)}
                >
                    <RefreshCw class={`mr-1.5 size-4 ${syncingId !== null ? 'animate-spin' : ''}`} />
                    <span class="sm:hidden">Fetch</span>
                    <span class="hidden sm:inline">
                        {deviceFilter ? 'Fetch from Selected OLT' : 'Fetch from All OLTs'}
                    </span>
                </Button>
            {/if}
        {/snippet}
    </PageHeader>

    <!-- KPI Cards -->
    <div class="w-full min-w-0 max-w-full overflow-x-auto pb-1.5 md:overflow-visible md:pb-0">
        <div class="flex w-max snap-x snap-mandatory gap-2.5 md:grid md:w-full md:grid-cols-2 md:gap-4 lg:grid-cols-4">
            <button
                type="button"
                class="flex w-[152px] shrink-0 snap-start items-center justify-between gap-2 rounded-xl border border-border bg-card p-3 text-left transition hover:border-primary/50 md:w-auto md:p-4"
                onclick={() => {
                    statusFilter = '';
                    signalFilter = '';
                    navigate({ page: 1 });
                }}
            >
                <div>
                    <p class="text-[11px] font-medium whitespace-nowrap text-muted-foreground sm:text-xs">Total ONUs</p>
                    <p class="mt-0.5 text-xl font-semibold tabular-nums sm:mt-1 sm:text-2xl">{stats.total}</p>
                </div>
                <Cpu class="size-4 shrink-0 text-muted-foreground sm:size-5" />
            </button>

            <button
                type="button"
                class={`flex w-[152px] shrink-0 snap-start items-center justify-between gap-2 rounded-xl border bg-card p-3 text-left transition hover:border-emerald-500/50 md:w-auto md:p-4 ${statusFilter === 'online' ? 'border-emerald-500 ring-1 ring-emerald-500/30' : 'border-border'}`}
                onclick={() => {
                    statusFilter = statusFilter === 'online' ? '' : 'online';
                    signalFilter = '';
                    navigate({ page: 1 });
                }}
            >
                <div>
                    <p class="text-[11px] font-medium whitespace-nowrap text-muted-foreground sm:text-xs">Online</p>
                    <p class="mt-0.5 text-xl font-semibold tabular-nums text-emerald-600 dark:text-emerald-400 sm:mt-1 sm:text-2xl">
                        {stats.online}
                    </p>
                </div>
                <CheckCircle2 class="size-4 shrink-0 text-emerald-500 sm:size-5" />
            </button>

            <button
                type="button"
                class={`flex w-[152px] shrink-0 snap-start items-center justify-between gap-2 rounded-xl border bg-card p-3 text-left transition hover:border-red-500/50 md:w-auto md:p-4 ${statusFilter === 'offline' ? 'border-red-500 ring-1 ring-red-500/30' : 'border-border'}`}
                onclick={() => {
                    statusFilter = statusFilter === 'offline' ? '' : 'offline';
                    signalFilter = '';
                    navigate({ page: 1 });
                }}
            >
                <div>
                    <p class="text-[11px] font-medium whitespace-nowrap text-muted-foreground sm:text-xs">Offline</p>
                    <p class="mt-0.5 text-xl font-semibold tabular-nums text-red-600 dark:text-red-400 sm:mt-1 sm:text-2xl">
                        {stats.offline}
                    </p>
                </div>
                <WifiOff class="size-4 shrink-0 text-red-500 sm:size-5" />
            </button>

            <button
                type="button"
                class={`flex w-[152px] shrink-0 snap-start items-center justify-between gap-2 rounded-xl border bg-card p-3 text-left transition hover:border-amber-500/50 md:w-auto md:p-4 ${signalFilter === 'weak' ? 'border-amber-500 ring-1 ring-amber-500/30' : 'border-border'}`}
                onclick={() => {
                    signalFilter = signalFilter === 'weak' ? '' : 'weak';
                    statusFilter = '';
                    navigate({ page: 1 });
                }}
            >
                <div>
                    <p class="text-[11px] font-medium whitespace-nowrap text-muted-foreground sm:text-xs">
                        <span class="md:hidden">Weak (&lt; {rxThreshold})</span>
                        <span class="hidden md:inline">Weak Signal (&lt; {rxThreshold} dBm)</span>
                    </p>
                    <p class="mt-0.5 text-xl font-semibold tabular-nums text-amber-600 dark:text-amber-400 sm:mt-1 sm:text-2xl">
                        {stats.weak}
                    </p>
                </div>
                <AlertTriangle class="size-4 shrink-0 text-amber-500 sm:size-5" />
            </button>
        </div>
    </div>

    <!-- Per-OLT Sync Strip -->
    {#if olts.length > 0}
        <div class="w-full min-w-0 max-w-full overflow-x-auto pb-1.5 md:overflow-visible md:pb-0">
            <div class="flex w-max flex-nowrap items-center gap-2 md:w-full md:flex-wrap">
                {#each olts as olt (olt.id)}
                    <div
                        class={`flex shrink-0 items-center gap-2 rounded-lg border px-2.5 py-1.5 text-xs whitespace-nowrap sm:px-3 ${String(olt.id) === deviceFilter ? 'border-primary bg-primary/5' : 'border-border bg-card'}`}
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
        </div>
    {/if}

    <DataTable
        {columns}
        items={onus.data}
        meta={onus}
        bind:search
        searchPlaceholder="Search by customer name, ONU ID, MAC, SN, or OLT…"
        searchDebounceMs={600}
        inlineMobileToolbar={true}
        sort={queryFilters.sort}
        direction={queryFilters.direction}
        {loading}
        hasFilters={activeFilters}
        onQueryChange={navigate}
        onResetFilters={resetFilters}
    >
        {#snippet filters()}
            <Button
                type="button"
                variant={activeFilterCount > 0 ? 'default' : 'outline'}
                size="sm"
                class="md:hidden"
                onclick={openFilterModal}
            >
                <SlidersHorizontal class="mr-1.5 size-4" />
                Filters
                {#if activeFilterCount > 0}
                    <span class="ml-1.5 inline-flex size-4 items-center justify-center rounded-full bg-primary-foreground/20 text-[10px] font-semibold tabular-nums">
                        {activeFilterCount}
                    </span>
                {/if}
            </Button>

            <div class="hidden md:flex md:flex-wrap md:items-center md:gap-2">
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
            </div>
        {/snippet}

        {#snippet row(item)}
            {@const identifier = item.mac ?? item.sn}
            <td class="px-3 py-2.5 whitespace-nowrap sm:px-4 sm:py-3">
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
                    <p class="mt-0.5 font-mono text-[11px] text-muted-foreground">{item.onu_id}</p>
                </td>
                <td class="px-3 py-2.5 sm:px-4 sm:py-3">
                    <span class={`block max-w-[160px] truncate sm:max-w-none ${item.name ? 'font-medium' : 'text-muted-foreground'}`}>
                        {item.name ?? 'NA'}
                    </span>
                </td>
                <td class="px-3 py-2.5 whitespace-nowrap sm:px-4 sm:py-3">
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
                <td class="px-3 py-2.5 whitespace-nowrap sm:px-4 sm:py-3">
                    <StatusBadge status={item.status ?? 'unknown'} />
                    {#if item.reason}
                        <p class="mt-0.5 text-[11px] text-muted-foreground">{item.reason}</p>
                    {/if}
                </td>
                <td class="px-3 py-2.5 whitespace-nowrap sm:px-4 sm:py-3">
                    <div class="font-mono text-xs tabular-nums">
                        <span class={formatSignalClass(item.rx_power)}>
                            {formatPower(item.rx_power)}
                        </span>
                        <span class="text-muted-foreground"> / {formatPower(item.tx_power, true)}</span>
                    </div>
                </td>
                <td class="px-3 py-2.5 text-right whitespace-nowrap sm:px-4 sm:py-3">
                    <span class="font-mono text-xs tabular-nums text-muted-foreground">
                        {item.distance !== null ? `${item.distance} m` : '—'}
                    </span>
                </td>
                <td class="px-3 py-2.5 whitespace-nowrap sm:px-4 sm:py-3">
                    <span class="text-xs text-muted-foreground">
                        {formatSyncedAt(item.synced_at)}
                    </span>
                </td>
                <td class="sticky right-0 z-10 bg-card px-2.5 py-2.5 text-right whitespace-nowrap shadow-[-1px_0_0_0_var(--border),-8px_0_12px_-8px_rgba(0,0,0,0.22)] transition-colors group-hover:bg-muted md:static md:z-auto md:bg-transparent md:px-4 md:py-3 md:shadow-none md:group-hover:bg-transparent">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-7 px-2 text-xs sm:h-8 sm:px-3 sm:text-sm"
                        disabled={!item.device || checkingId !== null}
                        onclick={() => checkOnu(item)}
                    >
                        {#if checkingId === item.id}
                            <RefreshCw class="mr-1 size-3.5 animate-spin sm:mr-1.5" />
                            Checking…
                        {:else}
                            <Activity class="mr-1 size-3.5 sm:mr-1.5" />
                            Check
                        {/if}
                    </Button>
                </td>
        {/snippet}
    </DataTable>
</div>

<Dialog bind:open={filterModalOpen}>
    <DialogContent class="sm:max-w-md">
        <div class="flex flex-col gap-1.5">
            <DialogTitle>Filter ONU Inventory</DialogTitle>
            <DialogDescription>
                Narrow down ONUs by OLT, PON port, operational status, or optical signal.
            </DialogDescription>
        </div>

        <div class="grid gap-3 py-2">
            <div class="grid gap-1.5">
                <label for="mobile-filter-olt" class="text-xs font-medium text-muted-foreground">
                    OLT Device
                </label>
                <select
                    id="mobile-filter-olt"
                    class="h-9 w-full rounded-md border border-input bg-background px-2.5 text-sm"
                    value={draftDevice}
                    onchange={(e) => {
                        draftDevice = (e.currentTarget as HTMLSelectElement).value;
                        draftPon = '';
                    }}
                >
                    <option value="">All OLTs</option>
                    {#each olts as olt (olt.id)}
                        <option value={String(olt.id)}>{olt.name}</option>
                    {/each}
                </select>
            </div>

            <div class="grid gap-1.5">
                <label for="mobile-filter-pon" class="text-xs font-medium text-muted-foreground">
                    PON Port
                </label>
                <select
                    id="mobile-filter-pon"
                    class="h-9 w-full rounded-md border border-input bg-background px-2.5 text-sm"
                    bind:value={draftPon}
                >
                    <option value="">All PON Ports</option>
                    {#each ponPorts as port (port)}
                        <option value={port}>{port}</option>
                    {/each}
                </select>
            </div>

            <div class="grid gap-1.5">
                <label for="mobile-filter-status" class="text-xs font-medium text-muted-foreground">
                    Status
                </label>
                <select
                    id="mobile-filter-status"
                    class="h-9 w-full rounded-md border border-input bg-background px-2.5 text-sm"
                    bind:value={draftStatus}
                >
                    <option value="">All Status</option>
                    <option value="online">Online / Up</option>
                    <option value="offline">Offline / Down</option>
                </select>
            </div>

            <div class="grid gap-1.5">
                <label for="mobile-filter-signal" class="text-xs font-medium text-muted-foreground">
                    Optical Signal
                </label>
                <select
                    id="mobile-filter-signal"
                    class="h-9 w-full rounded-md border border-input bg-background px-2.5 text-sm"
                    bind:value={draftSignal}
                >
                    <option value="">All Signals</option>
                    <option value="good">Good (≥ {rxThreshold} dBm)</option>
                    <option value="weak">Weak (&lt; {rxThreshold} dBm)</option>
                    <option value="unknown">No / Invalid Reading</option>
                </select>
            </div>
        </div>

        <DialogFooter>
            <Button type="button" variant="outline" size="sm" onclick={clearModalFilters}>
                Clear Filters
            </Button>
            <Button type="button" size="sm" onclick={applyModalFilters}>
                Apply Filters
            </Button>
        </DialogFooter>
    </DialogContent>
</Dialog>

<Dialog bind:open={checkOpen}>
    <DialogContent class="sm:max-w-lg">
        <div class="flex flex-col gap-1.5">
            <DialogTitle>
                {selectedOnu?.name ?? 'NA'}
            </DialogTitle>
            <DialogDescription>
                {selectedOnu?.device?.name ?? 'Unknown OLT'} • <span class="font-mono">{selectedOnu?.onu_id}</span>
            </DialogDescription>
        </div>

        {#if checkingId !== null && !checkResult}
            <div class="flex items-center gap-3 rounded-lg border border-border bg-muted/40 p-4 text-sm text-muted-foreground">
                <RefreshCw class="size-4 animate-spin text-primary" />
                <span>Querying live optical data from OLT…</span>
            </div>
        {:else if checkError}
            <div class="rounded-lg border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-600 dark:text-red-400">
                {checkError}
            </div>
        {:else if checkResult}
            {@const detail = checkResult.onu}
            <div class="space-y-4">
                {#if checkResult.error || checkResult.is_last_known}
                    <div class="rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-700 dark:text-amber-300">
                        {#if checkResult.error}
                            <p class="font-medium">Live probe failed: {checkResult.error}</p>
                        {/if}
                        <p class="mt-0.5">Showing last-known inventory data.</p>
                    </div>
                {/if}

                <div class="grid grid-cols-2 gap-3 rounded-lg border border-border bg-card p-4 text-sm">
                    <div>
                        <p class="text-xs text-muted-foreground">Status</p>
                        <div class="mt-1">
                            <StatusBadge status={detail.status ?? 'unknown'} />
                        </div>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">MAC / SN</p>
                        <p class="mt-1 font-mono text-xs">{detail.mac ?? detail.sn ?? '—'}</p>
                    </div>
                    {#if detail.reason}
                        <div class="col-span-2">
                            <p class="text-xs text-muted-foreground">Offline Reason</p>
                            <p class="mt-1 text-xs font-medium text-amber-600 dark:text-amber-400">
                                {detail.reason}
                            </p>
                        </div>
                    {/if}
                    <div>
                        <p class="text-xs text-muted-foreground">RX Power</p>
                        <p class={`mt-1 font-mono font-medium tabular-nums ${formatSignalClass(detail.rx_power)}`}>
                            {detail.rx_power !== null ? `${formatPower(detail.rx_power)} dBm` : '—'}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">TX Power</p>
                        <p class="mt-1 font-mono font-medium tabular-nums">
                            {detail.tx_power !== null ? `${formatPower(detail.tx_power, true)} dBm` : '—'}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">Temperature</p>
                        <p class="mt-1 font-mono tabular-nums">
                            {detail.temperature !== null ? `${detail.temperature.toFixed(2)} °C` : '—'}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">Voltage / Bias</p>
                        <p class="mt-1 font-mono tabular-nums">
                            {detail.voltage !== null ? `${detail.voltage.toFixed(2)} V` : '—'}
                            {' / '}
                            {detail.bias_current !== null ? `${detail.bias_current.toFixed(1)} mA` : '—'}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">Distance</p>
                        <p class="mt-1 font-mono tabular-nums">
                            {detail.distance !== null ? `${detail.distance} m` : '—'}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">Probe Time</p>
                        <p class="mt-1 font-mono text-xs tabular-nums">
                            {checkResult.duration_ms} ms
                        </p>
                    </div>
                </div>

                <p class="text-xs text-muted-foreground">
                    Synced: {formatSyncedAt(detail.synced_at)}
                </p>
            </div>
        {/if}

        {#if restartFeedback}
            <div
                class={`rounded-lg border p-3 text-xs ${
                    restartFeedback.ok
                        ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                        : 'border-red-500/30 bg-red-500/10 text-red-600 dark:text-red-400'
                }`}
            >
                {restartFeedback.message}
            </div>
        {/if}

        <DialogFooter>
            {#if can?.devices.update && selectedOnu?.device}
                <Button
                    type="button"
                    variant="destructive"
                    size="sm"
                    disabled={restarting || checkingId !== null}
                    onclick={() => (restartConfirmOpen = true)}
                >
                    <Power class="mr-1.5 size-3.5" />
                    Restart ONU
                </Button>
            {/if}
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={!selectedOnu || checkingId !== null || restarting}
                onclick={() => selectedOnu && checkOnu(selectedOnu)}
            >
                <RefreshCw class={`mr-1.5 size-3.5 ${checkingId !== null ? 'animate-spin' : ''}`} />
                Refresh
            </Button>
            <Button type="button" size="sm" disabled={restarting} onclick={() => (checkOpen = false)}>
                Close
            </Button>
        </DialogFooter>
    </DialogContent>
</Dialog>

<ConfirmDialog
    bind:open={restartConfirmOpen}
    title="Restart ONU"
    description={`Are you sure you want to restart ${selectedOnu?.name ?? 'NA'} (${selectedOnu?.onu_id ?? ''}) on ${selectedOnu?.device?.name ?? 'this OLT'}? The customer will briefly lose connectivity while the ONU reboots.`}
    confirmLabel="Restart ONU"
    destructive={true}
    loading={restarting}
    onConfirm={confirmRestartOnu}
/>
