<script module lang="ts">
    import { edit as editAppearance } from '@/routes/appearance';

    export const layout = {
        breadcrumbs: [
            {
                title: 'settings.appearance.breadcrumb',
                href: editAppearance(),
            },
        ],
    };
</script>

<script lang="ts">
    import AppearanceTabs from '@/components/AppearanceTabs.svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import LanguageSwitcher from '@/components/LanguageSwitcher.svelte';
    import ThemePicker from '@/components/ThemePicker.svelte';
    import { Separator } from '@/components/ui/separator';
    import { t } from '@/lib/i18n.svelte';
</script>

<AppHead title={t('settings.appearance.title')} />

<h1 class="sr-only">{t('settings.appearance.title')}</h1>

<div class="space-y-8">
    <div class="space-y-4">
        <Heading
            variant="small"
            title={t('settings.appearance.title')}
            description={t('settings.appearance.description')}
        />
        <AppearanceTabs />
    </div>

    <Separator />

    <div class="space-y-4">
        <Heading
            variant="small"
            title="Theme"
            description="Choose a visual theme for the interface. All themes support both light and dark modes."
        />
        <ThemePicker />
    </div>

    <Separator />

    <div class="space-y-4">
        <Heading
            variant="small"
            title={t('settings.language.title')}
            description={t('settings.language.description')}
        />
        <LanguageSwitcher />
    </div>
</div>
