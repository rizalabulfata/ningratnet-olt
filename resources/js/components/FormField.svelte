<script lang="ts">
    import type { Snippet } from 'svelte';
    import InputError from '@/components/InputError.svelte';
    import { Label } from '@/components/ui/label';

    let {
        label,
        forId,
        error,
        hint,
        required = false,
        children,
    }: {
        label: string;
        forId?: string;
        error?: string;
        hint?: string;
        required?: boolean;
        children: Snippet;
    } = $props();
</script>

<div class="grid gap-1.5">
    <Label for={forId}>
        {label}
        {#if required}
            <span class="text-destructive" aria-hidden="true">*</span>
        {/if}
    </Label>
    {@render children()}
    {#if hint && !error}
        <p class="text-xs text-muted-foreground">{hint}</p>
    {/if}
    <InputError message={error} />
</div>
