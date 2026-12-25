<script lang="ts">
    import { page, router } from '@inertiajs/svelte';
    import Router from '@lucide/svelte/icons/router';
    import Search from '@lucide/svelte/icons/search';
    import { onMount } from 'svelte';
    import { Dialog, DialogContent } from '@/components/ui/dialog';
    import { permittedPages, wrapIndex } from '@/lib/command-palette';
    import type { PaletteItem } from '@/lib/command-palette';
    import { t } from '@/lib/i18n.svelte';
    import { toUrl } from '@/lib/utils';
    import { dashboard, quickSearch } from '@/routes';
    import { index as auditLogsIndex } from '@/routes/audit-logs';
    import { index as botSettingsIndex } from '@/routes/bot-settings';
    import { index as commandProfilesIndex } from '@/routes/command-profiles';
    import { index as devicesIndex } from '@/routes/devices';
    import { edit as profileEdit } from '@/routes/profile';
    import { index as telegramUsersIndex } from '@/routes/telegram-users';

    let open = $state(false);
    let query = $state('');
    let activeIndex = $state(0);
    let deviceItems = $state<PaletteItem[]>([]);
    let debounceTimer: ReturnType<typeof setTimeout> | undefined;

    const can = $derived(page.props.auth?.can);

    const allPages = $derived(
        permittedPages(can, {
            dashboard: toUrl(dashboard()),
            devices: toUrl(devicesIndex()),
            profiles: toUrl(commandProfilesIndex()),
            telegramUsers: toUrl(telegramUsersIndex()),
            auditLogs: toUrl(auditLogsIndex()),
            botSettings: toUrl(botSettingsIndex()),
            settings: toUrl(profileEdit()),
        }),
    );

    const filteredPages = $derived.by(() => {
        const q = query.trim().toLowerCase();

        if (!q) {
            return allPages;
        }

        return allPages.filter(
            (item) =>
                item.label.toLowerCase().includes(q) ||
                (item.description?.toLowerCase().includes(q) ?? false),
        );
    });

    const combinedItems = $derived([...filteredPages, ...deviceItems]);

    onMount(() => {
        const onKeydown = (e: KeyboardEvent) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                open = !open;
                if (open) {
                    query = '';
                    activeIndex = 0;
                    deviceItems = [];
                }
            }
        };

        window.addEventListener('keydown', onKeydown);

        return () => window.removeEventListener('keydown', onKeydown);
    });

    async function fetchDevices(q: string) {
        if (!can?.devices.viewAny || q.trim() === '') {
            deviceItems = [];

            return;
        }

        try {
            const url = `${toUrl(quickSearch())}?q=${encodeURIComponent(q.trim())}`;
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                return;
            }

            const data = (await response.json()) as {
                devices: Array<{
                    id: number;
                    name: string;
                    host: string;
                    vendor: string | null;
                    status: string;
                }>;
            };

            deviceItems = data.devices.map((d) => ({
                id: `device-${d.id}`,
                label: d.name,
                description: `${d.host}${d.vendor ? ` • ${d.vendor}` : ''} (${d.status})`,
                href: `${toUrl(devicesIndex())}/${d.id}`,
                group: 'Devices',
            }));
        } catch {
            deviceItems = [];
        }
    }

    function handleInput(value: string) {
        query = value;
        activeIndex = 0;
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
            void fetchDevices(value);
        }, 180);
    }

    function navigateTo(item: PaletteItem | undefined) {
        if (!item) {
            return;
        }

        open = false;
        router.visit(item.href);
    }

    function handleKeydown(e: KeyboardEvent) {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            activeIndex = wrapIndex(activeIndex, 1, combinedItems.length);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            activeIndex = wrapIndex(activeIndex, -1, combinedItems.length);
        } else if (e.key === 'Enter') {
            e.preventDefault();
            navigateTo(combinedItems[activeIndex]);
        }
    }
</script>

<Dialog bind:open>
    <DialogContent class="overflow-hidden p-0 sm:max-w-lg">
        <div class="flex items-center border-b border-border px-3">
            <Search class="mr-2 size-4 shrink-0 text-muted-foreground" />
            <input
                type="text"
                value={query}
                oninput={(e) => handleInput((e.currentTarget as HTMLInputElement).value)}
                onkeydown={handleKeydown}
                placeholder={t('palette.placeholder')}
                class="flex h-11 w-full bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                aria-label={t('palette.aria_label')}
            />
            <kbd
                class="ml-2 rounded border border-border bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground"
            >
                ESC
            </kbd>
        </div>

        <div class="max-h-80 overflow-y-auto p-2" role="listbox">
            {#if combinedItems.length === 0}
                <p class="py-6 text-center text-sm text-muted-foreground">
                    {t('palette.empty')}
                </p>
            {:else}
                {#each combinedItems as item, idx (item.id)}
                    <button
                        type="button"
                        role="option"
                        aria-selected={idx === activeIndex}
                        class={`flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm transition-colors ${
                            idx === activeIndex
                                ? 'bg-accent text-accent-foreground'
                                : 'hover:bg-muted/60'
                        }`}
                        onmouseenter={() => (activeIndex = idx)}
                        onclick={() => navigateTo(item)}
                    >
                        <div class="flex items-center gap-2.5">
                            {#if item.group === 'Devices'}
                                <Router class="size-4 text-muted-foreground" />
                            {/if}
                            <div>
                                <div class="font-medium">{item.label}</div>
                                {#if item.description}
                                    <div class="text-xs text-muted-foreground">
                                        {item.description}
                                    </div>
                                {/if}
                            </div>
                        </div>
                        <span class="text-xs text-muted-foreground">
                            {item.group === 'Devices'
                                ? t('palette.group.devices')
                                : t('palette.group.pages')}
                        </span>
                    </button>
                {/each}
            {/if}
        </div>
    </DialogContent>
</Dialog>
