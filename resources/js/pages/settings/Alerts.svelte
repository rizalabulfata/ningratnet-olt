<script module lang="ts">
    import { edit } from '@/routes/alerts';

    export const layout = {
        breadcrumbs: [
            {
                title: 'Telegram alerts',
                href: edit(),
            },
        ],
    };
</script>

<script lang="ts">
    import { Link, page, useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AlertCircle from '@lucide/svelte/icons/alert-circle';
    import Bell from '@lucide/svelte/icons/bell';
    import CheckCircle2 from '@lucide/svelte/icons/check-circle-2';
    import Send from '@lucide/svelte/icons/send';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
    import { Button } from '@/components/ui/button';
    import { Checkbox } from '@/components/ui/checkbox';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { Separator } from '@/components/ui/separator';
    import { toUrl } from '@/lib/utils';
    import { test as testAlert, update as updateAlerts } from '@/routes/alerts';
    import { index as botSettingsIndex } from '@/routes/bot-settings';

    type AlertSettings = {
        enabled: boolean;
        telegram_chat_id: string;
        notify_exceptions: boolean;
        notify_failed_actions: boolean;
        cooldown_seconds: number;
    };

    let {
        settings,
        hasBotToken,
    }: {
        settings: AlertSettings;
        hasBotToken: boolean;
    } = $props();

    const canUpdate = $derived(Boolean(page.props.auth.can?.settings.update));

    const form = useForm(
        untrack(() => ({
            enabled: settings.enabled,
            telegram_chat_id: settings.telegram_chat_id,
            notify_exceptions: settings.notify_exceptions,
            notify_failed_actions: settings.notify_failed_actions,
            cooldown_seconds: settings.cooldown_seconds,
        })),
    );

    let sendingTest = $state(false);
    let testResult: { ok: boolean; message: string } | null = $state(null);

    function submit() {
        form.put(toUrl(updateAlerts()), { preserveScroll: true });
    }

    function readXsrfToken(): string {
        const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

        return match ? decodeURIComponent(match[1]) : '';
    }

    async function sendTestAlert() {
        sendingTest = true;
        testResult = null;

        try {
            const response = await fetch(toUrl(testAlert()), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': readXsrfToken(),
                },
                body: JSON.stringify({
                    telegram_chat_id: form.telegram_chat_id || null,
                }),
            });

            const body = await response.json();

            if (!response.ok) {
                testResult = {
                    ok: false,
                    message:
                        body?.errors?.telegram_chat_id?.[0] ??
                        body?.message ??
                        'Failed to send test alert.',
                };
            } else {
                testResult = {
                    ok: Boolean(body.ok),
                    message: String(body.message ?? ''),
                };
            }
        } catch {
            testResult = {
                ok: false,
                message: 'Network error while sending test alert.',
            };
        } finally {
            sendingTest = false;
        }
    }
</script>

<AppHead title="Telegram alerts" />

<h1 class="sr-only">Telegram alerts</h1>

<div class="flex flex-col space-y-6">
    <Heading
        variant="small"
        title="Telegram alerts"
        description="Send real-time notifications to a Telegram DM, group, or channel when OLT actions fail or uncaught application exceptions occur."
    />

    {#if !hasBotToken}
        <Alert variant="destructive">
            <AlertCircle class="size-4" />
            <AlertTitle>Telegram bot token not configured</AlertTitle>
            <AlertDescription>
                Configure your Telegram bot token in
                <Link
                    href={toUrl(botSettingsIndex())}
                    class="font-medium underline underline-offset-4"
                >
                    Bot Settings
                </Link>
                before enabling or testing alerts.
            </AlertDescription>
        </Alert>
    {/if}

    <form
        onsubmit={(e) => {
            e.preventDefault();
            submit();
        }}
        class="space-y-6"
    >
        <div
            class="flex items-start gap-3 rounded-lg border p-4"
        >
            <Checkbox
                id="alerts-enabled"
                bind:checked={form.enabled}
                disabled={!canUpdate}
                class="mt-0.5"
            />
            <div class="space-y-1">
                <Label for="alerts-enabled" class="cursor-pointer font-medium">
                    Enable Telegram error alerts
                </Label>
                <p class="text-sm text-muted-foreground">
                    Master switch for sending error and failure notifications to
                    Telegram.
                </p>
            </div>
        </div>

        <div class="grid gap-2">
            <Label for="telegram_chat_id">Target Chat or Channel ID</Label>
            <Input
                id="telegram_chat_id"
                name="telegram_chat_id"
                bind:value={form.telegram_chat_id}
                disabled={!canUpdate}
                placeholder="-1001234567890 or @my_alerts_channel"
                autocomplete="off"
            />
            <p class="text-xs text-muted-foreground">
                Use a numeric user ID for bot DM, a negative group/channel ID
                (e.g. <code>-1001234567890</code>), or a public
                <code>@channel_username</code>. Ensure the bot is added as an
                admin in channels.
            </p>
            <InputError message={form.errors.telegram_chat_id} />
        </div>

        <Separator />

        <div class="space-y-4">
            <div class="flex items-center gap-2 text-sm font-medium">
                <Bell class="size-4 text-muted-foreground" />
                <span>Alert triggers</span>
            </div>

            <div class="flex items-start gap-3">
                <Checkbox
                    id="notify_failed_actions"
                    bind:checked={form.notify_failed_actions}
                    disabled={!canUpdate}
                    class="mt-0.5"
                />
                <div class="space-y-0.5">
                    <Label
                        for="notify_failed_actions"
                        class="cursor-pointer font-medium"
                    >
                        Failed OLT actions
                    </Label>
                    <p class="text-sm text-muted-foreground">
                        Notify when an OLT command or driver action fails,
                        including device, action key, error class, message, and
                        actor.
                    </p>
                </div>
            </div>

            <div class="flex items-start gap-3">
                <Checkbox
                    id="notify_exceptions"
                    bind:checked={form.notify_exceptions}
                    disabled={!canUpdate}
                    class="mt-0.5"
                />
                <div class="space-y-0.5">
                    <Label
                        for="notify_exceptions"
                        class="cursor-pointer font-medium"
                    >
                        Uncaught application exceptions
                    </Label>
                    <p class="text-sm text-muted-foreground">
                        Notify on server errors and unhandled exceptions
                        (normal validation, auth, and 404 errors are skipped).
                    </p>
                </div>
            </div>
        </div>

        <div class="grid gap-2">
            <Label for="cooldown_seconds">
                Duplicate alert cooldown (seconds)
            </Label>
            <Input
                id="cooldown_seconds"
                type="number"
                min="0"
                max="86400"
                bind:value={form.cooldown_seconds}
                disabled={!canUpdate}
                class="max-w-xs"
            />
            <p class="text-xs text-muted-foreground">
                Suppress identical repeated errors within this window to prevent
                alert floods during an outage. Set to 0 to disable throttling.
            </p>
            <InputError message={form.errors.cooldown_seconds} />
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <Button
                type="submit"
                disabled={!canUpdate || form.processing}
                data-test="save-alert-settings-button"
            >
                Save settings
            </Button>

            <Button
                type="button"
                variant="outline"
                disabled={!canUpdate || sendingTest || !hasBotToken}
                onclick={sendTestAlert}
                data-test="send-test-alert-button"
            >
                <Send class="mr-2 size-4" />
                {sendingTest ? 'Sending...' : 'Send Test Alert'}
            </Button>
        </div>

        {#if testResult}
            <Alert variant={testResult.ok ? 'default' : 'destructive'}>
                {#if testResult.ok}
                    <CheckCircle2 class="size-4" />
                    <AlertTitle>Test alert sent</AlertTitle>
                {:else}
                    <AlertCircle class="size-4" />
                    <AlertTitle>Test alert failed</AlertTitle>
                {/if}
                <AlertDescription>{testResult.message}</AlertDescription>
            </Alert>
        {/if}
    </form>
</div>
