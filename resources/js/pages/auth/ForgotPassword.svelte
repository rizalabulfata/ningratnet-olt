<script module lang="ts">
    export const layout = {
        title: 'auth.forgot.title',
        description: 'auth.forgot.description',
    };
</script>

<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import TextLink from '@/components/TextLink.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { Spinner } from '@/components/ui/spinner';
    import { t } from '@/lib/i18n.svelte';
    import { login } from '@/routes';
    import { email } from '@/routes/password';

    let {
        status = '',
        resetChannels = 'both',
    }: {
        status?: string;
        resetChannels?: 'both' | 'email' | 'telegram';
    } = $props();

    let channel = $state<'both' | 'email' | 'telegram'>(resetChannels);

    $effect(() => {
        channel = resetChannels;
    });

    const buttonLabel = $derived.by(() => {
        if (channel === 'telegram') return t('auth.forgot.submit_telegram');
        if (channel === 'email') return t('auth.forgot.submit_email');
        return t('auth.forgot.submit_both');
    });
</script>

<AppHead title={t('auth.forgot.title')} />

{#if status}
    <div
        class="mb-4 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-center text-sm font-medium text-emerald-700 dark:text-emerald-300"
    >
        {status}
    </div>
{/if}

<div class="space-y-6">
    <Form {...email.form()}>
        {#snippet children({ errors, processing })}
            <input type="hidden" name="channel" value={channel} />

            <div class="space-y-4">
                <div class="grid gap-2">
                    <Label for="email">{t('auth.forgot.account_email')}</Label>
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        required
                        autocomplete="off"
                        placeholder="email@example.com"
                    />
                    <InputError message={errors.email} />
                </div>

                {#if resetChannels === 'both'}
                    <div class="grid gap-2">
                        <Label>{t('auth.forgot.channel')}</Label>
                        <div class="grid grid-cols-3 gap-2">
                            {#each [
                                { value: 'both', label: t('auth.forgot.channel.both') },
                                { value: 'telegram', label: t('auth.forgot.channel.telegram') },
                                { value: 'email', label: t('auth.forgot.channel.email') },
                            ] as opt (opt.value)}
                                <button
                                    type="button"
                                    onclick={() =>
                                        (channel = opt.value as
                                            | 'both'
                                            | 'email'
                                            | 'telegram')}
                                    class={`rounded-lg border px-3 py-2 text-xs font-medium transition ${
                                        channel === opt.value
                                            ? 'border-primary bg-primary/10 text-primary'
                                            : 'border-border text-muted-foreground hover:bg-muted/40'
                                    }`}
                                >
                                    {opt.label}
                                </button>
                            {/each}
                        </div>
                    </div>
                {/if}

                {#if channel !== 'email'}
                    <p class="text-xs text-muted-foreground">
                        {t('auth.forgot.telegram_hint')}
                    </p>
                {/if}
            </div>

            <div class="my-6 flex items-center justify-start">
                <Button
                    type="submit"
                    class="w-full"
                    disabled={processing}
                    data-test="email-password-reset-link-button"
                >
                    {#if processing}<Spinner />{/if}
                    {buttonLabel}
                </Button>
            </div>
        {/snippet}
    </Form>

    <div class="space-x-1 text-center text-sm text-muted-foreground">
        <span>{t('auth.forgot.return_prefix')}</span>
        <TextLink href={login()}>{t('auth.forgot.return_link')}</TextLink>
    </div>
</div>
