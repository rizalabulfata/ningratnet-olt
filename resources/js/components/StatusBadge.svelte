<script lang="ts">
    import { Badge } from '@/components/ui/badge';
    import { t } from '@/lib/i18n.svelte';
    import { cn } from '@/lib/utils';

    let {
        status,
        label,
        class: className = '',
    }: {
        status: string;
        label?: string;
        class?: string;
    } = $props();

    const normalized = $derived(status.toLowerCase());

    const badgeClasses = $derived.by(() => {
        if (['online', 'active', 'success', 'up'].includes(normalized)) {
            return 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400';
        }
        if (['offline', 'blocked', 'failed', 'down', 'critical'].includes(normalized)) {
            return 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400';
        }
        if (['pending', 'warning', 'partial', 'cached'].includes(normalized)) {
            return 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-400';
        }
        return 'border-border bg-muted text-muted-foreground';
    });

    const displayLabel = $derived.by(() => {
        if (label) {
            return label;
        }
        const key = `status.${normalized}`;
        const translated = t(key);
        if (translated !== key) {
            return translated;
        }
        return status
            .replaceAll('_', ' ')
            .replace(/\b\w/g, (c) => c.toUpperCase());
    });
</script>

<Badge variant="outline" class={cn('font-medium', badgeClasses, className)}>
    {displayLabel}
</Badge>
