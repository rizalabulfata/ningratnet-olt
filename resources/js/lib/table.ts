export type SortDirection = 'asc' | 'desc';

export type ColumnDef = {
    key: string;
    label: string;
    sortable?: boolean;
    class?: string;
};

export type PaginatedMeta = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

export type TableQueryState = {
    search?: string;
    sort?: string;
    direction?: SortDirection;
    page?: number;
    filters?: Record<string, string | number | boolean | null | undefined>;
};

export function toggleSortDirection(
    currentSort: string | undefined,
    currentDirection: SortDirection | undefined,
    column: string,
): { sort: string; direction: SortDirection } {
    if (currentSort === column) {
        return {
            sort: column,
            direction: currentDirection === 'asc' ? 'desc' : 'asc',
        };
    }

    return {
        sort: column,
        direction: 'asc',
    };
}

export function buildTableQuery(
    state: TableQueryState,
): Record<string, string | number> {
    const params: Record<string, string | number> = {};

    if (state.search && state.search.trim() !== '') {
        params.search = state.search.trim();
    }

    if (state.sort) {
        params.sort = state.sort;
        params.direction = state.direction ?? 'asc';
    }

    if (state.page && state.page > 1) {
        params.page = state.page;
    }

    if (state.filters) {
        for (const [key, value] of Object.entries(state.filters)) {
            if (value !== null && value !== undefined && value !== '') {
                params[key] =
                    typeof value === 'boolean' ? (value ? '1' : '0') : value;
            }
        }
    }

    return params;
}

export function hasActiveFilters(state: TableQueryState): boolean {
    if (state.search && state.search.trim() !== '') {
        return true;
    }

    if (!state.filters) {
        return false;
    }

    return Object.values(state.filters).some(
        (value) => value !== null && value !== undefined && value !== '',
    );
}
