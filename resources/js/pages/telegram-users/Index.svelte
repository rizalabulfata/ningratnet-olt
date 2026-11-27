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
    import { Link, page, router } from '@inertiajs/svelte';
    import Ban from '@lucide/svelte/icons/ban';
    import Check from '@lucide/svelte/icons/check';
    import Settings2 from '@lucide/svelte/icons/settings-2';
    import ShieldCheck from '@lucide/svelte/icons/shield-check';
    import X from '@lucide/svelte/icons/x';
    import AppHead from '@/components/AppHead.svelte';
    import DataTable from '@/components/DataTable.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import StatusBadge from '@/components/StatusBadge.svelte';
    import { Button } from '@/components/ui/button';
    import type { ColumnDef, PaginatedMeta } from '@/lib/table';
    import { buildTableQuery, hasActiveFilters } from '@/lib/table';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import {
        index as usersIndex,
        moderate as usersModerate,
    } from '@/routes/telegram-users';

    type TelegramUserRow = {
        id: number;
        telegram_id: number;
        username: string | null;
        name: string;
        status: string;
        role: string;
        last_seen_at: string | null;
        devices_count: number;
        device_groups_count: number;
    };

    let {
        users,
        statuses,
        roles,
        filters: queryFilters,
    }: {
        users: PaginatedMeta & { data: TelegramUserRow[] };
        statuses: Array<{ value: string; label: string }>;
        roles: Array<{ value: string; label: string }>;
        filters: { search: string; status: string; role: string };
    } = $props();

    const can = $derived(page.props.auth?.can);
    let search = $state('');
    let statusFilter = $state('');
    let roleFilter = $state('');
    let loading = $state(false);

    $effect(() => {
        search = queryFilters.search ?? '';
        statusFilter = queryFilters.status ?? '';
        roleFilter = queryFilters.role ?? '';
    });

    const columns: ColumnDef[] = [
        { key: 'name', label: 'User' },
        { key: 'telegram_id', label: 'Telegram ID' },
        { key: 'role', label: 'Role' },
        { key: 'status', label: 'Status' },
        { key: 'scope', label: 'Scope' },
        { key: 'last_seen_at', label: 'Last Seen' },
        { key: 'ops', label: '', class: 'text-right' },
    ];

    function navigate(next: { search?: string; page?: number }) {
        loading = true;
        router.get(
            toUrl(usersIndex()),
            buildTableQuery({
                search: next.search ?? search,
                page: next.page ?? 1,
                filters: { status: statusFilter, role: roleFilter },
            }),
            {
                preserveState: true,
                replace: true,
                onFinish: () => (loading = false),
            },
        );
    }

    function moderate(userId: number, action: 'approve' | 'reject' | 'block' | 'unblock') {
        router.post(
            toUrl(usersModerate(userId)),
            { action },
            {
                preserveScroll: true,
                onSuccess: () => notify.success(`User ${action}ed.`),
                onError: () => notify.error('Moderation action failed.'),
            },
        );
    }
</script>

<AppHead title="Telegram Users" />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title="Telegram Users"
        description="Approve bot users and manage their roles and device scopes."
    />

    <DataTable
        items={users.data}
        {columns}
        meta={{
            current_page: users.current_page,
            last_page: users.last_page,
            per_page: users.per_page,
            total: users.total,
        }}
        bind:search
        {loading}
        hasFilters={hasActiveFilters({
            search,
            filters: { status: statusFilter, role: roleFilter },
        })}
        searchPlaceholder="Search name, @username, or ID…"
        emptyTitle="No Telegram users found"
        emptyDescription="Users appear here automatically when they message the bot."
        onQueryChange={navigate}
        onResetFilters={() => {
            search = '';
            statusFilter = '';
            roleFilter = '';
            navigate({ search: '', page: 1 });
        }}
    >
        {#snippet filters()}
            <select
                bind:value={statusFilter}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                aria-label="Filter by status"
            >
                <option value="">All Statuses</option>
                {#each statuses as s (s.value)}
                    <option value={s.value}>{s.label}</option>
                {/each}
            </select>

            <select
                bind:value={roleFilter}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                aria-label="Filter by role"
            >
                <option value="">All Roles</option>
                {#each roles as r (r.value)}
                    <option value={r.value}>{r.label}</option>
                {/each}
            </select>
        {/snippet}

        {#snippet row(user)}
            <td class="px-4 py-3">
                <div class="font-medium">{user.name}</div>
                <div class="text-xs text-muted-foreground">
                    {user.username ? `@${user.username}` : 'No username'}
                </div>
            </td>
            <td class="px-4 py-3 font-mono text-xs">{user.telegram_id}</td>
            <td class="px-4 py-3 capitalize">{user.role}</td>
            <td class="px-4 py-3">
                <StatusBadge status={user.status} />
            </td>
            <td class="px-4 py-3 text-xs text-muted-foreground">
                {user.devices_count} device(s), {user.device_groups_count} group(s)
            </td>
            <td class="px-4 py-3 text-xs text-muted-foreground">
                {user.last_seen_at
                    ? new Date(user.last_seen_at).toLocaleString()
                    : 'Never'}
            </td>
            <td class="px-4 py-3 text-right">
                <div class="inline-flex items-center gap-1">
                    {#if can?.telegramUsers.moderate}
                        {#if user.status === 'pending'}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onclick={() => moderate(user.id, 'approve')}
                            >
                                <Check class="mr-1 size-3.5 text-emerald-600" />
                                Approve
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onclick={() => moderate(user.id, 'reject')}
                            >
                                <X class="mr-1 size-3.5 text-destructive" />
                                Reject
                            </Button>
                        {:else if user.status === 'active'}
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onclick={() => moderate(user.id, 'block')}
                            >
                                <Ban class="mr-1 size-3.5 text-destructive" />
                                Block
                            </Button>
                        {:else}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onclick={() => moderate(user.id, 'unblock')}
                            >
                                <ShieldCheck class="mr-1 size-3.5" />
                                Unblock
                            </Button>
                        {/if}
                        <Button asChild variant="ghost" size="sm">
                            {#snippet children(props)}
                                <Link
                                    {...props}
                                    href={`${toUrl(usersIndex())}/${user.id}/edit`}
                                    aria-label={`Configure ${user.name}`}
                                >
                                    <Settings2 class="size-4" />
                                </Link>
                            {/snippet}
                        </Button>
                    {/if}
                </div>
            </td>
        {/snippet}
    </DataTable>
</div>
