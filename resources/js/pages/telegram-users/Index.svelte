<script module lang="ts">
    import { index as telegramUsersIndex } from '@/routes/telegram-users';

    export const layout = {
        breadcrumbs: [
            {
                title: 'nav.telegram_users',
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
    import { t } from '@/lib/i18n.svelte';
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

    const columns = $derived<ColumnDef[]>([
        { key: 'name', label: t('telegram_users.col.user') },
        { key: 'telegram_id', label: t('telegram_users.col.telegram_id') },
        { key: 'role', label: t('telegram_users.col.role') },
        { key: 'status', label: t('telegram_users.col.status') },
        { key: 'scope', label: t('telegram_users.col.scope') },
        { key: 'last_seen_at', label: t('telegram_users.col.last_seen') },
        { key: 'ops', label: '', class: 'text-right' },
    ]);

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
        const toastKeys = {
            approve: 'telegram_users.toast.approved',
            reject: 'telegram_users.toast.rejected',
            block: 'telegram_users.toast.blocked',
            unblock: 'telegram_users.toast.unblocked',
        } as const;

        router.post(
            toUrl(usersModerate(userId)),
            { action },
            {
                preserveScroll: true,
                onSuccess: () => notify.success(t(toastKeys[action])),
                onError: () =>
                    notify.error(t('telegram_users.toast.moderate_failed')),
            },
        );
    }
</script>

<AppHead title={t('telegram_users.title')} />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title={t('telegram_users.title')}
        description={t('telegram_users.description')}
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
        searchPlaceholder={t('telegram_users.search_placeholder')}
        emptyTitle={t('telegram_users.empty_title')}
        emptyDescription={t('telegram_users.empty_desc')}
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
                aria-label={t('telegram_users.filter.status')}
            >
                <option value="">{t('telegram_users.filter.all_statuses')}</option>
                {#each statuses as s (s.value)}
                    <option value={s.value}>{s.label}</option>
                {/each}
            </select>

            <select
                bind:value={roleFilter}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                aria-label={t('telegram_users.filter.role')}
            >
                <option value="">{t('telegram_users.filter.all_roles')}</option>
                {#each roles as r (r.value)}
                    <option value={r.value}>{r.label}</option>
                {/each}
            </select>
        {/snippet}

        {#snippet row(user)}
            <td class="px-4 py-3">
                <div class="font-medium">{user.name}</div>
                <div class="text-xs text-muted-foreground">
                    {user.username ? `@${user.username}` : t('telegram_users.no_username')}
                </div>
            </td>
            <td class="px-4 py-3 font-mono text-xs">{user.telegram_id}</td>
            <td class="px-4 py-3 capitalize">{user.role}</td>
            <td class="px-4 py-3">
                <StatusBadge status={user.status} />
            </td>
            <td class="px-4 py-3 text-xs text-muted-foreground">
                {t('telegram_users.scope_summary', {
                    devices: user.devices_count,
                    groups: user.device_groups_count,
                })}
            </td>
            <td class="px-4 py-3 text-xs text-muted-foreground">
                {user.last_seen_at
                    ? new Date(user.last_seen_at).toLocaleString()
                    : t('common.never')}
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
                                {t('telegram_users.approve')}
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onclick={() => moderate(user.id, 'reject')}
                            >
                                <X class="mr-1 size-3.5 text-destructive" />
                                {t('telegram_users.reject')}
                            </Button>
                        {:else if user.status === 'active'}
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onclick={() => moderate(user.id, 'block')}
                            >
                                <Ban class="mr-1 size-3.5 text-destructive" />
                                {t('telegram_users.block')}
                            </Button>
                        {:else}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onclick={() => moderate(user.id, 'unblock')}
                            >
                                <ShieldCheck class="mr-1 size-3.5" />
                                {t('telegram_users.unblock')}
                            </Button>
                        {/if}
                        <Button asChild variant="ghost" size="sm">
                            {#snippet children(props)}
                                <Link
                                    {...props}
                                    href={`${toUrl(usersIndex())}/${user.id}/edit`}
                                    aria-label={t('telegram_users.configure_aria', { name: user.name })}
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
