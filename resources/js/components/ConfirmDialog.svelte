<script lang="ts">
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogContent,
        DialogDescription,
        DialogFooter,
        DialogTitle,
    } from '@/components/ui/dialog';

    let {
        open = $bindable(false),
        title,
        description,
        confirmLabel = 'Confirm',
        cancelLabel = 'Cancel',
        destructive = false,
        loading = false,
        onConfirm,
    }: {
        open?: boolean;
        title: string;
        description: string;
        confirmLabel?: string;
        cancelLabel?: string;
        destructive?: boolean;
        loading?: boolean;
        onConfirm: () => void | Promise<void>;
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
                onclick={() => (open = false)}
            >
                {cancelLabel}
            </Button>
            <Button
                type="button"
                variant={destructive ? 'destructive' : 'default'}
                disabled={loading}
                onclick={() => onConfirm()}
            >
                {loading ? 'Processing…' : confirmLabel}
            </Button>
        </DialogFooter>
    </DialogContent>
</Dialog>
