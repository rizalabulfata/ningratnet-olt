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
    import AppHead from '@/components/AppHead.svelte';
</script>

<AppHead title="Audit Logs" />

<div class="flex flex-1 flex-col gap-4 p-4">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Audit Logs</h1>
            <p class="text-sm text-muted-foreground">
                Inspect commands executed across devices by bot and panel users.
            </p>
        </div>
    </div>

    <div
        class="flex min-h-[320px] items-center justify-center rounded-xl border border-dashed border-border p-8 text-center"
    >
        <p class="text-sm text-muted-foreground">
            No command logs recorded yet.
        </p>
    </div>
</div>
