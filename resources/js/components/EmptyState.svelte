<script lang="ts">
    import Inbox from '@lucide/svelte/icons/inbox';
    import type { Component, Snippet } from 'svelte';

    let {
        title,
        description,
        icon: Icon = Inbox,
        action,
    }: {
        title: string;
        description?: string;
        icon?: Component<{ class?: string }>;
        action?: Snippet;
    } = $props();
</script>

<div
    class="flex min-h-[260px] flex-col items-center justify-center rounded-xl border border-dashed border-border bg-card/40 p-8 text-center"
    role="status"
>
    <div class="mb-3 rounded-full bg-muted p-3 text-muted-foreground">
        <Icon class="size-6" />
    </div>
    <h3 class="text-base font-medium">{title}</h3>
    {#if description}
        <p class="mt-1 max-w-md text-sm text-muted-foreground">{description}</p>
    {/if}
    {#if action}
        <div class="mt-4">
            {@render action()}
        </div>
    {/if}
</div>
