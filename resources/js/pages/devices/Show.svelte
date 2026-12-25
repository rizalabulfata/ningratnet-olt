<script module lang="ts">
    import { index as devicesIndex } from '@/routes/devices';

    export const layout = {
        breadcrumbs: [
            { title: 'nav.devices', href: devicesIndex() },
            { title: 'devices.show.breadcrumb', href: devicesIndex() },
        ],
    };
</script>

<script lang="ts">
    import { Deferred, Link, page, router } from '@inertiajs/svelte';
    import Pencil from '@lucide/svelte/icons/pencil';
    import RefreshCw from '@lucide/svelte/icons/refresh-cw';
    import RotateCcw from '@lucide/svelte/icons/rotate-ccw';
    import Trash2 from '@lucide/svelte/icons/trash-2';
    import AppHead from '@/components/AppHead.svelte';
    import ConfirmDialog from '@/components/ConfirmDialog.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import StatusBadge from '@/components/StatusBadge.svelte';
    import { Button } from '@/components/ui/button';
    import { Skeleton } from '@/components/ui/skeleton';
    import { t } from '@/lib/i18n.svelte';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import {
        destroy as devicesDestroy,
        edit as devicesEdit,
        resetBreaker as devicesResetBreaker,
        show as devicesShow,
    } from '@/routes/devices';

    type LiveInfo = {
        success: boolean;
        data: Record<string, string | null>;
        partial: boolean;
        cached: boolean;
        age_seconds: number;
        refreshing?: boolean;
        error: string | null;
    };

    let {
        device,
        recentLogs,
        scopedUsers,
        liveInfo,
    }: {
        device: {
            id: number;
            name: string;
            host: string;
            port: number;
            type: string;
            vendor: string | null;
            model: string | null;
            status: string;
            is_active: boolean;
            max_sessions: number;
            tags: string[];
            last_seen_at: string | null;
            last_error: string | null;
            last_synced_at: string | null;
            inventory_status?: string | null;
            last_sync_duration_ms?: number | null;
            last_sync_error?: string | null;
            circuit_breaker?: {
                open: boolean;
                failures: number;
                next_probe_at: number | null;
            };
            group: { id: number; name: string } | null;
            command_profile: { id: number; name: string } | null;
        };
        recentLogs: Array<{
            id: number;
            action_key: string;
            command: string;
            status: string;
            duration_ms: number;
            error: string | null;
            created_at: string | null;
        }>;
        scopedUsers: Array<{
            id: number;
            name: string;
            username: string | null;
            role: string;
            status: string;
        }>;
        liveInfo?: LiveInfo;
    } = $props();

    const can = $derived(page.props.auth?.can);
    let deleteOpen = $state(false);
    let deleting = $state(false);
    let refreshing = $state(false);
    let resettingBreaker = $state(false);
    let pollAttempts = $state(0);
    const MAX_POLL_ATTEMPTS = 10;

    $effect(() => {
        if (liveInfo && !liveInfo.refreshing) {
            pollAttempts = 0;

            return;
        }

        if (!liveInfo?.refreshing || pollAttempts >= MAX_POLL_ATTEMPTS) {
            return;
        }

        const timer = setTimeout(() => {
            pollAttempts += 1;
            router.get(
                toUrl(devicesShow(device.id)),
                {},
                {
                    only: ['liveInfo'],
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                },
            );
        }, 3000);

        return () => clearTimeout(timer);
    });

    function resetDeviceBreaker() {
        resettingBreaker = true;
        router.post(
            toUrl(devicesResetBreaker(device.id)),
            {},
            {
                preserveScroll: true,
                onSuccess: () => notify.success(t('devices.toast.breaker_reset')),
                onError: () => notify.error(t('devices.toast.breaker_failed')),
                onFinish: () => {
                    resettingBreaker = false;
                },
            },
        );
    }

    function refreshLiveInfo() {
        refreshing = true;
        pollAttempts = 0;
        router.get(
            toUrl(devicesShow(device.id)),
            { fresh: 1 },
            {
                only: ['liveInfo'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onFinish: () => {
                    refreshing = false;
                },
            },
        );
    }

    function deleteDevice() {
        deleting = true;
        router.delete(toUrl(devicesDestroy(device.id)), {
            onSuccess: () => notify.success(t('devices.toast.deleted')),
            onError: () => {
                deleting = false;
                notify.error(t('devices.toast.delete_failed'));
            },
        });
    }
</script>

<AppHead title={device.name} />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title={device.name}
        description={`${device.host}:${device.port} • ${device.vendor ?? t('devices.show.unknown_vendor')}`}
    >
        {#snippet actions()}
            <StatusBadge status={device.status} />
            {#if can?.devices.update && (device.circuit_breaker?.open || device.last_error)}
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={resettingBreaker}
                    onclick={resetDeviceBreaker}
                >
                    <RotateCcw class="mr-1.5 size-4" />
                    {t('devices.show.reset_breaker')}
                </Button>
            {/if}
            {#if can?.devices.update}
                <Button asChild variant="outline" size="sm">
                    {#snippet children(props)}
                        <Link {...props} href={toUrl(devicesEdit(device.id))}>
                            <Pencil class="mr-1.5 size-4" />
                            {t('common.edit')}
                        </Link>
                    {/snippet}
                </Button>
            {/if}
            {#if can?.devices.delete}
                <Button
                    type="button"
                    variant="destructive"
                    size="sm"
                    onclick={() => (deleteOpen = true)}
                >
                    <Trash2 class="mr-1.5 size-4" />
                    {t('common.delete')}
                </Button>
            {/if}
        {/snippet}
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="rounded-xl border border-border bg-card p-5 lg:col-span-2">
            <div class="mb-4 flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-medium">{t('devices.show.live_info')}</h2>
                    {#if liveInfo?.cached}
                        <p class="text-xs text-muted-foreground">
                            {t('devices.show.cached_ago', { seconds: liveInfo.age_seconds })}
                        </p>
                    {/if}
                </div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={refreshing}
                    onclick={refreshLiveInfo}
                >
                    <RefreshCw class={`mr-1.5 size-3.5 ${refreshing ? 'animate-spin' : ''}`} />
                    {t('common.refresh')}
                </Button>
            </div>

            <Deferred data="liveInfo">
                {#snippet fallback()}
                    <div class="grid gap-3 sm:grid-cols-2">
                        <Skeleton class="h-5 w-full" />
                        <Skeleton class="h-5 w-full" />
                        <Skeleton class="h-5 w-full" />
                        <Skeleton class="h-5 w-full" />
                    </div>
                {/snippet}

                {#if liveInfo?.refreshing && pollAttempts >= MAX_POLL_ATTEMPTS}
                    <div
                        class="rounded-md border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-amber-700 dark:text-amber-400"
                        role="alert"
                    >
                        {t('devices.show.refresh_timeout')}
                    </div>
                {:else if liveInfo?.refreshing}
                    <div class="rounded-md border border-border bg-muted/40 p-3 text-sm text-muted-foreground">
                        {t('devices.show.refreshing_bg')}
                    </div>
                {:else if liveInfo && !liveInfo.success}
                    <div
                        class="rounded-md border border-red-500/30 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-400"
                        role="alert"
                    >
                        {liveInfo.error ?? t('devices.show.fetch_failed')}
                    </div>
                {:else if liveInfo}
                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                        {#each Object.entries(liveInfo.data) as [key, val] (key)}
                            <div class="flex flex-col rounded-md bg-muted/40 p-2.5">
                                <dt class="text-xs uppercase text-muted-foreground">
                                    {key.replaceAll('_', ' ')}
                                </dt>
                                <dd class="mt-0.5 font-mono text-xs">
                                    {val ?? '—'}
                                </dd>
                            </div>
                        {/each}
                    </dl>
                {/if}
            </Deferred>
        </div>

        <div class="rounded-xl border border-border bg-card p-5">
            <h2 class="mb-3 text-base font-medium">{t('devices.show.configuration')}</h2>
            <dl class="grid gap-2.5 text-sm">
                <div class="flex justify-between">
                    <dt class="text-muted-foreground">{t('common.type')}</dt>
                    <dd class="uppercase">{device.type}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-muted-foreground">{t('common.group')}</dt>
                    <dd>{device.group?.name ?? t('devices.show.ungrouped')}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-muted-foreground">{t('devices.show.profile')}</dt>
                    <dd>{device.command_profile?.name ?? t('common.none')}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-muted-foreground">{t('devices.show.max_sessions')}</dt>
                    <dd>{device.max_sessions}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-muted-foreground">{t('devices.show.active')}</dt>
                    <dd>{device.is_active ? t('common.yes') : t('common.no')}</dd>
                </div>
            </dl>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="rounded-xl border border-border bg-card p-5">
            <h2 class="mb-3 text-base font-medium">{t('devices.show.recent_logs')}</h2>
            {#if recentLogs.length === 0}
                <p class="text-sm text-muted-foreground">{t('dashboard.no_commands_executed')}</p>
            {:else}
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-border text-muted-foreground">
                            <tr>
                                <th class="py-2 pr-3">{t('common.action')}</th>
                                <th class="py-2 pr-3">{t('common.status')}</th>
                                <th class="py-2 pr-3">{t('common.duration')}</th>
                                <th class="py-2">{t('common.time')}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            {#each recentLogs as log (log.id)}
                                <tr>
                                    <td class="py-2 pr-3 font-mono">{log.action_key}</td>
                                    <td class="py-2 pr-3">
                                        <StatusBadge status={log.status} />
                                    </td>
                                    <td class="py-2 pr-3">{log.duration_ms} ms</td>
                                    <td class="py-2 text-muted-foreground">
                                        {log.created_at
                                            ? new Date(log.created_at).toLocaleString()
                                            : '—'}
                                    </td>
                                </tr>
                            {/each}
                        </tbody>
                    </table>
                </div>
            {/if}
        </div>

        <div class="rounded-xl border border-border bg-card p-5">
            <h2 class="mb-3 text-base font-medium">{t('devices.show.telegram_scope')}</h2>
            {#if scopedUsers.length === 0}
                <p class="text-sm text-muted-foreground">
                    {t('devices.show.no_scoped_users')}
                </p>
            {:else}
                <ul class="divide-y divide-border text-sm">
                    {#each scopedUsers as user (user.id)}
                        <li class="flex items-center justify-between py-2">
                            <div>
                                <div class="font-medium">{user.name}</div>
                                <div class="text-xs text-muted-foreground">
                                    {user.username ? `@${user.username}` : t('devices.show.no_username')} • {user.role}
                                </div>
                            </div>
                            <StatusBadge status={user.status} />
                        </li>
                    {/each}
                </ul>
            {/if}
        </div>
    </div>
</div>

<ConfirmDialog
    bind:open={deleteOpen}
    title={t('devices.show.delete_title', { name: device.name })}
    description={t('devices.show.delete_desc')}
    confirmLabel={t('common.delete')}
    destructive
    loading={deleting}
    onConfirm={deleteDevice}
/>
