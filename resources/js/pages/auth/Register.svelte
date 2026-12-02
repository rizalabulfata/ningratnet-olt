<script module lang="ts">
    export const layout = {
        title: 'Registration Disabled',
        description: 'Contact an administrator to create an account',
    };
</script>

<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import TextLink from '@/components/TextLink.svelte';
    import { login } from '@/routes';
</script>

<AppHead title="Registration Disabled" />

<div class="space-y-4 text-center text-sm text-muted-foreground">
    <p>Self-registration is disabled. Ask an administrator to provision your account.</p>
    <div>
        <TextLink href={login()}>Return to log in</TextLink>
    </div>
</div>
