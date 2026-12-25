<script module lang="ts">
    import { index as deviceHealthIndex } from '@/routes/device-health';

    export const layout = {
        breadcrumbs: [{ title: 'nav.device_health', href: deviceHealthIndex() }],
    };
</script>

<script lang="ts">
    import { Link, page, router } from '@inertiajs/svelte';
    import RotateCcw from '@lucide/svelte/icons/rotate-ccw';
    import AppHead from '@/components/AppHead.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import StatusBadge from '@/components/StatusBadge.svelte';
    import { Badge } from '@/components/ui/badge';
    import { Button } from '@/components/ui/button';
    import { t } from '@/lib/i18n.svelte';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import {
        resetBreaker as devicesResetBreaker,
        show as devicesShow,
    } from '@/routes/devices';

    type DeviceHealthRow = {
        id: number;
        name: string;
        host: string;
        type: string;
        status: string;
        is_active: boolean;
        group: string | null;
        profile: string | null;
        breaker_open: boolean;
        breaker_failures: number;
        breaker_next_probe_at: number | null;
        total_24h: number;
        success_rate_24h: number | null;
        p50_ms: number | null;
        p95_ms: number | null;
        last_synced_at: string | null;
        inventory_status: string | null;
        last_sync_duration_ms: number | null;
        is_stale_inventory: boolean;
        last_error: string | null;
    };

    let {
        summary,
        devices,
    }: {
        summary: {
            total: number;
            online: number;
            offline: number;
            breaker_open: number;
            stale_inventory: number;
        };
        devices: DeviceHealthRow[];
    } = $props();

    const can = $derived(page.props.auth?.can);
    let resettingId = $state<number | null>(null);

    function resetBreaker(deviceId: number) {
        resettingId = deviceId;
        router.post(
            toUrl(devicesResetBreaker(deviceId)),
            {},
            {
                preserveScroll: true,
                onSuccess: () => notify.success(t('devices.toast.breaker_reset')),
                onError: () => notify.error(t('devices.toast.breaker_failed')),
                onFinish: () => {
                    resettingId = null;
                },
            },
        );
    }

    function formatSyncAge(iso: string | null): string {
        if (!iso) return t('common.never');
        const diffMin = Math.max(
            0,
            Math.floor((Date.now() - new Date(iso).getTime()) / 60000),
        );
        if (diffMin < 1) return t('common.just_now');
        if (diffMin < 60) return t('common.minutes_ago', { minutes: diffMin });
        const hours = Math.floor(diffMin / 60);
        return t('common.hours_minutes_ago', { hours, minutes: diffMin % 60 });
    }
</script>

<AppHead title={t('health.title')} />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title={t('health.title')}
        description={t('health.description')}
    />

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-border bg-card p-4">
            <p class="text-xs text-muted-foreground">{t('health.total_devices')}</p>
            <p class="mt-1 text-2xl font-semibold">{summary.total}</p>
        </div>
        <div class="rounded-xl border border-border bg-card p-4">
            <p class="text-xs text-muted-foreground">{t('health.online')}</p>
            <p class="mt-1 text-2xl font-semibold text-emerald-600 dark:text-emerald-400">
                {summary.online}
            </p>
        </div>
        <div class="rounded-xl border border-border bg-card p-4">
            <p class="text-xs text-muted-foreground">{t('health.breaker_open')}</p>
            <p class="mt-1 text-2xl font-semibold text-red-600 dark:text-red-400">
                {summary.breaker_open}
            </p>
        </div>
        <div class="rounded-xl border border-border bg-card p-4">
            <p class="text-xs text-muted-foreground">{t('health.stale_inventory')}</p>
            <p class="mt-1 text-2xl font-semibold text-amber-600 dark:text-amber-400">
                {summary.stale_inventory}
            </p>
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-border bg-card">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
                <tr>
                    <th class="px-4 py-3">{t('health.col.device')}</th>
                    <th class="px-4 py-3">{t('health.col.status')}</th>
                    <th class="px-4 py-3">{t('health.col.breaker')}</th>
                    <th class="px-4 py-3">{t('health.col.success_24h')}</th>
                    <th class="px-4 py-3">{t('health.col.latency')}</th>
                    <th class="px-4 py-3">{t('health.col.inventory_sync')}</th>
                    <th class="px-4 py-3">{t('health.col.last_error')}</th>
                    <th class="px-4 py-3 text-right">{t('health.col.actions')}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                {#each devices as device (device.id)}
                    <tr class="hover:bg-muted/30">
                        <td class="px-4 py-3">
                            <Link
                                href={toUrl(devicesShow(device.id))}
                                class="font-medium hover:underline"
                            >
                                {device.name}
                            </Link>
                            <div class="font-mono text-xs text-muted-foreground">
                                {device.host}
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <StatusBadge status={device.status} />
                        </td>
                        <td class="px-4 py-3">
                            {#if device.breaker_open}
                                <Badge variant="destructive">
                                    {t('health.breaker.open', { count: device.breaker_failures })}
                                </Badge>
                            {:else if device.breaker_failures > 0}
                                <Badge variant="secondary">
                                    {t('health.breaker.warn', { count: device.breaker_failures })}
                                </Badge>
                            {:else}
                                <Badge variant="outline">{t('health.breaker.closed')}</Badge>
                            {/if}
                        </td>
                        <td class="px-4 py-3 font-mono text-xs">
                            {#if device.success_rate_24h !== null}
                                {device.success_rate_24h}% ({device.total_24h})
                            {:else}
                                —
                            {/if}
                        </td>
                        <td class="px-4 py-3 font-mono text-xs">
                            {#if device.p50_ms !== null}
                                {device.p50_ms}ms / {device.p95_ms}ms
                            {:else}
                                —
                            {/if}
                        </td>
                        <td class="px-4 py-3 text-xs">
                            <span
                                class={device.is_stale_inventory
                                    ? 'font-medium text-amber-600 dark:text-amber-400'
                                    : 'text-muted-foreground'}
                            >
                                {formatSyncAge(device.last_synced_at)}
                            </span>
                            {#if device.inventory_status === 'failed'}
                                <Badge variant="destructive" class="ml-1.5 text-[10px]">
                                    {t('common.failed')}
                                </Badge>
                            {/if}
                        </td>
                        <td class="max-w-xs truncate px-4 py-3 text-xs text-muted-foreground" title={device.last_error ?? ''}>
                            {device.last_error ?? '—'}
                        </td>
                        <td class="px-4 py-3 text-right">
                            {#if can?.devices.update && (device.breaker_open || device.breaker_failures > 0 || device.last_error)}
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={resettingId === device.id}
                                    onclick={() => resetBreaker(device.id)}
                                >
                                    <RotateCcw class="mr-1.5 size-3.5" />
                                    {t('health.reset_breaker')}
                                </Button>
                            {/if}
                        </td>
                    </tr>
                {:else}
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-muted-foreground">
                            {t('health.empty')}
                        </td>
                    </tr>
                {/each}
            </tbody>
        </table>
    </div>
</div>
