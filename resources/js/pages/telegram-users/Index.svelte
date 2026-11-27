<script module lang="ts">
    import { index as telegramUsersIndex } from '@/routes/telegram-users';

    export const layout = {
        breadcrumbs: [
            {
                title: 'Telegram Users',
                href: telegramUsersIndex(),
            },
        ],
    };
</script>

<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
</script>

<AppHead title="Telegram Users" />

<div class="flex flex-1 flex-col gap-4 p-4">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">
                Telegram Users
            </h1>
            <p class="text-sm text-muted-foreground">
                Approve bot users and manage their roles and device scopes.
            </p>
        </div>
    </div>

    <div
        class="flex min-h-[320px] items-center justify-center rounded-xl border border-dashed border-border p-8 text-center"
    >
        <p class="text-sm text-muted-foreground">
            No Telegram users registered yet.
        </p>
    </div>
</div>
