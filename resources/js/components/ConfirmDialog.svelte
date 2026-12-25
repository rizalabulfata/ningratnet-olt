<script lang="ts">
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogContent,
        DialogDescription,
        DialogFooter,
        DialogTitle,
    } from '@/components/ui/dialog';
    import { t } from '@/lib/i18n.svelte';

    let {
        open = $bindable(false),
        title,
        description,
        confirmLabel,
        cancelLabel,
        destructive = false,
        loading = false,
        onConfirm,
        onCancel,
    }: {
        open?: boolean;
        title: string;
        description: string;
        confirmLabel?: string;
        cancelLabel?: string;
        destructive?: boolean;
        loading?: boolean;
        onConfirm: () => void | Promise<void>;
        onCancel?: () => void;
    } = $props();
</script>

<Dialog bind:open>
    <DialogContent>
        <div class="flex flex-col gap-1.5">
            <DialogTitle>{title}</DialogTitle>
            <DialogDescription>{description}</DialogDescription>
        </div>
        <DialogFooter>
            <Button
                type="button"
                variant="outline"
                disabled={loading}
                onclick={() => {
                    open = false;
                    onCancel?.();
                }}
            >
                {cancelLabel ?? t('common.cancel')}
            </Button>
            <Button
                type="button"
                variant={destructive ? 'destructive' : 'default'}
                disabled={loading}
                onclick={() => onConfirm()}
            >
                {loading
                    ? t('common.processing')
                    : (confirmLabel ?? t('common.confirm'))}
            </Button>
        </DialogFooter>
    </DialogContent>
</Dialog>
