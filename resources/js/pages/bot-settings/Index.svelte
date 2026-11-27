<script module lang="ts">
    import { index as botSettingsIndex } from '@/routes/bot-settings';

    export const layout = {
        breadcrumbs: [
            {
                title: 'Bot Settings',
                href: botSettingsIndex(),
            },
        ],
    };
</script>

<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
</script>

<AppHead title="Bot Settings" />

<div class="flex flex-1 flex-col gap-4 p-4">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Bot Settings</h1>
            <p class="text-sm text-muted-foreground">
                Configure Telegram bot token, webhook, rate limits, and command rules.
            </p>
        </div>
    </div>

    <div
        class="flex min-h-[320px] items-center justify-center rounded-xl border border-dashed border-border p-8 text-center"
    >
        <p class="text-sm text-muted-foreground">
            Bot settings are not configured yet.
        </p>
    </div>
</div>
