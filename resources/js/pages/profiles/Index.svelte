<script module lang="ts">
    import { index as profilesIndex } from '@/routes/command-profiles';

    export const layout = {
        breadcrumbs: [
            {
                title: 'Command Profiles',
                href: profilesIndex(),
            },
        ],
    };
</script>

<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
</script>

<AppHead title="Command Profiles" />

<div class="flex flex-1 flex-col gap-4 p-4">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">
                Command Profiles
            </h1>
            <p class="text-sm text-muted-foreground">
                Define vendor Telnet commands and output parsers.
            </p>
        </div>
    </div>

    <div
        class="flex min-h-[320px] items-center justify-center rounded-xl border border-dashed border-border p-8 text-center"
    >
        <p class="text-sm text-muted-foreground">
            No command profiles configured yet.
        </p>
    </div>
</div>
