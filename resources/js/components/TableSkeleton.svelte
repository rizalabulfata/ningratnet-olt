<script lang="ts">
    import { Skeleton } from '@/components/ui/skeleton';

    let {
        rows = 5,
        columns = 4,
    }: {
        rows?: number;
        columns?: number;
    } = $props();
</script>

<div class="space-y-3 rounded-xl border border-border p-4" aria-busy="true" aria-label="Loading">
    {#each Array.from({ length: rows }) as _, rowIndex (rowIndex)}
        <div class="grid gap-4" style={`grid-template-columns: repeat(${columns}, minmax(0, 1fr));`}>
            {#each Array.from({ length: columns }) as __, colIndex (colIndex)}
                <Skeleton class="h-5 w-full" />
            {/each}
        </div>
    {/each}
</div>
