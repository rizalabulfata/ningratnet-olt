<script module lang="ts">
    import { index as profilesIndex } from '@/routes/command-profiles';

    export const layout = {
        breadcrumbs: [
            { title: 'Command Profiles', href: profilesIndex() },
            { title: 'Edit Profile', href: profilesIndex() },
        ],
    };
</script>

<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import ProfileForm from './Form.svelte';
    import type { ProfileFormModel } from './Form.svelte';

    let {
        profile,
        parents,
    }: {
        profile: ProfileFormModel;
        parents: Array<{ id: number; name: string; vendor: string | null }>;
    } = $props();
</script>

<AppHead title={`Edit ${profile.name}`} />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title={`Edit ${profile.name}`}
        description="Update login prompts, timeouts, or parent inheritance."
    />

    <ProfileForm {profile} {parents} />
</div>
