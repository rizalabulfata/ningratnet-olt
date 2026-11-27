import { describe, expect, it } from 'vitest';
import type { AuthPermissions } from '@/types';
import { permittedPages, wrapIndex } from './command-palette';

const routes = {
    dashboard: '/dashboard',
    devices: '/devices',
    profiles: '/command-profiles',
    telegramUsers: '/telegram-users',
    auditLogs: '/audit-logs',
    botSettings: '/bot-settings',
    settings: '/settings/profile',
};

describe('command palette helpers', () => {
    it('filters pages according to user permissions', () => {
        const viewerPerms: AuthPermissions = {
            devices: {
                viewAny: true,
                create: false,
                update: false,
                delete: false,
            },
            profiles: {
                viewAny: true,
                create: false,
                update: false,
                delete: false,
            },
            telegramUsers: { viewAny: true, moderate: false },
            logs: { viewAny: true, export: false },
            settings: { viewAny: false, update: false },
        };

        const items = permittedPages(viewerPerms, routes);
        expect(items.map((i) => i.label)).not.toContain('Bot Settings');

        const adminPerms: AuthPermissions = {
            ...viewerPerms,
            settings: { viewAny: true, update: true },
        };
        expect(
            permittedPages(adminPerms, routes).map((i) => i.label),
        ).toContain('Bot Settings');
    });

    it('wraps keyboard navigation index safely', () => {
        expect(wrapIndex(0, -1, 4)).toBe(3);
        expect(wrapIndex(3, 1, 4)).toBe(0);
        expect(wrapIndex(0, 1, 0)).toBe(0);
    });
});
