<script lang="ts">
    import Globe from '@lucide/svelte/icons/globe';
    import { locale, setLocale, t } from '@/lib/i18n.svelte';
    import type { Locale } from '@/lib/i18n.svelte';

    const options: { value: Locale; code: string; labelKey: string }[] = [
        { value: 'en', code: 'EN', labelKey: 'settings.language.en' },
        { value: 'id', code: 'ID', labelKey: 'settings.language.id' },
    ];
</script>

<div
    class="inline-flex items-center gap-1 rounded-lg bg-neutral-100 p-1 dark:bg-neutral-800"
    role="group"
    aria-label={t('settings.language.title')}
>
    {#each options as option (option.value)}
        <button
            type="button"
            onclick={() => setLocale(option.value)}
            aria-pressed={locale.value === option.value}
            class="flex items-center gap-1.5 rounded-md px-3.5 py-1.5 text-sm transition-colors {locale.value ===
            option.value
                ? 'bg-white font-medium text-neutral-900 shadow-xs dark:bg-neutral-700 dark:text-neutral-100'
                : 'text-neutral-500 hover:bg-neutral-200/60 hover:text-black dark:text-neutral-400 dark:hover:bg-neutral-700/60'}"
        >
            <Globe class="size-4 shrink-0" />
            <span>{t(option.labelKey)}</span>
            <span
                class="rounded bg-black/5 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide dark:bg-white/10"
            >
                {option.code}
            </span>
        </button>
    {/each}
</div>
