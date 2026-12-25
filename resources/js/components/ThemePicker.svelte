<script lang="ts">
    import Check from '@lucide/svelte/icons/check';
    import { THEME_OPTIONS, themeState } from '@/lib/theme.svelte';
    import type { AppTheme } from '@/types';

    const { theme, resolvedAppearance, updateTheme } = themeState();

    const mode = $derived(resolvedAppearance());

    function handleSelect(value: AppTheme) {
        updateTheme(value);
    }
</script>

<div
    class="grid grid-cols-1 gap-4 sm:grid-cols-3"
    role="radiogroup"
    aria-label="Interface theme"
>
    {#each THEME_OPTIONS as option (option.value)}
        {@const palette = option.preview[mode]}
        {@const isSelected = theme.value === option.value}
        <button
            type="button"
            role="radio"
            aria-checked={isSelected}
            onclick={() => handleSelect(option.value)}
            class="group relative flex flex-col overflow-hidden rounded-lg border text-left transition-all focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring {isSelected
                ? 'border-primary ring-2 ring-primary/25'
                : 'border-border hover:border-foreground/30'}"
        >
            <!-- Miniature live UI preview -->
            <div
                class="relative h-24 w-full border-b p-2.5"
                style:background={palette.background}
                style:border-color={palette.border}
            >
                <div
                    class="flex h-full w-full overflow-hidden border"
                    style:border-radius={option.radius}
                    style:border-color={palette.border}
                    style:background={palette.background}
                >
                    <!-- Mini sidebar -->
                    <div
                        class="flex w-8 shrink-0 flex-col gap-1.5 border-r p-1.5"
                        style:background={palette.sidebar}
                        style:border-color={palette.border}
                    >
                        <span
                            class="h-1.5 w-4 rounded-xs"
                            style:background={palette.primary}
                        ></span>
                        <span
                            class="h-1 w-full rounded-xs opacity-40"
                            style:background={palette.foreground}
                        ></span>
                        <span
                            class="h-1 w-3/4 rounded-xs opacity-25"
                            style:background={palette.foreground}
                        ></span>
                    </div>

                    <!-- Mini content area -->
                    <div class="flex flex-1 flex-col justify-between p-1.5">
                        <div class="flex items-center justify-between gap-1">
                            <span
                                class="h-1.5 w-10 rounded-xs opacity-75"
                                style:background={palette.foreground}
                            ></span>
                            <span
                                class="h-2.5 w-5"
                                style:border-radius={option.radius}
                                style:background={palette.primary}
                            ></span>
                        </div>

                        <div
                            class="flex flex-col gap-1 border p-1.5"
                            style:border-radius={option.radius}
                            style:background={palette.card}
                            style:border-color={palette.border}
                        >
                            <div class="flex items-center gap-1">
                                <span
                                    class="h-1.5 w-1.5 rounded-full"
                                    style:background={palette.primary}
                                ></span>
                                <span
                                    class="h-1 w-10 rounded-xs opacity-60"
                                    style:background={palette.foreground}
                                ></span>
                            </div>
                            <div class="flex items-center gap-1">
                                <span
                                    class="h-1.5 w-5 rounded-xs"
                                    style:background={palette.accent}
                                ></span>
                                <span
                                    class="h-1 w-7 rounded-xs opacity-30"
                                    style:background={palette.foreground}
                                ></span>
                            </div>
                        </div>
                    </div>
                </div>

                {#if isSelected}
                    <span
                        class="absolute top-2 right-2 flex h-5 w-5 items-center justify-center rounded-full bg-primary text-primary-foreground shadow-xs"
                    >
                        <Check class="h-3 w-3" />
                    </span>
                {/if}
            </div>

            <!-- Metadata & palette swatches -->
            <div class="flex flex-1 flex-col gap-1.5 bg-card p-3">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-semibold text-card-foreground">
                        {option.label}
                    </span>
                    <div
                        class="flex items-center gap-1"
                        aria-hidden="true"
                    >
                        <span
                            class="h-2.5 w-2.5 rounded-full border border-black/15 dark:border-white/20"
                            style:background={palette.background}
                        ></span>
                        <span
                            class="h-2.5 w-2.5 rounded-full border border-black/15 dark:border-white/20"
                            style:background={palette.primary}
                        ></span>
                        <span
                            class="h-2.5 w-2.5 rounded-full border border-black/15 dark:border-white/20"
                            style:background={palette.accent}
                        ></span>
                    </div>
                </div>

                <span class="text-[11px] font-medium text-primary">
                    {option.tagline}
                </span>

                <p class="text-xs leading-relaxed text-muted-foreground">
                    {option.description}
                </p>
            </div>
        </button>
    {/each}
</div>
