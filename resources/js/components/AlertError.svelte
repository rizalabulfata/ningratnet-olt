<script lang="ts">
    import CircleAlert from '@lucide/svelte/icons/circle-alert';
    import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
    import { t } from '@/lib/i18n.svelte';

    let {
        errors = [],
        title,
    }: {
        errors: string[];
        title?: string;
    } = $props();

    const uniqueErrors = $derived([...new Set(errors)]);
</script>

<Alert variant="destructive">
    <CircleAlert class="size-4" />
    <AlertTitle>{title ?? t('common.something_went_wrong')}</AlertTitle>
    <AlertDescription>
        <ul class="list-inside list-disc text-sm">
            {#each uniqueErrors as error (error)}
                <li>{error}</li>
            {/each}
        </ul>
    </AlertDescription>
</Alert>
