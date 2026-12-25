<script module lang="ts">
    import { edit as editSyncSchedule } from '@/routes/sync-schedule';

    export const layout = {
        breadcrumbs: [
            {
                title: 'Sync schedule',
                href: editSyncSchedule(),
            },
        ],
    };
</script>

<script lang="ts">
    import { Form, page } from '@inertiajs/svelte';
    import Clock from '@lucide/svelte/icons/clock';
    import Info from '@lucide/svelte/icons/info';
    import ShieldExclamationPoint from '@lucide/svelte/icons/shield-exclamation-point';
    import TriangleExclamationPoint from '@lucide/svelte/icons/triangle-exclamation-point';
    import SyncScheduleController from '@/actions/App/Http/Controllers/Settings/SyncScheduleController';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
    import { Badge } from '@/components/ui/badge';
    import { Button } from '@/components/ui/button';

    type ScheduleOption = {
        value: string;
        label: string;
        cron: string | null;
        impact: 'none' | 'high' | 'balanced' | 'moderate' | 'low' | 'minimal';
        description: string;
        recommended: boolean;
    };

    type SyncMetrics = {
        activeOltCount: number;
        avgSyncDurationMs: number | null;
        maxSyncDurationMs: number | null;
        totalEstimatedCycleMs: number | null;
        lastSyncedAt: string | null;
        inventoryStaleMinutes: number;
    };

    let {
        interval,
        defaultInterval,
        cronExpression,
        overlapLockMinutes,
        jobTimeoutSeconds,
        queueName,
        options,
        metrics,
    }: {
        interval: string;
        defaultInterval: string;
        cronExpression: string | null;
        overlapLockMinutes: number;
        jobTimeoutSeconds: number;
        queueName: string;
        options: ScheduleOption[];
        metrics: SyncMetrics;
    } = $props();

    let draftInterval = $state<string | null>(null);

    const selectedInterval = $derived(draftInterval ?? interval);

    const canUpdate = $derived(
        Boolean(page.props.auth.can?.settings.update),
    );

    const selectedMinutes = $derived(
        selectedInterval === 'disabled' ? null : Number(selectedInterval),
    );

    const exceedsStaleThreshold = $derived(
        selectedMinutes !== null &&
            selectedMinutes >= metrics.inventoryStaleMinutes,
    );

    const cycleExceedsHighFrequencyBudget = $derived(
        selectedInterval === '5' &&
            metrics.totalEstimatedCycleMs !== null &&
            metrics.totalEstimatedCycleMs > 60_000,
    );

    function formatDuration(ms: number | null): string {
        if (ms === null) {
            return 'No data yet';
        }

        if (ms < 1000) {
            return `${ms} ms`;
        }

        const seconds = ms / 1000;

        if (seconds < 60) {
            return `${seconds.toFixed(1)}s`;
        }

        const mins = Math.floor(seconds / 60);
        const rem = Math.round(seconds % 60);

        return `${mins}m ${rem}s`;
    }

    function impactLabel(impact: ScheduleOption['impact']): string {
        switch (impact) {
            case 'none':
                return 'Manual only';
            case 'high':
                return 'High load';
            case 'balanced':
                return 'Balanced';
            case 'moderate':
                return 'Moderate';
            case 'low':
                return 'Low load';
            case 'minimal':
                return 'Minimal load';
        }
    }

    function impactVariant(
        impact: ScheduleOption['impact'],
    ): 'default' | 'secondary' | 'destructive' | 'outline' {
        switch (impact) {
            case 'high':
                return 'destructive';
            case 'balanced':
                return 'default';
            case 'none':
                return 'outline';
            default:
                return 'secondary';
        }
    }
</script>

<AppHead title="Sync schedule" />

<h1 class="sr-only">ONU inventory sync schedule</h1>

<div class="flex flex-col space-y-6">
    <Heading
        variant="small"
        title="ONU inventory sync schedule"
        description="Configure how often the scheduler dispatches SyncOnuInventoryJob across active OLT devices"
    />

    <div class="grid gap-3 rounded-lg border bg-muted/30 p-4 sm:grid-cols-3">
        <div>
            <p class="text-xs font-medium text-muted-foreground">Active OLTs</p>
            <p class="mt-1 text-lg font-semibold tabular-nums">
                {metrics.activeOltCount}
            </p>
        </div>
        <div>
            <p class="text-xs font-medium text-muted-foreground">
                Est. full sync cycle
            </p>
            <p class="mt-1 text-lg font-semibold tabular-nums">
                {formatDuration(metrics.totalEstimatedCycleMs)}
            </p>
        </div>
        <div>
            <p class="text-xs font-medium text-muted-foreground">
                Current cron
            </p>
            <p class="mt-1 font-mono text-sm font-medium">
                {cronExpression ?? 'disabled'}
            </p>
        </div>
    </div>

    <Alert>
        <Info class="size-4" />
        <AlertTitle>Performance & OLT protection</AlertTitle>
        <AlertDescription>
            <p>
                <code>SyncOnuInventoryJob</code> runs sequentially across all
                active OLTs on the <code>{queueName}</code> queue (timeout
                {jobTimeoutSeconds}s) with
                <code>withoutOverlapping({overlapLockMinutes})</code> so slow
                Telnet/Web syncs never pile up.
            </p>
            <p class="mt-1.5">
                Intervals shorter than 5 minutes are disallowed to avoid
                exhausting OLT VTY/Telnet sessions, increasing device CPU load,
                or delaying interactive Telegram queries. Changes take effect on
                the next scheduler tick.
            </p>
        </AlertDescription>
    </Alert>

    {#if !canUpdate}
        <Alert>
            <ShieldExclamationPoint class="size-4" />
            <AlertTitle>Read-only access</AlertTitle>
            <AlertDescription>
                You can inspect the current sync schedule, but you need the
                <code>settings.update</code> permission to change it.
            </AlertDescription>
        </Alert>
    {/if}

    <Form
        {...SyncScheduleController.update.form()}
        class="space-y-6"
        options={{
            preserveScroll: true,
            onSuccess: () => {
                draftInterval = null;
            },
        }}
    >
        {#snippet children({ errors, processing })}
            <fieldset class="space-y-3" disabled={!canUpdate || processing}>
                <legend class="text-sm font-medium">
                    Sync frequency preset
                </legend>

                <div class="grid gap-2.5">
                    {#each options as option (option.value)}
                        <label
                            class="flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 transition-colors {selectedInterval ===
                            option.value
                                ? 'border-primary bg-primary/5'
                                : 'border-border hover:bg-muted/40'} {!canUpdate
                                ? 'cursor-not-allowed opacity-70'
                                : ''}"
                        >
                            <input
                                type="radio"
                                name="interval"
                                value={option.value}
                                checked={selectedInterval === option.value}
                                onchange={() => (draftInterval = option.value)}
                                class="mt-1 size-4 accent-primary"
                            />
                            <div class="min-w-0 flex-1 space-y-1">
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-medium">
                                            {option.label}
                                        </span>
                                        {#if option.value === defaultInterval}
                                            <Badge variant="outline">
                                                Default
                                            </Badge>
                                        {/if}
                                    </div>
                                    <div class="flex items-center gap-2">
                                        {#if option.cron}
                                            <code
                                                class="rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground"
                                            >
                                                {option.cron}
                                            </code>
                                        {/if}
                                        <Badge
                                            variant={impactVariant(
                                                option.impact,
                                            )}
                                        >
                                            {impactLabel(option.impact)}
                                        </Badge>
                                    </div>
                                </div>
                                <p class="text-xs text-muted-foreground">
                                    {option.description}
                                </p>
                            </div>
                        </label>
                    {/each}
                </div>

                <InputError message={errors.interval} />
            </fieldset>

            {#if selectedInterval === '5'}
                <Alert variant="destructive">
                    <TriangleExclamationPoint class="size-4" />
                    <AlertTitle>High OLT & queue load warning</AlertTitle>
                    <AlertDescription>
                        Polling every 5 minutes doubles Telnet/Web session churn
                        compared to the default 10-minute schedule.
                        {#if cycleExceedsHighFrequencyBudget}
                            Your current estimated full cycle ({formatDuration(
                                metrics.totalEstimatedCycleMs,
                            )}) is already over 60 seconds, which increases the
                            risk of queue contention on
                            <code>{queueName}</code>.
                        {/if}
                    </AlertDescription>
                </Alert>
            {/if}

            {#if exceedsStaleThreshold}
                <Alert>
                    <Clock class="size-4" />
                    <AlertTitle>Exceeds Bot stale threshold</AlertTitle>
                    <AlertDescription>
                        The selected interval ({selectedMinutes} minutes) is
                        greater than or equal to the Bot Settings inventory
                        stale threshold ({metrics.inventoryStaleMinutes}
                        minutes). Telegram lookups may mark cached ONU data as
                        stale between runs.
                    </AlertDescription>
                </Alert>
            {/if}

            {#if selectedInterval === 'disabled'}
                <Alert>
                    <Info class="size-4" />
                    <AlertTitle>Automatic sync disabled</AlertTitle>
                    <AlertDescription>
                        <code>SyncOnuInventoryJob</code> will not be scheduled
                        automatically. Operators must run manual syncs from the
                        ONU Inventory page to refresh cached ONU data.
                    </AlertDescription>
                </Alert>
            {/if}

            {#if canUpdate}
                <div class="flex items-center gap-4">
                    <Button
                        type="submit"
                        disabled={processing}
                        data-test="update-sync-schedule-button"
                    >
                        Save schedule
                    </Button>
                </div>
            {/if}
        {/snippet}
    </Form>
</div>
