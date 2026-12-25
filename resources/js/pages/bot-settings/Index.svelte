<script module lang="ts">
    import { index as botSettingsIndex } from '@/routes/bot-settings';

    export const layout = {
        breadcrumbs: [
            {
                title: 'nav.bot_settings',
                href: botSettingsIndex(),
            },
        ],
    };
</script>

<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AlertCircle from '@lucide/svelte/icons/alert-circle';
    import Bot from '@lucide/svelte/icons/bot';
    import Check from '@lucide/svelte/icons/check';
    import Globe from '@lucide/svelte/icons/globe';
    import Shield from '@lucide/svelte/icons/shield';
    import Timer from '@lucide/svelte/icons/timer';
    import AppHead from '@/components/AppHead.svelte';
    import FormField from '@/components/FormField.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Separator } from '@/components/ui/separator';
    import { t } from '@/lib/i18n.svelte';
    import { toUrl } from '@/lib/utils';
    import {
        testWebhook as botSettingsTestWebhook,
        update as botSettingsUpdate,
    } from '@/routes/bot-settings';

    type Settings = {
        has_token: boolean;
        webhook_url: string;
        webhook_secret: boolean;
        rate_limit_per_user: number;
        rate_limit_per_device: number;
        rate_limit_window_seconds: number;
        welcome_message: string;
        maintenance_mode: boolean;
        language: string;
        restart_confirmation: boolean;
        restart_cooldown_seconds: number;
        restart_notify_group_id: string;
        list_page_size: number;
        rx_warn_threshold_dbm: number;
        inventory_stale_minutes: number;
        password_reset_channels?: string;
    };

    let { settings }: { settings: Settings } = $props();

    const form = useForm(
        untrack(() => ({
            bot_token: '',
            webhook_url: settings.webhook_url,
            webhook_secret: '',
            rate_limit_per_user: settings.rate_limit_per_user,
            rate_limit_per_device: settings.rate_limit_per_device,
            rate_limit_window_seconds: settings.rate_limit_window_seconds,
            welcome_message: settings.welcome_message,
            maintenance_mode: settings.maintenance_mode,
            language: settings.language ?? 'id',
            restart_confirmation: settings.restart_confirmation ?? true,
            restart_cooldown_seconds: settings.restart_cooldown_seconds ?? 60,
            restart_notify_group_id: settings.restart_notify_group_id ?? '',
            list_page_size: settings.list_page_size ?? 25,
            rx_warn_threshold_dbm: settings.rx_warn_threshold_dbm ?? -27,
            inventory_stale_minutes: settings.inventory_stale_minutes ?? 30,
            password_reset_channels: settings.password_reset_channels ?? 'both',
        })),
    );

    let webhookTestResult: { ok: boolean; url?: string; last_error_message?: string | null } | null =
        $state(null);
    let testingWebhook = $state(false);

    function submit() {
        form.put(toUrl(botSettingsUpdate()), { preserveScroll: true });
    }

    async function testWebhook() {
        testingWebhook = true;
        webhookTestResult = null;
        try {
            const res = await fetch(toUrl(botSettingsTestWebhook()), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN':
                        (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content ?? '',
                },
            });
            webhookTestResult = await res.json();
        } catch {
            webhookTestResult = { ok: false, last_error_message: t('common.network_error') };
        } finally {
            testingWebhook = false;
        }
    }
</script>

<AppHead title={t('bot_settings.title')} />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title={t('bot_settings.title')}
        description={t('bot_settings.description')}
    />

    <form onsubmit={(e) => { e.preventDefault(); submit(); }} class="max-w-2xl space-y-8">

        <!-- Telegram Token -->
        <section class="space-y-4">
            <div class="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-muted-foreground">
                <Bot class="size-4" />
                {t('bot_settings.section.token')}
            </div>
            <Separator />

            {#if settings.has_token}
                <p class="text-sm text-emerald-600 dark:text-emerald-400">
                    ✓ {t('bot_settings.token_configured')}
                </p>
            {/if}

            <FormField label={t('bot_settings.bot_token')} forId="bot_token" error={form.errors.bot_token} hint={t('bot_settings.bot_token_hint')}>
                <Input
                    id="bot_token"
                    type="password"
                    placeholder={settings.has_token ? t('bot_settings.unchanged') : '123456789:ABCdef…'}
                    value={form.bot_token}
                    oninput={(e) => (form.bot_token = (e.currentTarget as HTMLInputElement).value)}
                    autocomplete="off"
                />
            </FormField>
        </section>

        <!-- Webhook -->
        <section class="space-y-4">
            <div class="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-muted-foreground">
                <Globe class="size-4" />
                {t('bot_settings.section.webhook')}
            </div>
            <Separator />

            <FormField label={t('bot_settings.webhook_url')} forId="webhook_url" error={form.errors.webhook_url} hint={t('bot_settings.webhook_url_hint')}>
                <Input
                    id="webhook_url"
                    type="url"
                    placeholder="https://example.com/telegram/webhook"
                    value={form.webhook_url}
                    oninput={(e) => (form.webhook_url = (e.currentTarget as HTMLInputElement).value)}
                />
            </FormField>

            <FormField label={t('bot_settings.webhook_secret')} forId="webhook_secret" error={form.errors.webhook_secret} hint={t('bot_settings.webhook_secret_hint')}>
                <Input
                    id="webhook_secret"
                    type="password"
                    placeholder={settings.webhook_secret ? t('bot_settings.unchanged') : t('bot_settings.min_chars')}
                    value={form.webhook_secret}
                    oninput={(e) => (form.webhook_secret = (e.currentTarget as HTMLInputElement).value)}
                    autocomplete="off"
                />
            </FormField>

            <FormField
                label={t('bot_settings.reset_channel')}
                forId="password_reset_channels"
                error={form.errors.password_reset_channels}
                hint={t('bot_settings.reset_channel_hint')}
            >
                <select
                    id="password_reset_channels"
                    bind:value={form.password_reset_channels}
                    class="flex h-9 w-full max-w-xs rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs"
                >
                    <option value="both">{t('bot_settings.reset_channel.both')}</option>
                    <option value="telegram">{t('bot_settings.reset_channel.telegram')}</option>
                    <option value="email">{t('bot_settings.reset_channel.email')}</option>
                </select>
            </FormField>

            <div class="flex items-center gap-3">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onclick={testWebhook}
                    disabled={testingWebhook}
                >
                    {testingWebhook ? t('bot_settings.testing') : t('bot_settings.test_webhook')}
                </Button>

                {#if webhookTestResult !== null}
                    {#if webhookTestResult.ok}
                        <span class="flex items-center gap-1 text-sm text-emerald-600 dark:text-emerald-400">
                            <Check class="size-4" /> {t('bot_settings.webhook_active')}
                            {#if webhookTestResult.url}— {webhookTestResult.url}{/if}
                        </span>
                    {:else}
                        <span class="flex items-center gap-1 text-sm text-destructive">
                            <AlertCircle class="size-4" />
                            {webhookTestResult.last_error_message ?? t('bot_settings.webhook_unreachable')}
                        </span>
                    {/if}
                {/if}
            </div>
        </section>

        <!-- Rate Limits -->
        <section class="space-y-4">
            <div class="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-muted-foreground">
                <Timer class="size-4" />
                {t('bot_settings.section.rate_limits')}
            </div>
            <Separator />

            <div class="grid gap-4 sm:grid-cols-3">
                <FormField label={t('bot_settings.max_per_user')} forId="rate_limit_per_user" error={form.errors.rate_limit_per_user}>
                    <Input
                        id="rate_limit_per_user"
                        type="number"
                        min="1"
                        max="1000"
                        value={form.rate_limit_per_user}
                        oninput={(e) => (form.rate_limit_per_user = Number((e.currentTarget as HTMLInputElement).value))}
                    />
                </FormField>

                <FormField label={t('bot_settings.max_per_device')} forId="rate_limit_per_device" error={form.errors.rate_limit_per_device}>
                    <Input
                        id="rate_limit_per_device"
                        type="number"
                        min="1"
                        max="1000"
                        value={form.rate_limit_per_device}
                        oninput={(e) => (form.rate_limit_per_device = Number((e.currentTarget as HTMLInputElement).value))}
                    />
                </FormField>

                <FormField label={t('bot_settings.window_seconds')} forId="rate_limit_window_seconds" error={form.errors.rate_limit_window_seconds}>
                    <Input
                        id="rate_limit_window_seconds"
                        type="number"
                        min="1"
                        max="3600"
                        value={form.rate_limit_window_seconds}
                        oninput={(e) => (form.rate_limit_window_seconds = Number((e.currentTarget as HTMLInputElement).value))}
                    />
                </FormField>
            </div>
        </section>

        <!-- Welcome Message & Maintenance -->
        <section class="space-y-4">
            <div class="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-muted-foreground">
                <Shield class="size-4" />
                {t('bot_settings.section.behavior')}
            </div>
            <Separator />

            <FormField label={t('bot_settings.welcome_message')} forId="welcome_message" error={form.errors.welcome_message} hint={t('bot_settings.welcome_message_hint')}>
                <textarea
                    id="welcome_message"
                    class="min-h-28 w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-ring"
                    placeholder={t('bot_settings.welcome_message_placeholder')}
                    value={form.welcome_message}
                    oninput={(e) => (form.welcome_message = (e.currentTarget as HTMLTextAreaElement).value)}
                ></textarea>
            </FormField>

            <div class="flex items-center gap-3">
                <input
                    id="maintenance_mode"
                    type="checkbox"
                    class="size-4 rounded border-input accent-primary"
                    checked={form.maintenance_mode}
                    onchange={(e) => (form.maintenance_mode = (e.currentTarget as HTMLInputElement).checked)}
                />
                <label for="maintenance_mode" class="text-sm font-medium leading-none">
                    {t('bot_settings.maintenance_mode')}
                    <span class="text-muted-foreground">{t('bot_settings.maintenance_mode_desc')}</span>
                </label>
            </div>
        </section>

        <!-- ONU Quick Commands -->
        <section class="space-y-4">
            <div class="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-muted-foreground">
                {t('bot_settings.section.onu_quick')}
            </div>
            <Separator />

            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label={t('bot_settings.language')} forId="language" error={form.errors.language}>
                    <select
                        id="language"
                        bind:value={form.language}
                        class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option value="id">{t('bot_settings.lang_id')}</option>
                        <option value="en">{t('bot_settings.lang_en')}</option>
                    </select>
                </FormField>

                <FormField label={t('bot_settings.list_page_size')} forId="list_page_size" error={form.errors.list_page_size}>
                    <Input
                        id="list_page_size"
                        type="number"
                        min="5"
                        max="100"
                        value={form.list_page_size}
                        oninput={(e) => (form.list_page_size = Number((e.currentTarget as HTMLInputElement).value))}
                    />
                </FormField>

                <FormField label={t('bot_settings.restart_cooldown')} forId="restart_cooldown_seconds" error={form.errors.restart_cooldown_seconds}>
                    <Input
                        id="restart_cooldown_seconds"
                        type="number"
                        min="0"
                        max="3600"
                        value={form.restart_cooldown_seconds}
                        oninput={(e) => (form.restart_cooldown_seconds = Number((e.currentTarget as HTMLInputElement).value))}
                    />
                </FormField>

                <FormField label={t('bot_settings.rx_warn_threshold')} forId="rx_warn_threshold_dbm" error={form.errors.rx_warn_threshold_dbm}>
                    <Input
                        id="rx_warn_threshold_dbm"
                        type="number"
                        step="0.5"
                        min="-40"
                        max="0"
                        value={form.rx_warn_threshold_dbm}
                        oninput={(e) => (form.rx_warn_threshold_dbm = Number((e.currentTarget as HTMLInputElement).value))}
                    />
                </FormField>

                <FormField label={t('bot_settings.inventory_stale')} forId="inventory_stale_minutes" error={form.errors.inventory_stale_minutes}>
                    <Input
                        id="inventory_stale_minutes"
                        type="number"
                        min="1"
                        max="1440"
                        value={form.inventory_stale_minutes}
                        oninput={(e) => (form.inventory_stale_minutes = Number((e.currentTarget as HTMLInputElement).value))}
                    />
                </FormField>

                <FormField label={t('bot_settings.restart_notify_group')} forId="restart_notify_group_id" error={form.errors.restart_notify_group_id}>
                    <Input
                        id="restart_notify_group_id"
                        type="text"
                        placeholder={t('bot_settings.restart_notify_placeholder')}
                        value={form.restart_notify_group_id}
                        oninput={(e) => (form.restart_notify_group_id = (e.currentTarget as HTMLInputElement).value)}
                    />
                </FormField>
            </div>

            <div class="flex items-center gap-3">
                <input
                    id="restart_confirmation"
                    type="checkbox"
                    class="size-4 rounded border-input accent-primary"
                    checked={form.restart_confirmation}
                    onchange={(e) => (form.restart_confirmation = (e.currentTarget as HTMLInputElement).checked)}
                />
                <label for="restart_confirmation" class="text-sm font-medium leading-none">
                    {t('bot_settings.restart_confirmation')}
                    <span class="text-muted-foreground">{t('bot_settings.restart_confirmation_desc')}</span>
                </label>
            </div>
        </section>

        <div class="flex gap-3 pt-2">
            <Button type="submit" disabled={form.processing}>
                {form.processing ? t('common.saving') : t('bot_settings.save')}
            </Button>
        </div>
    </form>
</div>
