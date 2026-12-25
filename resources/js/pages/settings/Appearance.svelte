<script module lang="ts">
    import { edit as editAppearance } from '@/routes/appearance';

    export const layout = {
        breadcrumbs: [
            {
                title: 'Appearance settings',
                href: editAppearance(),
            },
        ],
    };
</script>

<script lang="ts">
    import AppearanceTabs from '@/components/AppearanceTabs.svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import ThemePicker from '@/components/ThemePicker.svelte';
    import { Separator } from '@/components/ui/separator';
</script>

<AppHead title="Appearance settings" />

<h1 class="sr-only">Appearance settings</h1>

<div class="space-y-8">
    <div class="space-y-4">
        <Heading
            variant="small"
            title="Appearance settings"
            description="Update the color mode for your account"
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
</div>
