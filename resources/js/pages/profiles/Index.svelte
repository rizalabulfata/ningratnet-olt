<script module lang="ts">
    import { index as profilesIndex } from '@/routes/command-profiles';

    export const layout = {
        breadcrumbs: [
            {
                title: 'nav.command_profiles',
                href: profilesIndex(),
            },
        ],
    };
</script>

<script lang="ts">
    import { Link, page, router } from '@inertiajs/svelte';
    import Copy from '@lucide/svelte/icons/copy';
    import Lock from '@lucide/svelte/icons/lock';
    import Pencil from '@lucide/svelte/icons/pencil';
    import Plus from '@lucide/svelte/icons/plus';
    import Trash2 from '@lucide/svelte/icons/trash-2';
    import AppHead from '@/components/AppHead.svelte';
    import ConfirmDialog from '@/components/ConfirmDialog.svelte';
    import DataTable from '@/components/DataTable.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import { Badge } from '@/components/ui/badge';
    import { Button } from '@/components/ui/button';
    import { t } from '@/lib/i18n.svelte';
    import type { ColumnDef, PaginatedMeta } from '@/lib/table';
    import { buildTableQuery, hasActiveFilters } from '@/lib/table';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import {
        clone as profilesClone,
        create as profilesCreate,
        destroy as profilesDestroy,
        edit as profilesEdit,
        index as profilesRoute,
    } from '@/routes/command-profiles';

    type ProfileRow = {
        id: number;
        name: string;
        vendor: string | null;
        description: string | null;
        is_system: boolean;
        parent: { id: number; name: string } | null;
        actions_count: number;
        devices_count: number;
    };

    let {
        profiles,
        filters,
    }: {
        profiles: PaginatedMeta & { data: ProfileRow[] };
        filters: { search: string };
    } = $props();

    const can = $derived(page.props.auth?.can);
    let search = $state('');
    let loading = $state(false);
    let deleteTarget = $state<ProfileRow | null>(null);
    let deleteOpen = $state(false);

    $effect(() => {
        search = filters.search ?? '';
    });

    const columns = $derived<ColumnDef[]>([
        { key: 'name', label: t('profiles.col.profile') },
        { key: 'vendor', label: t('profiles.col.vendor') },
        { key: 'parent', label: t('profiles.col.extends') },
        { key: 'actions', label: t('profiles.col.actions') },
        { key: 'devices', label: t('profiles.col.devices') },
        { key: 'ops', label: '', class: 'text-right' },
    ]);

    function navigate(next: { search?: string; page?: number }) {
        loading = true;
        router.get(
            toUrl(profilesRoute()),
            buildTableQuery({
                search: next.search ?? search,
                page: next.page ?? 1,
            }),
            {
                preserveState: true,
                replace: true,
                onFinish: () => (loading = false),
            },
        );
    }

    function cloneProfile(id: number) {
        router.post(toUrl(profilesClone(id)), {}, {
            onSuccess: () => notify.success(t('profiles.toast.cloned')),
            onError: () => notify.error(t('profiles.toast.clone_failed')),
        });
    }

    function confirmDelete(profile: ProfileRow) {
        deleteTarget = profile;
        deleteOpen = true;
    }

    function executeDelete() {
        if (!deleteTarget) {
            return;
        }
        router.delete(toUrl(profilesDestroy(deleteTarget.id)), {
            onSuccess: () => {
                deleteOpen = false;
                deleteTarget = null;
                notify.success(t('profiles.toast.deleted'));
            },
            onError: () => notify.error(t('profiles.toast.delete_failed')),
        });
    }
</script>

<AppHead title={t('profiles.title')} />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title={t('profiles.title')}
        description={t('profiles.description')}
    >
        {#snippet actions()}
            {#if can?.profiles.create}
                <Button asChild size="sm">
                    {#snippet children(props)}
                        <Link {...props} href={toUrl(profilesCreate())}>
                            <Plus class="mr-1.5 size-4" />
                            {t('profiles.new_profile')}
                        </Link>
                    {/snippet}
                </Button>
            {/if}
        {/snippet}
    </PageHeader>

    <DataTable
        items={profiles.data}
        {columns}
        meta={{
            current_page: profiles.current_page,
            last_page: profiles.last_page,
            per_page: profiles.per_page,
            total: profiles.total,
        }}
        bind:search
        {loading}
        hasFilters={hasActiveFilters({ search })}
        searchPlaceholder={t('profiles.search_placeholder')}
        emptyTitle={t('profiles.empty_title')}
        emptyDescription={t('profiles.empty_desc')}
        onQueryChange={navigate}
        onResetFilters={() => {
            search = '';
            navigate({ search: '', page: 1 });
        }}
    >
        {#snippet row(profile)}
            <td class="px-4 py-3">
                <div class="flex items-center gap-2 font-medium">
                    <span>{profile.name}</span>
                    {#if profile.is_system}
                        <Badge variant="secondary" class="gap-1 text-[11px]">
                            <Lock class="size-3" />
                            {t('common.system')}
                        </Badge>
                    {/if}
                </div>
                {#if profile.description}
                    <p class="mt-0.5 line-clamp-1 text-xs text-muted-foreground">
                        {profile.description}
                    </p>
                {/if}
            </td>
            <td class="px-4 py-3">{profile.vendor ?? '—'}</td>
            <td class="px-4 py-3 text-muted-foreground">
                {profile.parent?.name ?? '—'}
            </td>
            <td class="px-4 py-3">{profile.actions_count}</td>
            <td class="px-4 py-3">{profile.devices_count}</td>
            <td class="px-4 py-3 text-right">
                <div class="inline-flex items-center gap-1">
                    {#if can?.profiles.create}
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onclick={() => cloneProfile(profile.id)}
                            aria-label={t('profiles.clone_aria', { name: profile.name })}
                        >
                            <Copy class="size-4" />
                        </Button>
                    {/if}
                    {#if can?.profiles.update && !profile.is_system}
                        <Button asChild variant="ghost" size="sm">
                            {#snippet children(props)}
                                <Link
                                    {...props}
                                    href={toUrl(profilesEdit(profile.id))}
                                    aria-label={t('profiles.edit_aria', { name: profile.name })}
                                >
                                    <Pencil class="size-4" />
                                </Link>
                            {/snippet}
                        </Button>
                    {/if}
                    {#if can?.profiles.delete && !profile.is_system}
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onclick={() => confirmDelete(profile)}
                            aria-label={t('profiles.delete_aria', { name: profile.name })}
                        >
                            <Trash2 class="size-4 text-destructive" />
                        </Button>
                    {/if}
                </div>
            </td>
        {/snippet}
    </DataTable>
</div>

<ConfirmDialog
    bind:open={deleteOpen}
    title={t('profiles.delete_title', {
        name: deleteTarget?.name ?? t('profiles.delete_fallback'),
    })}
    description={t('profiles.delete_desc')}
    confirmLabel={t('common.delete')}
    destructive
    onConfirm={executeDelete}
/>
