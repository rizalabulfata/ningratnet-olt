<script module lang="ts">
    export const layout = {
        title: 'auth.register.title',
        description: 'auth.register.description',
    };
</script>

<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import TextLink from '@/components/TextLink.svelte';
    import { t } from '@/lib/i18n.svelte';
    import { login } from '@/routes';
</script>

<AppHead title={t('auth.register.title')} />

<div class="space-y-4 text-center text-sm text-muted-foreground">
    <p>{t('auth.register.body')}</p>
    <div>
        <TextLink href={login()}>{t('auth.register.return_login')}</TextLink>
    </div>
</div>
