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
    import AppHead from '@/components/AppHead.svelte';
</script>

<AppHead title="Devices" />

<div class="flex flex-1 flex-col gap-4 p-4">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Devices</h1>
            <p class="text-sm text-muted-foreground">
                Manage OLTs and switches connected to the Telegram bot.
            </p>
        </div>
    </div>

    <div
        class="flex min-h-[320px] items-center justify-center rounded-xl border border-dashed border-border p-8 text-center"
    >
        <p class="text-sm text-muted-foreground">
            No devices configured yet.
        </p>
    </div>
</div>
