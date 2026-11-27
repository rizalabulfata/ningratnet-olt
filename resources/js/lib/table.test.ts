import { describe, expect, it } from 'vitest';
import {
    buildTableQuery,
    hasActiveFilters,
    toggleSortDirection,
} from './table';

describe('table state helpers', () => {
    it('toggles sort direction when clicking same column and resets to asc on new column', () => {
        expect(toggleSortDirection('name', 'asc', 'name')).toEqual({
            sort: 'name',
            direction: 'desc',
        });
        expect(toggleSortDirection('name', 'desc', 'name')).toEqual({
            sort: 'name',
            direction: 'asc',
        });
        expect(toggleSortDirection('name', 'desc', 'status')).toEqual({
            sort: 'status',
            direction: 'asc',
        });
    });

    it('builds clean query params omitting empty values and page 1', () => {
        expect(
            buildTableQuery({
                search: '  olt-1  ',
                sort: 'name',
                direction: 'asc',
                page: 1,
                filters: { status: 'online', vendor: '', group_id: null },
            }),
        ).toEqual({
            search: 'olt-1',
            sort: 'name',
            direction: 'asc',
            status: 'online',
        });

        expect(buildTableQuery({ page: 3 })).toEqual({ page: 3 });
    });

    it('detects active filters', () => {
        expect(hasActiveFilters({ search: '' })).toBe(false);
        expect(hasActiveFilters({ search: 'zte' })).toBe(true);
        expect(hasActiveFilters({ filters: { status: '' } })).toBe(false);
        expect(hasActiveFilters({ filters: { status: 'offline' } })).toBe(true);
    });
});
