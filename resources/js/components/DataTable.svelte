<script lang="ts" generics="T extends Record<string, unknown>">
    import ArrowDown from '@lucide/svelte/icons/arrow-down';
    import ArrowUp from '@lucide/svelte/icons/arrow-up';
    import ArrowUpDown from '@lucide/svelte/icons/arrow-up-down';
    import ChevronLeft from '@lucide/svelte/icons/chevron-left';
    import ChevronRight from '@lucide/svelte/icons/chevron-right';
    import Search from '@lucide/svelte/icons/search';
    import X from '@lucide/svelte/icons/x';
    import type { Snippet } from 'svelte';
    import EmptyState from '@/components/EmptyState.svelte';
    import TableSkeleton from '@/components/TableSkeleton.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { t } from '@/lib/i18n.svelte';
    import type { ColumnDef, PaginatedMeta, SortDirection } from '@/lib/table';
    import { toggleSortDirection } from '@/lib/table';

    let {
        items,
        columns,
        meta,
        search = $bindable(''),
        sort,
        direction = 'asc',
        loading = false,
        searchPlaceholder,
        searchDebounceMs = 500,
        emptyTitle,
        emptyDescription,
        rowKey = 'id',
        inlineMobileToolbar = false,
        onQueryChange,
        onResetFilters,
        hasFilters = false,
        filters,
        row,
    }: {
        items: T[];
        columns: ColumnDef[];
        meta?: PaginatedMeta;
        search?: string;
        sort?: string;
        direction?: SortDirection;
        loading?: boolean;
        searchPlaceholder?: string;
        searchDebounceMs?: number;
        emptyTitle?: string;
        emptyDescription?: string;
        rowKey?: string;
        inlineMobileToolbar?: boolean;
        onQueryChange: (next: {
            search?: string;
            sort?: string;
            direction?: SortDirection;
            page?: number;
        }) => void;
        onResetFilters?: () => void;
        hasFilters?: boolean;
        filters?: Snippet;
        row: Snippet<[T]>;
    } = $props();

    let debounceTimer: ReturnType<typeof setTimeout> | undefined;

    $effect(() => () => clearTimeout(debounceTimer));

    function handleSearchInput(value: string) {
        search = value;
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
            onQueryChange({ search: value, sort, direction, page: 1 });
        }, searchDebounceMs);
    }

    function handleSort(columnKey: string) {
        const next = toggleSortDirection(sort, direction, columnKey);
        onQueryChange({ search, sort: next.sort, direction: next.direction, page: 1 });
    }

    function handlePage(page: number) {
        onQueryChange({ search, sort, direction, page });
    }
</script>

<div class="flex w-full min-w-0 max-w-full flex-col gap-4">
    <div
        class={inlineMobileToolbar
            ? 'flex items-center gap-2 sm:justify-between'
            : 'flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between'}
    >
        <div class={inlineMobileToolbar ? 'relative min-w-0 flex-1 sm:max-w-xs' : 'relative w-full sm:max-w-xs'}>
            <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
                type="search"
                value={search}
                oninput={(e) => handleSearchInput((e.currentTarget as HTMLInputElement).value)}
                placeholder={searchPlaceholder ?? t('common.search')}
                class="pl-9"
                aria-label={searchPlaceholder ?? t('common.search')}
            />
        </div>

        <div
            class={inlineMobileToolbar
                ? 'flex shrink-0 items-center gap-1.5 sm:flex-wrap sm:gap-2'
                : 'flex flex-wrap items-center gap-2'}
        >
            {#if filters}
                {@render filters()}
            {/if}
            {#if hasFilters && onResetFilters}
                <Button type="button" variant="ghost" size="sm" onclick={onResetFilters}>
                    <X class="mr-1 size-4" />
                    {t('common.reset')}
                </Button>
            {/if}
        </div>
    </div>

    {#if loading}
        <TableSkeleton rows={5} columns={columns.length} />
    {:else if items.length === 0}
        <EmptyState
            title={emptyTitle ?? t('common.no_records')}
            description={emptyDescription ?? t('common.no_records_hint')}
        />
    {:else}
        <div class="w-full max-w-full overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full border-collapse text-left text-sm">
                <thead class="border-b border-border bg-muted/40 text-xs font-medium text-muted-foreground">
                    <tr>
                        {#each columns as col (col.key)}
                            <th scope="col" class={`whitespace-nowrap px-3 py-2.5 sm:px-4 sm:py-3 ${col.class ?? ''}`}>
                                {#if col.sortable}
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 font-medium text-foreground hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        onclick={() => handleSort(col.key)}
                                    >
                                        {col.label}
                                        {#if sort === col.key && direction === 'asc'}
                                            <ArrowUp class="size-3.5" />
                                        {:else if sort === col.key && direction === 'desc'}
                                            <ArrowDown class="size-3.5" />
                                        {:else}
                                            <ArrowUpDown class="size-3.5 opacity-50" />
                                        {/if}
                                    </button>
                                {:else}
                                    {col.label}
                                {/if}
                            </th>
                        {/each}
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    {#each items as item, idx (item[rowKey] ?? idx)}
                        <tr class="group transition-colors hover:bg-muted/30">
                            {@render row(item)}
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>

        {#if meta && meta.last_page > 1}
            <div class="flex flex-col gap-2 text-sm text-muted-foreground sm:flex-row sm:items-center sm:justify-between">
                <span class="text-xs sm:text-sm">
                    {t('common.page_of', {
                        current: meta.current_page,
                        last: meta.last_page,
                        total: meta.total,
                    })}
                </span>
                <div class="flex items-center justify-between gap-2 sm:justify-end">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={meta.current_page <= 1}
                        onclick={() => handlePage(meta.current_page - 1)}
                    >
                        <ChevronLeft class="mr-1 size-4" />
                        {t('common.previous')}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={meta.current_page >= meta.last_page}
                        onclick={() => handlePage(meta.current_page + 1)}
                    >
                        {t('common.next')}
                        <ChevronRight class="ml-1 size-4" />
                    </Button>
                </div>
            </div>
        {/if}
    {/if}
</div>
