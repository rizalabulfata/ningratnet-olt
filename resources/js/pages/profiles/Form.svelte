<script lang="ts">
    import { Link, useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import FormField from '@/components/FormField.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import {
        index as profilesIndex,
        store as profilesStore,
        update as profilesUpdate,
    } from '@/routes/command-profiles';

    export type ProfileFormModel = {
        id: number;
        name: string;
        vendor: string | null;
        description: string | null;
        extends_id: number | null;
        is_system: boolean;
        login: Record<string, unknown>;
        timeouts: Record<string, unknown>;
    };

    let {
        profile = null,
        parents,
    }: {
        profile?: ProfileFormModel | null;
        parents: Array<{ id: number; name: string; vendor: string | null }>;
    } = $props();

    const isEdit = $derived(profile !== null);

    const initialLogin = untrack(() => profile?.login ?? {});
    const initialTimeouts = untrack(() => profile?.timeouts ?? {});

    let postLoginText = $state(
        Array.isArray(initialLogin.post_login)
            ? initialLogin.post_login.join('\n')
            : '',
    );

    const form = useForm(
        untrack(() => ({
            name: profile?.name ?? '',
            vendor: profile?.vendor ?? '',
            description: profile?.description ?? '',
            extends_id: profile?.extends_id ? String(profile.extends_id) : '',
            login: {
                username_prompt: String(initialLogin.username_prompt ?? ''),
                password_prompt: String(initialLogin.password_prompt ?? ''),
                prompt_pattern: String(initialLogin.prompt_pattern ?? ''),
                privileged_prompt_pattern: String(
                    initialLogin.privileged_prompt_pattern ?? '',
                ),
                enable_command: String(initialLogin.enable_command ?? ''),
                enable_prompt: String(initialLogin.enable_prompt ?? ''),
                pager_pattern: String(initialLogin.pager_pattern ?? ''),
                pager_continue: String(initialLogin.pager_continue ?? ''),
                error_pattern: String(initialLogin.error_pattern ?? ''),
                post_login: [] as string[],
            },
            timeouts: {
                connect: Number(initialTimeouts.connect ?? 5),
                login: Number(initialTimeouts.login ?? 10),
                command: Number(initialTimeouts.command ?? 15),
            },
        })),
    );

    function submit(e: SubmitEvent) {
        e.preventDefault();

        const postLoginLines = postLoginText
            .split('\n')
            .map((l) => l.trim())
            .filter((l) => l !== '');

        const transform = (data: {
            extends_id: string;
            vendor: string;
            description: string;
            login: Record<string, unknown>;
            [key: string]: unknown;
        }) => ({
            ...data,
            extends_id: data.extends_id ? Number(data.extends_id) : null,
            vendor: data.vendor || null,
            description: data.description || null,
            login: {
                ...data.login,
                post_login: postLoginLines,
            },
        });

        if (isEdit && profile) {
            form.transform(transform).put(toUrl(profilesUpdate(profile.id)), {
                preserveScroll: true,
                onSuccess: () => notify.success('Profile updated.'),
                onError: () => notify.error('Please fix the validation errors.'),
            });
        } else {
            form.transform(transform).post(toUrl(profilesStore()), {
                onError: () => notify.error('Please fix the validation errors.'),
            });
        }
    }
</script>

<form onsubmit={submit} class="grid max-w-3xl gap-6">
    <div class="grid gap-4 rounded-xl border border-border bg-card p-6 sm:grid-cols-2">
        <FormField label="Profile Name" forId="name" error={form.errors.name} required>
            <Input id="name" bind:value={form.name} placeholder="ZTE C320 Custom" />
        </FormField>

        <FormField label="Vendor" forId="vendor" error={form.errors.vendor}>
            <Input id="vendor" bind:value={form.vendor} placeholder="ZTE" />
        </FormField>

        <FormField
            label="Parent Profile (Extends)"
            forId="extends_id"
            error={form.errors.extends_id}
        >
            <select
                id="extends_id"
                bind:value={form.extends_id}
                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
            >
                <option value="">None (Standalone)</option>
                {#each parents as p (p.id)}
                    <option value={String(p.id)}>
                        {p.name}{p.vendor ? ` (${p.vendor})` : ''}
                    </option>
                {/each}
            </select>
        </FormField>

        <div class="sm:col-span-2">
            <FormField
                label="Description"
                forId="description"
                error={form.errors.description}
            >
                <Input id="description" bind:value={form.description} />
            </FormField>
        </div>
    </div>

    <div class="grid gap-4 rounded-xl border border-border bg-card p-6 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <h2 class="text-base font-medium">Telnet Login & Prompts (Regex)</h2>
            <p class="text-xs text-muted-foreground">
                Leave blank to inherit from parent profile or use defaults.
            </p>
        </div>

        <FormField
            label="Username Prompt"
            forId="username_prompt"
            error={form.errors['login.username_prompt']}
        >
            <Input
                id="username_prompt"
                bind:value={form.login.username_prompt}
                placeholder="/(Username|Login):\s*$/i"
                class="font-mono text-xs"
            />
        </FormField>

        <FormField
            label="Password Prompt"
            forId="password_prompt"
            error={form.errors['login.password_prompt']}
        >
            <Input
                id="password_prompt"
                bind:value={form.login.password_prompt}
                placeholder="/Password:\s*$/i"
                class="font-mono text-xs"
            />
        </FormField>

        <FormField
            label="CLI Prompt Pattern"
            forId="prompt_pattern"
            error={form.errors['login.prompt_pattern']}
        >
            <Input
                id="prompt_pattern"
                bind:value={form.login.prompt_pattern}
                placeholder="/[>#]\s*$/"
                class="font-mono text-xs"
            />
        </FormField>

        <FormField
            label="Pager Pattern"
            forId="pager_pattern"
            error={form.errors['login.pager_pattern']}
        >
            <Input
                id="pager_pattern"
                bind:value={form.login.pager_pattern}
                placeholder="/--More--\s*$/"
                class="font-mono text-xs"
            />
        </FormField>

        <FormField
            label="Error Pattern"
            forId="error_pattern"
            error={form.errors['login.error_pattern']}
        >
            <Input
                id="error_pattern"
                bind:value={form.login.error_pattern}
                placeholder="/(%\s*Invalid|Error:)/i"
                class="font-mono text-xs"
            />
        </FormField>

        <FormField label="Post-login Commands (one per line)" forId="post_login">
            <textarea
                id="post_login"
                bind:value={postLoginText}
                rows={2}
                placeholder="terminal length 0"
                class="w-full rounded-md border border-input bg-background p-2 font-mono text-xs"
            ></textarea>
        </FormField>
    </div>

    <div class="grid gap-4 rounded-xl border border-border bg-card p-6 sm:grid-cols-3">
        <FormField
            label="Connect Timeout (s)"
            forId="timeout_connect"
            error={form.errors['timeouts.connect']}
        >
            <Input
                id="timeout_connect"
                type="number"
                min={1}
                max={120}
                bind:value={form.timeouts.connect}
            />
        </FormField>
        <FormField
            label="Login Timeout (s)"
            forId="timeout_login"
            error={form.errors['timeouts.login']}
        >
            <Input
                id="timeout_login"
                type="number"
                min={1}
                max={120}
                bind:value={form.timeouts.login}
            />
        </FormField>
        <FormField
            label="Command Timeout (s)"
            forId="timeout_command"
            error={form.errors['timeouts.command']}
        >
            <Input
                id="timeout_command"
                type="number"
                min={1}
                max={120}
                bind:value={form.timeouts.command}
            />
        </FormField>
    </div>

    <div class="flex items-center justify-end gap-3">
        <Button asChild variant="outline">
            {#snippet children(props)}
                <Link {...props} href={toUrl(profilesIndex())}>Cancel</Link>
            {/snippet}
        </Button>
        <Button type="submit" disabled={form.processing}>
            {form.processing
                ? 'Saving…'
                : isEdit
                  ? 'Save Profile'
                  : 'Create Profile'}
        </Button>
    </div>
</form>
