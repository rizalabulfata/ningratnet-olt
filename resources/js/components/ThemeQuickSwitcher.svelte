<script lang="ts">
    import Check from '@lucide/svelte/icons/check';
    import Monitor from '@lucide/svelte/icons/monitor';
    import Moon from '@lucide/svelte/icons/moon';
    import Palette from '@lucide/svelte/icons/palette';
    import Sun from '@lucide/svelte/icons/sun';
    import { Button } from '@/components/ui/button';
    import {
        DropdownMenu,
        DropdownMenuContent,
        DropdownMenuGroup,
        DropdownMenuItem,
        DropdownMenuLabel,
        DropdownMenuSeparator,
        DropdownMenuTrigger,
    } from '@/components/ui/dropdown-menu';
    import { THEME_OPTIONS, themeState } from '@/lib/theme.svelte';
    import type { Appearance } from '@/types';

    const {
        appearance,
        theme,
        resolvedAppearance,
        updateAppearance,
        updateTheme,
    } = themeState();

    const mode = $derived(resolvedAppearance());

    const modes: { value: Appearance; label: string; Icon: typeof Sun }[] = [
        { value: 'light', label: 'Light', Icon: Sun },
        { value: 'dark', label: 'Dark', Icon: Moon },
        { value: 'system', label: 'System', Icon: Monitor },
    ];
</script>

<DropdownMenu>
    <DropdownMenuTrigger asChild>
        {#snippet children(props)}
            <Button
                {...props}
                variant="ghost"
                size="icon"
                class="h-8 w-8"
                aria-label="Switch theme or color mode"
                title="Theme & appearance"
            >
                <Palette class="h-4 w-4" />
            </Button>
        {/snippet}
    </DropdownMenuTrigger>
    <DropdownMenuContent align="end" class="w-52">
        <DropdownMenuLabel class="text-xs font-medium text-muted-foreground">
            Theme
        </DropdownMenuLabel>
        <DropdownMenuGroup>
            {#each THEME_OPTIONS as option (option.value)}
                {@const palette = option.preview[mode]}
                <DropdownMenuItem
                    asChild
                    class="justify-between gap-2"
                >
                    {#snippet children(props)}
                        <button
                            type="button"
                            class={props.class}
                            onclick={() => {
                                updateTheme(option.value);
                                props.onClick?.();
                            }}
                        >
                            <span class="flex items-center gap-2">
                                <span
                                    class="h-3 w-3 shrink-0 rounded-full border border-black/15 dark:border-white/20"
                                    style:background={palette.primary}
                                ></span>
                                <span>{option.label}</span>
                            </span>
                            {#if theme.value === option.value}
                                <Check class="h-3.5 w-3.5 text-primary" />
                            {/if}
                        </button>
                    {/snippet}
                </DropdownMenuItem>
            {/each}
        </DropdownMenuGroup>

        <DropdownMenuSeparator />

        <DropdownMenuLabel class="text-xs font-medium text-muted-foreground">
            Mode
        </DropdownMenuLabel>
        <DropdownMenuGroup>
            {#each modes as { value, label, Icon } (value)}
                <DropdownMenuItem
                    asChild
                    class="justify-between gap-2"
                >
                    {#snippet children(props)}
                        <button
                            type="button"
                            class={props.class}
                            onclick={() => {
                                updateAppearance(value);
                                props.onClick?.();
                            }}
                        >
                            <span class="flex items-center gap-2">
                                <Icon class="h-3.5 w-3.5" />
                                <span>{label}</span>
                            </span>
                            {#if appearance.value === value}
                                <Check class="h-3.5 w-3.5 text-primary" />
                            {/if}
                        </button>
                    {/snippet}
                </DropdownMenuItem>
            {/each}
        </DropdownMenuGroup>
    </DropdownMenuContent>
</DropdownMenu>
