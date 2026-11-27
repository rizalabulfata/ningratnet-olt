import type { AuthPermissions } from '@/types';

export type PaletteItem = {
    id: string;
    label: string;
    description?: string;
    href: string;
    group: 'Pages' | 'Devices';
};

export function permittedPages(
    can: AuthPermissions | null | undefined,
    routes: {
        dashboard: string;
        devices: string;
        profiles: string;
        telegramUsers: string;
        auditLogs: string;
        botSettings: string;
        settings: string;
    },
): PaletteItem[] {
    const items: PaletteItem[] = [
        {
            id: 'page-dashboard',
            label: 'Dashboard',
            description: 'Overview and live status',
            href: routes.dashboard,
            group: 'Pages',
        },
    ];

    if (can?.devices.viewAny) {
        items.push({
            id: 'page-devices',
            label: 'Devices',
            description: 'Manage OLTs and switches',
            href: routes.devices,
            group: 'Pages',
        });
    }

    if (can?.profiles.viewAny) {
        items.push({
            id: 'page-profiles',
            label: 'Command Profiles',
            description: 'Vendor commands and parsers',
            href: routes.profiles,
            group: 'Pages',
        });
    }

    if (can?.telegramUsers.viewAny) {
        items.push({
            id: 'page-telegram-users',
            label: 'Telegram Users',
            description: 'Approve and scope bot users',
            href: routes.telegramUsers,
            group: 'Pages',
        });
    }

    if (can?.logs.viewAny) {
        items.push({
            id: 'page-audit-logs',
            label: 'Audit Logs',
            description: 'Command execution history',
            href: routes.auditLogs,
            group: 'Pages',
        });
    }

    if (can?.settings.viewAny) {
        items.push({
            id: 'page-bot-settings',
            label: 'Bot Settings',
            description: 'Telegram token, webhook, rate limits',
            href: routes.botSettings,
            group: 'Pages',
        });
    }

    items.push({
        id: 'page-settings',
        label: 'Settings',
        description: 'Account, security, and appearance',
        href: routes.settings,
        group: 'Pages',
    });

    return items;
}

export function wrapIndex(
    current: number,
    delta: number,
    total: number,
): number {
    if (total <= 0) {
        return 0;
    }

    return (current + delta + total) % total;
}
