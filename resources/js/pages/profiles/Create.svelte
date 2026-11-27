<script module lang="ts">
    import { create as profilesCreate, index as profilesIndex } from '@/routes/command-profiles';

    export const layout = {
        breadcrumbs: [
            { title: 'Command Profiles', href: profilesIndex() },
            { title: 'Create Profile', href: profilesCreate() },
        ],
    };
</script>

<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import ProfileForm from './Form.svelte';

    let {
        parents,
    }: {
        parents: Array<{ id: number; name: string; vendor: string | null }>;
    } = $props();
</script>

<AppHead title="Create Command Profile" />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title="New Command Profile"
        description="Create a vendor profile or extend an existing template."
    />

    <ProfileForm {parents} />
</div>
