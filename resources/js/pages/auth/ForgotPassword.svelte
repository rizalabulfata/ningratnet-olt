<script module lang="ts">
    export const layout = {
        title: 'Forgot password',
        description: 'Receive a password reset link via Email or registered Telegram',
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
        if (channel === 'telegram') return 'Send reset link via Telegram';
        if (channel === 'email') return 'Email password reset link';
        return 'Send password reset link';
    });
</script>

<AppHead title="Forgot password" />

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
                    <Label for="email">Account Email address</Label>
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
                        <Label>Delivery Channel</Label>
                        <div class="grid grid-cols-3 gap-2">
                            {#each [
                                { value: 'both', label: 'Both' },
                                { value: 'telegram', label: 'Telegram' },
                                { value: 'email', label: 'Email' },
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
                        Telegram delivery sends the reset link to the Telegram
                        account linked to your panel user.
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
        <span>Or, return to</span>
        <TextLink href={login()}>log in</TextLink>
    </div>
</div>
