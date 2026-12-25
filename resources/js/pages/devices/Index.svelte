<script module lang="ts">
    import { index as devicesIndex } from '@/routes/devices';

    export const layout = {
        breadcrumbs: [
            {
                title: 'nav.devices',
                href: devicesIndex(),
            },
        ],
    };
</script>

<script lang="ts">
    import { Link, page, router } from '@inertiajs/svelte';
    import FolderPlus from '@lucide/svelte/icons/folder-plus';
    import Plus from '@lucide/svelte/icons/plus';
    import Trash2 from '@lucide/svelte/icons/trash-2';
    import Upload from '@lucide/svelte/icons/upload';
    import AppHead from '@/components/AppHead.svelte';
    import DataTable from '@/components/DataTable.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import StatusBadge from '@/components/StatusBadge.svelte';
    import { Button } from '@/components/ui/button';
    import { Checkbox } from '@/components/ui/checkbox';
    import {
        Dialog,
        DialogContent,
        DialogDescription,
        DialogTitle,
    } from '@/components/ui/dialog';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { t } from '@/lib/i18n.svelte';
    import type { ColumnDef, PaginatedMeta, SortDirection } from '@/lib/table';
    import { buildTableQuery, hasActiveFilters } from '@/lib/table';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import {
        destroy as deviceGroupsDestroy,
        store as deviceGroupsStore,
    } from '@/routes/device-groups';
    import {
        bulkStatus as devicesBulkStatus,
        index as devicesRoute,
    } from '@/routes/devices';
    import {
        commit as devicesImportCommit,
        preview as devicesImportPreview,
    } from '@/routes/devices/import';

    type DeviceRow = {
        id: number;
        name: string;
        host: string;
        port: number;
        type: string;
        vendor: string | null;
        model: string | null;
        status: string;
        is_active: boolean;
        last_seen_at: string | null;
        group: { id: number; name: string } | null;
        command_profile: { id: number; name: string } | null;
    };

    type PaginatedDevices = PaginatedMeta & {
        data: DeviceRow[];
    };

    let {
        devices,
        groups,
        vendors,
        statuses,
        types,
        filters: queryFilters,
    }: {
        devices: PaginatedDevices;
        groups: Array<{ id: number; name: string }>;
        vendors: string[];
        statuses: Array<{ value: string; label: string }>;
        types: Array<{ value: string; label: string }>;
        filters: {
            search: string;
            status: string;
            vendor: string;
            group_id: string;
            type: string;
            sort: string;
            direction: SortDirection;
        };
    } = $props();

    const can = $derived(page.props.auth?.can);

    let search = $state('');
    let statusFilter = $state('');
    let vendorFilter = $state('');
    let groupFilter = $state('');
    let typeFilter = $state('');
    let loading = $state(false);
    let selectedIds = $state<number[]>([]);
    let groupsOpen = $state(false);
    let newGroupName = $state('');
    let importOpen = $state(false);
    let csvText = $state(
        'name,host,port,type,vendor,username,password,group,max_sessions\n',
    );
    let previewLoading = $state(false);
    let previewData = $state<{
        rows: Array<{
            row: number;
            name: string;
            host: string;
            port: number;
            valid: boolean;
            errors: string[];
        }>;
        errors: Array<{ row: number; errors: string[] }>;
        valid_count: number;
    } | null>(null);

    $effect(() => {
        search = queryFilters.search ?? '';
        statusFilter = queryFilters.status ?? '';
        vendorFilter = queryFilters.vendor ?? '';
        groupFilter = queryFilters.group_id ?? '';
        typeFilter = queryFilters.type ?? '';
    });

    const columns = $derived<ColumnDef[]>([
        { key: 'select', label: '' },
        { key: 'name', label: t('devices.col.device'), sortable: true },
        { key: 'host', label: t('devices.col.host'), sortable: true },
        { key: 'type', label: t('devices.col.type'), sortable: true },
        { key: 'vendor', label: t('devices.col.vendor'), sortable: true },
        { key: 'group', label: t('devices.col.group') },
        { key: 'status', label: t('devices.col.status'), sortable: true },
        { key: 'last_seen_at', label: t('devices.col.last_seen'), sortable: true },
    ]);

    function navigate(next: {
        search?: string;
        sort?: string;
        direction?: SortDirection;
        page?: number;
    }) {
        const query = buildTableQuery({
            search: next.search ?? search,
            sort: next.sort ?? queryFilters.sort,
            direction: next.direction ?? queryFilters.direction,
            page: next.page ?? 1,
            filters: {
                status: statusFilter,
                vendor: vendorFilter,
                group_id: groupFilter,
                type: typeFilter,
            },
        });

        loading = true;
        router.get(toUrl(devicesRoute()), query, {
            preserveState: true,
            replace: true,
            onFinish: () => {
                loading = false;
            },
            onError: () => {
                notify.error(t('devices.toast.load_failed'));
            },
        });
    }

    function resetFilters() {
        search = '';
        statusFilter = '';
        vendorFilter = '';
        groupFilter = '';
        typeFilter = '';
        navigate({ search: '', page: 1 });
    }

    function toggleSelect(id: number, checked: boolean) {
        if (checked) {
            selectedIds = [...new Set([...selectedIds, id])];
        } else {
            selectedIds = selectedIds.filter((item) => item !== id);
        }
    }

    function submitBulkStatus(isActive: boolean) {
        if (selectedIds.length === 0) {
            return;
        }

        router.post(
            toUrl(devicesBulkStatus()),
            { ids: selectedIds, is_active: isActive },
            {
                preserveScroll: true,
                onSuccess: () => {
                    selectedIds = [];
                    notify.success(
                        isActive
                            ? t('devices.toast.activated')
                            : t('devices.toast.deactivated'),
                    );
                },
                onError: () => {
                    notify.error(t('devices.toast.status_failed'));
                },
            },
        );
    }

    function createGroup(e: SubmitEvent) {
        e.preventDefault();
        if (newGroupName.trim() === '') {
            return;
        }
        router.post(
            toUrl(deviceGroupsStore()),
            { name: newGroupName.trim() },
            {
                preserveScroll: true,
                onSuccess: () => {
                    newGroupName = '';
                    notify.success(t('devices.toast.group_created'));
                },
                onError: () => notify.error(t('devices.toast.group_failed')),
            },
        );
    }

    function deleteGroup(id: number) {
        router.delete(toUrl(deviceGroupsDestroy(id)), {
            preserveScroll: true,
            onSuccess: () => notify.success(t('devices.toast.group_deleted')),
        });
    }

    async function previewCsv() {
        previewLoading = true;
        try {
            const csrf =
                document
                    .querySelector('meta[name="csrf-token"]')
                    ?.getAttribute('content') ?? '';
            const res = await fetch(toUrl(devicesImportPreview()), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ csv: csvText }),
            });
            if (res.ok) {
                previewData = await res.json();
            } else {
                notify.error(t('devices.toast.csv_preview_failed'));
            }
        } finally {
            previewLoading = false;
        }
    }

    function commitCsv() {
        router.post(
            toUrl(devicesImportCommit()),
            { csv: csvText },
            {
                preserveScroll: true,
                onSuccess: () => {
                    importOpen = false;
                    previewData = null;
                    notify.success(t('devices.toast.imported'));
                },
                onError: () => notify.error(t('devices.toast.csv_fix_errors')),
            },
        );
    }

    const activeFilters = $derived(
        hasActiveFilters({
            search,
            filters: {
                status: statusFilter,
                vendor: vendorFilter,
                group_id: groupFilter,
                type: typeFilter,
            },
        }),
    );
</script>

<AppHead title={t('devices.title')} />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title={t('devices.title')}
        description={t('devices.description')}
    >
        {#snippet actions()}
            {#if can?.devices.update && selectedIds.length > 0}
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onclick={() => submitBulkStatus(true)}
                >
                    {t('devices.activate', { count: selectedIds.length })}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onclick={() => submitBulkStatus(false)}
                >
                    {t('devices.deactivate', { count: selectedIds.length })}
                </Button>
            {/if}
            {#if can?.devices.create}
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onclick={() => (groupsOpen = true)}
                >
                    <FolderPlus class="mr-1.5 size-4" />
                    {t('devices.groups')}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onclick={() => (importOpen = true)}
                >
                    <Upload class="mr-1.5 size-4" />
                    {t('devices.import_csv')}
                </Button>
                <Button asChild size="sm">
                    {#snippet children(props)}
                        <Link {...props} href={`${toUrl(devicesRoute())}/create`}>
                            <Plus class="mr-1.5 size-4" />
                            {t('devices.add_device')}
                        </Link>
                    {/snippet}
                </Button>
            {/if}
        {/snippet}
    </PageHeader>

    <DataTable
        items={devices.data}
        {columns}
        meta={{
            current_page: devices.current_page,
            last_page: devices.last_page,
            per_page: devices.per_page,
            total: devices.total,
        }}
        bind:search
        sort={queryFilters.sort}
        direction={queryFilters.direction}
        {loading}
        hasFilters={activeFilters}
        searchPlaceholder={t('devices.search_placeholder')}
        emptyTitle={t('devices.empty_title')}
        emptyDescription={t('devices.empty_desc')}
        onQueryChange={navigate}
        onResetFilters={resetFilters}
    >
        {#snippet filters()}
            <select
                bind:value={statusFilter}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                aria-label={t('devices.filter.status')}
            >
                <option value="">{t('devices.filter.all_statuses')}</option>
                {#each statuses as s (s.value)}
                    <option value={s.value}>{s.label}</option>
                {/each}
            </select>

            <select
                bind:value={typeFilter}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                aria-label={t('devices.filter.type')}
            >
                <option value="">{t('devices.filter.all_types')}</option>
                {#each types as typ (typ.value)}
                    <option value={typ.value}>{typ.label}</option>
                {/each}
            </select>

            <select
                bind:value={vendorFilter}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                aria-label={t('devices.filter.vendor')}
            >
                <option value="">{t('devices.filter.all_vendors')}</option>
                {#each vendors as v (v)}
                    <option value={v}>{v}</option>
                {/each}
            </select>

            <select
                bind:value={groupFilter}
                onchange={() => navigate({ page: 1 })}
                class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                aria-label={t('devices.filter.group')}
            >
                <option value="">{t('devices.filter.all_groups')}</option>
                {#each groups as g (g.id)}
                    <option value={String(g.id)}>{g.name}</option>
                {/each}
            </select>
        {/snippet}

        {#snippet row(device)}
            <td class="px-4 py-3">
                {#if can?.devices.update}
                    <Checkbox
                        checked={selectedIds.includes(device.id)}
                        onCheckedChange={(checked) =>
                            toggleSelect(device.id, Boolean(checked))}
                        aria-label={t('devices.select_device', { name: device.name })}
                    />
                {/if}
            </td>
            <td class="px-4 py-3 font-medium">
                <Link
                    href={`${toUrl(devicesRoute())}/${device.id}`}
                    class="hover:underline"
                >
                    {device.name}
                </Link>
                {#if !device.is_active}
                    <span class="ml-1.5 text-xs text-muted-foreground">{t('devices.inactive_badge')}</span>
                {/if}
            </td>
            <td class="px-4 py-3 font-mono text-xs text-muted-foreground">
                {device.host}:{device.port}
            </td>
            <td class="px-4 py-3 uppercase text-xs">{device.type}</td>
            <td class="px-4 py-3">{device.vendor ?? '—'}</td>
            <td class="px-4 py-3">{device.group?.name ?? '—'}</td>
            <td class="px-4 py-3">
                <StatusBadge status={device.status} />
            </td>
            <td class="px-4 py-3 text-xs text-muted-foreground">
                {device.last_seen_at
                    ? new Date(device.last_seen_at).toLocaleString()
                    : t('common.never')}
            </td>
        {/snippet}
    </DataTable>
</div>

<Dialog bind:open={groupsOpen}>
    <DialogContent class="sm:max-w-md">
        <div class="flex flex-col gap-1.5">
            <DialogTitle>{t('devices.groups_modal.title')}</DialogTitle>
            <DialogDescription>
                {t('devices.groups_modal.desc')}
            </DialogDescription>
        </div>

        <form onsubmit={createGroup} class="mt-2 flex gap-2">
            <Input
                bind:value={newGroupName}
                placeholder={t('devices.groups_modal.placeholder')}
                aria-label={t('devices.groups_modal.placeholder')}
            />
            <Button type="submit" size="sm">{t('common.add')}</Button>
        </form>

        <div class="mt-3 max-h-60 divide-y divide-border overflow-y-auto">
            {#if groups.length === 0}
                <p class="py-4 text-center text-sm text-muted-foreground">
                    {t('devices.groups_modal.empty')}
                </p>
            {:else}
                {#each groups as g (g.id)}
                    <div class="flex items-center justify-between py-2 text-sm">
                        <span>{g.name}</span>
                        {#if can?.devices.delete}
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onclick={() => deleteGroup(g.id)}
                                aria-label={t('devices.groups_modal.delete_aria', { name: g.name })}
                            >
                                <Trash2 class="size-4 text-destructive" />
                            </Button>
                        {/if}
                    </div>
                {/each}
            {/if}
        </div>
    </DialogContent>
</Dialog>

<Dialog bind:open={importOpen}>
    <DialogContent class="sm:max-w-2xl">
        <div class="flex flex-col gap-1.5">
            <DialogTitle>{t('devices.import_modal.title')}</DialogTitle>
            <DialogDescription>
                {t('devices.import_modal.desc')}
            </DialogDescription>
        </div>

        <div class="grid gap-3">
            <Label for="csv-import-input">{t('devices.import_modal.label')}</Label>
            <textarea
                id="csv-import-input"
                bind:value={csvText}
                rows={6}
                class="w-full rounded-md border border-input bg-background p-2.5 font-mono text-xs"
            ></textarea>

            <div class="flex justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={previewLoading}
                    onclick={previewCsv}
                >
                    {previewLoading ? t('devices.import_modal.validating') : t('devices.import_modal.preview')}
                </Button>
                {#if previewData && previewData.errors.length === 0 && previewData.valid_count > 0}
                    <Button type="button" size="sm" onclick={commitCsv}>
                        {t('devices.import_modal.commit', { count: previewData.valid_count })}
                    </Button>
                {/if}
            </div>

            {#if previewData}
                <div class="max-h-52 overflow-y-auto rounded-md border border-border p-2 text-xs">
                    {#each previewData.rows as r (r.row)}
                        <div class="flex items-center justify-between border-b border-border py-1.5 last:border-0">
                            <span>{t('devices.import_modal.row', { row: r.row, name: r.name, host: r.host, port: r.port })}</span>
                            {#if r.valid}
                                <StatusBadge status="success" label={t('common.valid')} />
                            {:else}
                                <span class="text-destructive">{r.errors.join(', ')}</span>
                            {/if}
                        </div>
                    {/each}
                </div>
            {/if}
        </div>
    </DialogContent>
</Dialog>
