import { t } from '@/lib/i18n.svelte';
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
            label: t('nav.dashboard'),
            description: t('palette.desc.dashboard'),
            href: routes.dashboard,
            group: 'Pages',
        },
    ];

    if (can?.devices.viewAny) {
        items.push({
            id: 'page-devices',
            label: t('nav.devices'),
            description: t('palette.desc.devices'),
            href: routes.devices,
            group: 'Pages',
        });
    }

    if (can?.profiles.viewAny) {
        items.push({
            id: 'page-profiles',
            label: t('nav.command_profiles'),
            description: t('palette.desc.profiles'),
            href: routes.profiles,
            group: 'Pages',
        });
    }

    if (can?.telegramUsers.viewAny) {
        items.push({
            id: 'page-telegram-users',
            label: t('nav.telegram_users'),
            description: t('palette.desc.telegram_users'),
            href: routes.telegramUsers,
            group: 'Pages',
        });
    }

    if (can?.logs.viewAny) {
        items.push({
            id: 'page-audit-logs',
            label: t('nav.audit_logs'),
            description: t('palette.desc.audit_logs'),
            href: routes.auditLogs,
            group: 'Pages',
        });
    }

    if (can?.settings.viewAny) {
        items.push({
            id: 'page-bot-settings',
            label: t('nav.bot_settings'),
            description: t('palette.desc.bot_settings'),
            href: routes.botSettings,
            group: 'Pages',
        });
    }

    items.push({
        id: 'page-settings',
        label: t('nav.settings'),
        description: t('palette.desc.settings'),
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
