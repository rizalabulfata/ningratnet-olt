<script module lang="ts">
    import { dashboard } from '@/routes';

    export const layout = {
        breadcrumbs: [
            {
                title: 'nav.dashboard',
                href: dashboard(),
            },
        ],
    };
</script>

<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import Activity from '@lucide/svelte/icons/activity';
    import Bot from '@lucide/svelte/icons/bot';
    import Router from '@lucide/svelte/icons/router';
    import Terminal from '@lucide/svelte/icons/terminal';
    import AppHead from '@/components/AppHead.svelte';
    import StatusBadge from '@/components/StatusBadge.svelte';
    import { Button } from '@/components/ui/button';
    import { t } from '@/lib/i18n.svelte';
    import { toUrl } from '@/lib/utils';
    import { index as auditLogsIndex } from '@/routes/audit-logs';
    import { index as devicesIndex } from '@/routes/devices';
    import { index as telegramUsersIndex } from '@/routes/telegram-users';

    type Stats = {
        online_devices: number;
        total_devices: number;
        offline_onus: number;
        pending_bot_users: number;
        commands_today: number;
        commands_success_today: number;
    };

    type RecentLog = {
        id: number;
        device_name: string;
        action_key: string;
        status: string;
        duration_ms: number;
        created_at: string | null;
    };

    let {
        stats,
        recentLogs,
    }: {
        stats: Stats | undefined;
        recentLogs: RecentLog[] | undefined;
    } = $props();

    const can = $derived(page.props.auth?.can);

    function formatDuration(ms: number): string {
        if (ms < 1000) return `${ms}ms`;
        return `${(ms / 1000).toFixed(1)}s`;
    }

    function formatDate(iso: string | null): string {
        if (!iso) return '—';
        return new Date(iso).toLocaleString();
    }

    const successRate = $derived.by(() => {
        if (!stats || stats.commands_today === 0) return null;
        return Math.round((stats.commands_success_today / stats.commands_today) * 100);
    });
</script>

<AppHead title={t('dashboard.title')} />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">

    <!-- Stat cards -->
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <!-- Online Devices -->
        <div class="rounded-xl border border-border bg-card p-5 shadow-sm">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-muted-foreground">{t('dashboard.online_devices')}</p>
                    {#if stats}
                        <p class="mt-1 text-3xl font-bold tabular-nums">{stats.online_devices}</p>
                        <p class="mt-0.5 text-xs text-muted-foreground">{t('dashboard.of_active', { total: stats.total_devices })}</p>
                    {:else}
                        <div class="mt-1 h-8 w-16 animate-pulse rounded bg-muted"></div>
                    {/if}
                </div>
                <div class="rounded-lg bg-emerald-500/10 p-2.5 text-emerald-600 dark:text-emerald-400">
                    <Router class="size-5" />
                </div>
            </div>
        </div>

        <!-- Pending Bot Users -->
        <div class="rounded-xl border border-border bg-card p-5 shadow-sm">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-muted-foreground">{t('dashboard.pending_bot_users')}</p>
                    {#if stats}
                        <p class="mt-1 text-3xl font-bold tabular-nums">{stats.pending_bot_users}</p>
                        <p class="mt-0.5 text-xs text-muted-foreground">{t('dashboard.awaiting_approval')}</p>
                    {:else}
                        <div class="mt-1 h-8 w-16 animate-pulse rounded bg-muted"></div>
                    {/if}
                </div>
                <div class="rounded-lg bg-amber-500/10 p-2.5 text-amber-600 dark:text-amber-400">
                    <Bot class="size-5" />
                </div>
            </div>
        </div>

        <!-- Commands Today -->
        <div class="rounded-xl border border-border bg-card p-5 shadow-sm">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-muted-foreground">{t('dashboard.commands_today')}</p>
                    {#if stats}
                        <p class="mt-1 text-3xl font-bold tabular-nums">{stats.commands_today}</p>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {#if successRate !== null}{t('dashboard.success_rate', { rate: successRate })}{:else}{t('dashboard.no_commands_yet')}{/if}
                        </p>
                    {:else}
                        <div class="mt-1 h-8 w-16 animate-pulse rounded bg-muted"></div>
                    {/if}
                </div>
                <div class="rounded-lg bg-blue-500/10 p-2.5 text-blue-600 dark:text-blue-400">
                    <Terminal class="size-5" />
                </div>
            </div>
        </div>

        <!-- Offline ONUs -->
        <div class="rounded-xl border border-border bg-card p-5 shadow-sm">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-muted-foreground">{t('dashboard.offline_onus')}</p>
                    {#if stats}
                        <p class="mt-1 text-3xl font-bold tabular-nums">{stats.offline_onus}</p>
                        <p class="mt-0.5 text-xs text-muted-foreground">{t('dashboard.from_last_sync')}</p>
                    {:else}
                        <div class="mt-1 h-8 w-16 animate-pulse rounded bg-muted"></div>
                    {/if}
                </div>
                <div class="rounded-lg bg-purple-500/10 p-2.5 text-purple-600 dark:text-purple-400">
                    <Activity class="size-5" />
                </div>
            </div>
        </div>
    </div>

    <!-- Quick actions -->
    <div class="flex flex-wrap gap-3">
        {#if can?.devices?.viewAny}
            <Button asChild variant="outline" size="sm">
                {#snippet children(props)}
                    <Link {...props} href={toUrl(devicesIndex())}>
                        <Router class="mr-2 size-4" />
                        {t('dashboard.view_devices')}
                    </Link>
                {/snippet}
            </Button>
        {/if}
        {#if can?.telegramUsers?.viewAny}
            <Button asChild variant="outline" size="sm">
                {#snippet children(props)}
                    <Link {...props} href={toUrl(telegramUsersIndex())}>
                        <Bot class="mr-2 size-4" />
                        {t('dashboard.manage_bot_users')}
                        {#if stats && stats.pending_bot_users > 0}
                            <span class="ml-1.5 inline-flex size-5 items-center justify-center rounded-full bg-amber-500 text-xs text-white">
                                {stats.pending_bot_users}
                            </span>
                        {/if}
                    </Link>
                {/snippet}
            </Button>
        {/if}
        {#if can?.logs?.viewAny}
            <Button asChild variant="outline" size="sm">
                {#snippet children(props)}
                    <Link {...props} href={toUrl(auditLogsIndex())}>
                        <Terminal class="mr-2 size-4" />
                        {t('nav.audit_logs')}
                    </Link>
                {/snippet}
            </Button>
        {/if}
    </div>

    <!-- Recent activity -->
    <div class="rounded-xl border border-border bg-card shadow-sm">
        <div class="border-b border-border px-5 py-4">
            <h2 class="text-sm font-semibold">{t('dashboard.recent_commands')}</h2>
        </div>

        {#if recentLogs === undefined}
            <div class="divide-y divide-border">
                {#each Array(5) as _, i (i)}
                    <div class="flex items-center gap-4 px-5 py-3">
                        <div class="h-4 w-32 animate-pulse rounded bg-muted"></div>
                        <div class="h-4 w-20 animate-pulse rounded bg-muted"></div>
                        <div class="ml-auto h-4 w-16 animate-pulse rounded bg-muted"></div>
                    </div>
                {/each}
            </div>
        {:else if recentLogs.length === 0}
            <div class="flex flex-col items-center justify-center gap-2 py-12 text-center text-muted-foreground">
                <Terminal class="size-8 opacity-30" />
                <p class="text-sm">{t('dashboard.no_commands_executed')}</p>
            </div>
        {:else}
            <div class="divide-y divide-border overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-xs font-medium text-muted-foreground">
                            <th class="px-5 py-2 text-left">{t('common.device')}</th>
                            <th class="px-5 py-2 text-left">{t('common.action')}</th>
                            <th class="px-5 py-2 text-left">{t('common.status')}</th>
                            <th class="px-5 py-2 text-right">{t('common.duration')}</th>
                            <th class="px-5 py-2 text-right">{t('common.time')}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        {#each recentLogs as log (log.id)}
                            <tr class="hover:bg-muted/30 transition-colors">
                                <td class="px-5 py-2.5 font-medium">{log.device_name}</td>
                                <td class="px-5 py-2.5 font-mono text-xs text-muted-foreground">{log.action_key}</td>
                                <td class="px-5 py-2.5">
                                    <StatusBadge status={log.status} />
                                </td>
                                <td class="px-5 py-2.5 text-right tabular-nums text-muted-foreground">
                                    {formatDuration(log.duration_ms)}
                                </td>
                                <td class="whitespace-nowrap px-5 py-2.5 text-right text-muted-foreground">
                                    {formatDate(log.created_at)}
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    </div>
</div>
