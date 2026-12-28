<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import Activity from '@lucide/svelte/icons/activity';
    import BookOpen from '@lucide/svelte/icons/book-open';
    import Bot from '@lucide/svelte/icons/bot';
    import Cpu from '@lucide/svelte/icons/cpu';
    import FolderGit2 from '@lucide/svelte/icons/folder-git-2';
    import LayoutGrid from '@lucide/svelte/icons/layout-grid';
    import Router from '@lucide/svelte/icons/router';
    import ScrollText from '@lucide/svelte/icons/scroll-text';
    import Settings from '@lucide/svelte/icons/settings';
    import Shield from '@lucide/svelte/icons/shield';
    import Sparkles from '@lucide/svelte/icons/sparkles';
    import Terminal from '@lucide/svelte/icons/terminal';
    import UserCog from '@lucide/svelte/icons/user-cog';
    import Users from '@lucide/svelte/icons/users';
    import type { Snippet } from 'svelte';
    import AppLogo from '@/components/AppLogo.svelte';
    import NavFooter from '@/components/NavFooter.svelte';
    import NavMain from '@/components/NavMain.svelte';
    import NavUser from '@/components/NavUser.svelte';
    import {
        Sidebar,
        SidebarContent,
        SidebarFooter,
        SidebarHeader,
        SidebarMenu,
        SidebarMenuButton,
        SidebarMenuItem,
        useSidebar,
    } from '@/components/ui/sidebar';
    import { t } from '@/lib/i18n.svelte';
    import { createMobileNavClickHandler } from '@/lib/sidebar-mobile';
    import { toUrl } from '@/lib/utils';
    import { dashboard } from '@/routes';
    import { index as aiAssistantIndex } from '@/routes/ai-assistant';
    import { index as auditLogsIndex } from '@/routes/audit-logs';
    import { index as botSettingsIndex } from '@/routes/bot-settings';
    import { index as commandProfilesIndex } from '@/routes/command-profiles';
    import { index as deviceHealthIndex } from '@/routes/device-health';
    import { index as devicesIndex } from '@/routes/devices';
    import { index as onuInventoryIndex } from '@/routes/onu-inventory';
    import { edit as profileEdit } from '@/routes/profile';
    import { index as rolesIndex } from '@/routes/roles';
    import { index as telegramUsersIndex } from '@/routes/telegram-users';
    import { index as usersIndex } from '@/routes/users';
    import type { NavItem } from '@/types';

    let {
        children,
    }: {
        children?: Snippet;
    } = $props();

    const can = $derived(page.props.auth?.can);
    const { isMobile, setOpenMobile } = useSidebar();

    const mainNavItems = $derived.by((): NavItem[] => {
        const items: NavItem[] = [
            {
                title: t('nav.dashboard'),
                href: dashboard(),
                icon: LayoutGrid,
            },
        ];

        if (can?.devices.viewAny) {
            items.push({
                title: t('nav.devices'),
                href: devicesIndex(),
                icon: Router,
            });
            items.push({
                title: t('nav.device_health'),
                href: deviceHealthIndex(),
                icon: Activity,
            });
            items.push({
                title: t('nav.onu_inventory'),
                href: onuInventoryIndex(),
                icon: Cpu,
            });
            items.push({
                title: t('nav.ai_assistant'),
                href: aiAssistantIndex(),
                icon: Sparkles,
            });
        }

        if (can?.profiles.viewAny) {
            items.push({
                title: t('nav.command_profiles'),
                href: commandProfilesIndex(),
                icon: Terminal,
            });
        }

        if (can?.telegramUsers.viewAny) {
            items.push({
                title: t('nav.telegram_users'),
                href: telegramUsersIndex(),
                icon: Users,
            });
        }

        if (can?.logs.viewAny) {
            items.push({
                title: t('nav.audit_logs'),
                href: auditLogsIndex(),
                icon: ScrollText,
            });
        }

        if (can?.settings.viewAny) {
            items.push({
                title: t('nav.bot_settings'),
                href: botSettingsIndex(),
                icon: Bot,
            });
        }

        if (can?.users?.manage) {
            items.push({
                title: t('nav.users'),
                href: usersIndex(),
                icon: UserCog,
            });
        }

        if (can?.roles?.manage) {
            items.push({
                title: t('nav.roles_permissions'),
                href: rolesIndex(),
                icon: Shield,
            });
        }

        items.push({
            title: t('nav.settings'),
            href: profileEdit(),
            icon: Settings,
        });

        return items;
    });

    const footerNavItems = $derived<NavItem[]>([
        {
            title: t('nav.router_app'),
            href: 'https://ningratnet.com/router',
            icon: FolderGit2,
        },
    ]);
</script>

<Sidebar collapsible="icon" variant="inset">
    <SidebarHeader>
        <SidebarMenu>
            <SidebarMenuItem>
                <SidebarMenuButton size="lg" asChild>
                    {#snippet children(props)}
                        <Link
                            {...props}
                            href={toUrl(dashboard())}
                            class={props.class}
                            onclick={createMobileNavClickHandler(
                                () => $isMobile,
                                setOpenMobile,
                                props.onclick,
                            )}
                        >
                            <AppLogo />
                        </Link>
                    {/snippet}
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarHeader>

    <SidebarContent>
        <NavMain items={mainNavItems} />
    </SidebarContent>

    <SidebarFooter>
        <NavFooter items={footerNavItems} />
        <NavUser />
    </SidebarFooter>
</Sidebar>
{@render children?.()}
