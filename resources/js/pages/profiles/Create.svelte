<script module lang="ts">
    import { create as profilesCreate, index as profilesIndex } from '@/routes/command-profiles';

    export const layout = {
        breadcrumbs: [
            { title: 'nav.command_profiles', href: profilesIndex() },
            { title: 'profiles.create.breadcrumb', href: profilesCreate() },
        ],
    };
</script>

<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import { t } from '@/lib/i18n.svelte';
    import ProfileForm from './Form.svelte';

    let {
        parents,
    }: {
        parents: Array<{ id: number; name: string; vendor: string | null }>;
    } = $props();
</script>

<AppHead title={t('profiles.create.head')} />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title={t('profiles.create.title')}
        description={t('profiles.create.desc')}
    />

    <ProfileForm {parents} />
</div>
