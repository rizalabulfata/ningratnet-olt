<script module lang="ts">
    import { index as profilesIndex } from '@/routes/command-profiles';

    export const layout = {
        breadcrumbs: [
            {
                title: 'Command Profiles',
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

    const columns: ColumnDef[] = [
        { key: 'name', label: 'Profile' },
        { key: 'vendor', label: 'Vendor' },
        { key: 'parent', label: 'Extends' },
        { key: 'actions', label: 'Actions' },
        { key: 'devices', label: 'Devices' },
        { key: 'ops', label: '', class: 'text-right' },
    ];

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
            onSuccess: () => notify.success('Profile cloned.'),
            onError: () => notify.error('Failed to clone profile.'),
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
                notify.success('Profile deleted.');
            },
            onError: () => notify.error('Failed to delete profile.'),
        });
    }
</script>

<AppHead title="Command Profiles" />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title="Command Profiles"
        description="Define vendor Telnet login flows, commands, and output parsers."
    >
        {#snippet actions()}
            {#if can?.profiles.create}
                <Button asChild size="sm">
                    {#snippet children(props)}
                        <Link {...props} href={toUrl(profilesCreate())}>
                            <Plus class="mr-1.5 size-4" />
                            New Profile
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
        searchPlaceholder="Search profiles or vendors…"
        emptyTitle="No command profiles"
        emptyDescription="Create a profile or run the starter profile seeders."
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
                            System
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
                            aria-label={`Clone ${profile.name}`}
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
                                    aria-label={`Edit ${profile.name}`}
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
                            aria-label={`Delete ${profile.name}`}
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
    title={`Delete ${deleteTarget?.name ?? 'profile'}?`}
    description="Devices using this profile will have their profile unset."
    confirmLabel="Delete"
    destructive
    onConfirm={executeDelete}
/>
