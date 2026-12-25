<script module lang="ts">
    import { index as profilesIndex } from '@/routes/command-profiles';

    export const layout = {
        breadcrumbs: [
            { title: 'nav.command_profiles', href: profilesIndex() },
            { title: 'profiles.edit.breadcrumb', href: profilesIndex() },
        ],
    };
</script>

<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import RotateCcw from '@lucide/svelte/icons/rotate-ccw';
    import AppHead from '@/components/AppHead.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import { Badge } from '@/components/ui/badge';
    import { Button } from '@/components/ui/button';
    import { Checkbox } from '@/components/ui/checkbox';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { t } from '@/lib/i18n.svelte';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import {
        revert as actionsRevert,
        upsert as actionsUpsert,
    } from '@/routes/command-profiles/actions';
    import { testParser as profilesTestParser } from '@/routes/command-profiles';
    import { rollback as versionsRollback } from '@/routes/command-profiles/versions';
    import ProfileForm from './Form.svelte';
    import type { ProfileFormModel } from './Form.svelte';

    type ActionEntry = {
        action_key: string;
        label: string;
        is_overridden: boolean;
        has_inherited: boolean;
        commands: string[];
        parser: Record<string, unknown>;
        is_write: boolean;
        cache_ttl: number;
    };

    type VersionEntry = {
        id: number;
        version: number;
        snapshot: Record<string, unknown>;
        author: string | null;
        created_at: string | null;
    };

    let {
        profile,
        parents,
        actions,
        parserTypes,
        versions = [],
    }: {
        profile: ProfileFormModel;
        parents: Array<{ id: number; name: string; vendor: string | null }>;
        actions: ActionEntry[];
        parserTypes: string[];
        versions?: VersionEntry[];
    } = $props();

    let expandedVersionId = $state<number | null>(null);

    function rollbackTo(versionId: number) {
        router.post(
            toUrl(
                versionsRollback({
                    commandProfile: profile.id,
                    version: versionId,
                }),
            ),
            {},
            {
                preserveScroll: true,
                onSuccess: () => notify.success(t('profiles.toast.rolled_back')),
                onError: () => notify.error(t('profiles.toast.rollback_failed')),
            },
        );
    }

    let editingKey = $state<string | null>(null);
    let commandsText = $state('');
    let parserType = $state('regex');
    let parserConfigJson = $state('{}');
    let isWrite = $state(false);
    let cacheTtl = $state(60);

    let testActionKey = $state('onu.optical');
    let testRawOutput = $state('');
    let testParserJson = $state(
        JSON.stringify(
            {
                type: 'regex',
                fields: {
                    rx_power: {
                        pattern: '/Rx:\\s*(?<rx_power>-?\\d+\\.\\d+)/i',
                        type: 'float',
                    },
                },
            },
            null,
            2,
        ),
    );
    let testRunning = $state(false);
    let testResult = $state<{
        parsed?: unknown;
        dto?: unknown;
        partial?: boolean;
        unmatched_fields?: string[];
        message?: string;
    } | null>(null);

    async function runParserTest() {
        let parserObj: Record<string, unknown>;
        try {
            parserObj = JSON.parse(testParserJson) as Record<string, unknown>;
        } catch {
            notify.error(t('profiles.toast.parser_invalid_json'));

            return;
        }

        testRunning = true;
        testResult = null;

        try {
            const csrf =
                document
                    .querySelector('meta[name="csrf-token"]')
                    ?.getAttribute('content') ?? '';
            const res = await fetch(toUrl(profilesTestParser()), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    action_key: testActionKey,
                    parser: parserObj,
                    raw_output: testRawOutput,
                }),
            });

            testResult = (await res.json()) as typeof testResult;
        } finally {
            testRunning = false;
        }
    }

    const variableChips = ['{port}', '{onu}', '{query}'];

    function openActionEditor(entry: ActionEntry) {
        editingKey = entry.action_key;
        commandsText = entry.commands.join('\n');
        parserType =
            typeof entry.parser.type === 'string' ? entry.parser.type : 'regex';
        const rest = { ...entry.parser };
        delete rest.type;
        parserConfigJson = JSON.stringify(rest, null, 2);
        isWrite = entry.is_write;
        cacheTtl = entry.cache_ttl;
    }

    function appendChip(chip: string) {
        commandsText = commandsText.endsWith(' ') || commandsText === ''
            ? `${commandsText}${chip}`
            : `${commandsText} ${chip}`;
    }

    function saveAction() {
        if (!editingKey) {
            return;
        }

        let parsedConfig: Record<string, unknown> = {};
        try {
            parsedConfig = JSON.parse(parserConfigJson || '{}') as Record<
                string,
                unknown
            >;
        } catch {
            notify.error(t('profiles.toast.parser_config_invalid'));

            return;
        }

        const commands = commandsText
            .split('\n')
            .map((l) => l.trim())
            .filter((l) => l !== '');

        router.put(
            toUrl(actionsUpsert(profile.id)),
            {
                action_key: editingKey,
                commands,
                parser: { type: parserType, ...parsedConfig },
                is_write: isWrite,
                cache_ttl: Number(cacheTtl),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    editingKey = null;
                    notify.success(t('profiles.toast.action_saved'));
                },
                onError: () => notify.error(t('profiles.toast.action_invalid')),
            },
        );
    }

    function revertAction(actionKey: string) {
        router.delete(
            toUrl(actionsRevert({ commandProfile: profile.id, actionKey })),
            {
                preserveScroll: true,
                onSuccess: () => {
                    if (editingKey === actionKey) {
                        editingKey = null;
                    }
                    notify.success(t('profiles.toast.action_reverted'));
                },
            },
        );
    }
</script>

<AppHead title={t('profiles.edit.title', { name: profile.name })} />

<div class="flex flex-1 flex-col gap-8 p-4 md:p-6">
    <PageHeader
        title={t('profiles.edit.title', { name: profile.name })}
        description={t('profiles.edit.desc')}
    />

    <ProfileForm {profile} {parents} />

    <section class="max-w-3xl space-y-4">
        <div>
            <h2 class="text-lg font-semibold">{t('profiles.actions.title')}</h2>
            <p class="text-xs text-muted-foreground">
                {t('profiles.actions.desc')}
            </p>
        </div>

        <div class="divide-y divide-border rounded-xl border border-border bg-card">
            {#each actions as entry (entry.action_key)}
                <div class="p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="font-medium text-sm">{entry.label}</span>
                            <code class="rounded bg-muted px-1.5 py-0.5 text-xs">
                                {entry.action_key}
                            </code>
                            {#if entry.is_overridden}
                                <Badge variant="default" class="text-[11px]">
                                    {t('profiles.actions.overridden')}
                                </Badge>
                            {:else if entry.has_inherited}
                                <Badge variant="outline" class="text-[11px] text-muted-foreground">
                                    {t('profiles.actions.inherited')}
                                </Badge>
                            {:else}
                                <Badge variant="outline" class="text-[11px] text-muted-foreground">
                                    {t('profiles.actions.unconfigured')}
                                </Badge>
                            {/if}
                        </div>

                        <div class="flex items-center gap-2">
                            {#if entry.is_overridden && entry.has_inherited}
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onclick={() => revertAction(entry.action_key)}
                                >
                                    <RotateCcw class="mr-1 size-3.5" />
                                    {t('profiles.actions.revert')}
                                </Button>
                            {/if}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onclick={() => openActionEditor(entry)}
                            >
                                {entry.is_overridden
                                    ? t('common.edit')
                                    : t('profiles.actions.override')}
                            </Button>
                        </div>
                    </div>

                    {#if editingKey === entry.action_key}
                        <div class="mt-4 grid gap-4 border-t border-border pt-4">
                            <div class="grid gap-1.5">
                                <div class="flex items-center justify-between">
                                    <Label for={`cmd-${entry.action_key}`}>
                                        {t('profiles.actions.commands_label')}
                                    </Label>
                                    <div class="flex gap-1">
                                        {#each variableChips as chip (chip)}
                                            <button
                                                type="button"
                                                class="rounded border border-border bg-muted px-1.5 py-0.5 font-mono text-[11px] hover:bg-accent"
                                                onclick={() => appendChip(chip)}
                                            >
                                                {chip}
                                            </button>
                                        {/each}
                                    </div>
                                </div>
                                <textarea
                                    id={`cmd-${entry.action_key}`}
                                    bind:value={commandsText}
                                    rows={3}
                                    class="w-full rounded-md border border-input bg-background p-2 font-mono text-xs"
                                ></textarea>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-3">
                                <div class="grid gap-1.5">
                                    <Label for={`parser-${entry.action_key}`}>
                                        {t('profiles.actions.parser_type')}
                                    </Label>
                                    <select
                                        id={`parser-${entry.action_key}`}
                                        bind:value={parserType}
                                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                    >
                                        {#each parserTypes as pt (pt)}
                                            <option value={pt}>{pt}</option>
                                        {/each}
                                    </select>
                                </div>

                                <div class="grid gap-1.5">
                                    <Label for={`ttl-${entry.action_key}`}>
                                        {t('profiles.actions.cache_ttl')}
                                    </Label>
                                    <Input
                                        id={`ttl-${entry.action_key}`}
                                        type="number"
                                        min={0}
                                        max={86400}
                                        bind:value={cacheTtl}
                                    />
                                </div>

                                <div class="flex items-center gap-2 self-end pb-2">
                                    <Checkbox
                                        id={`write-${entry.action_key}`}
                                        checked={isWrite}
                                        onCheckedChange={(v) =>
                                            (isWrite = Boolean(v))}
                                    />
                                    <Label for={`write-${entry.action_key}`}>
                                        {t('profiles.actions.write_action')}
                                    </Label>
                                </div>
                            </div>

                            <div class="grid gap-1.5">
                                <Label for={`cfg-${entry.action_key}`}>
                                    {t('profiles.actions.parser_config')}
                                </Label>
                                <textarea
                                    id={`cfg-${entry.action_key}`}
                                    bind:value={parserConfigJson}
                                    rows={5}
                                    class="w-full rounded-md border border-input bg-background p-2 font-mono text-xs"
                                ></textarea>
                            </div>

                            <div class="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onclick={() => (editingKey = null)}
                                >
                                    {t('common.cancel')}
                                </Button>
                                <Button type="button" size="sm" onclick={saveAction}>
                                    {t('profiles.actions.save_action')}
                                </Button>
                            </div>
                        </div>
                    {/if}
                </div>
            {/each}
        </div>
    </section>

    <section class="max-w-3xl space-y-4">
        <div>
            <h2 class="text-lg font-semibold">{t('profiles.tester.title')}</h2>
            <p class="text-xs text-muted-foreground">
                {t('profiles.tester.desc')}
            </p>
        </div>

        <div class="grid gap-4 rounded-xl border border-border bg-card p-6">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-1.5">
                    <Label for="tester-action">{t('profiles.tester.action_key')}</Label>
                    <select
                        id="tester-action"
                        bind:value={testActionKey}
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        {#each actions as a (a.action_key)}
                            <option value={a.action_key}>{a.action_key}</option>
                        {/each}
                    </select>
                </div>
            </div>

            <div class="grid gap-1.5">
                <Label for="tester-raw">{t('profiles.tester.raw_output')}</Label>
                <textarea
                    id="tester-raw"
                    bind:value={testRawOutput}
                    rows={5}
                    placeholder={t('profiles.tester.raw_placeholder')}
                    class="w-full rounded-md border border-input bg-background p-2 font-mono text-xs"
                ></textarea>
            </div>

            <div class="grid gap-1.5">
                <Label for="tester-parser">{t('profiles.tester.parser_json')}</Label>
                <textarea
                    id="tester-parser"
                    bind:value={testParserJson}
                    rows={6}
                    class="w-full rounded-md border border-input bg-background p-2 font-mono text-xs"
                ></textarea>
            </div>

            <div class="flex justify-end">
                <Button
                    type="button"
                    size="sm"
                    disabled={testRunning}
                    onclick={runParserTest}
                >
                    {testRunning ? t('profiles.tester.running') : t('profiles.tester.run')}
                </Button>
            </div>

            {#if testResult}
                {#if testResult.message}
                    <div
                        class="rounded-md border border-red-500/30 bg-red-500/10 p-3 text-xs text-red-700 dark:text-red-400"
                    >
                        {testResult.message}
                    </div>
                {:else}
                    <div class="grid gap-3 rounded-md border border-border bg-muted/30 p-3 text-xs">
                        {#if testResult.unmatched_fields && testResult.unmatched_fields.length > 0}
                            <div class="text-amber-600 dark:text-amber-400">
                                {t('profiles.tester.unmatched', {
                                    fields: testResult.unmatched_fields.join(', '),
                                })}
                            </div>
                        {/if}
                        <div>
                            <div class="mb-1 font-medium">{t('profiles.tester.mapped_dto')}</div>
                            <pre class="overflow-x-auto rounded bg-background p-2">{JSON.stringify(testResult.dto, null, 2)}</pre>
                        </div>
                    </div>
                {/if}
            {/if}
        </div>
    </section>

    <section class="max-w-3xl space-y-4">
        <div>
            <h2 class="text-lg font-semibold">{t('profiles.versions.title')}</h2>
            <p class="text-xs text-muted-foreground">
                {t('profiles.versions.desc')}
            </p>
        </div>

        <div class="divide-y divide-border rounded-xl border border-border bg-card">
            {#if versions.length === 0}
                <p class="p-4 text-sm text-muted-foreground">{t('profiles.versions.empty')}</p>
            {:else}
                {#each versions as v (v.id)}
                    <div class="p-4">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <span class="font-medium text-sm">{t('profiles.versions.version', { version: v.version })}</span>
                                <span class="ml-2 text-xs text-muted-foreground">
                                    {v.author ? t('profiles.versions.by_author', { author: v.author }) : ''}
                                    {v.created_at
                                        ? ` • ${new Date(v.created_at).toLocaleString()}`
                                        : ''}
                                </span>
                            </div>
                            <div class="flex items-center gap-2">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onclick={() =>
                                        (expandedVersionId =
                                            expandedVersionId === v.id ? null : v.id)}
                                >
                                    {expandedVersionId === v.id
                                        ? t('common.hide')
                                        : t('profiles.versions.snapshot')}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onclick={() => rollbackTo(v.id)}
                                >
                                    {t('profiles.versions.rollback')}
                                </Button>
                            </div>
                        </div>

                        {#if expandedVersionId === v.id}
                            <pre class="mt-3 max-h-60 overflow-auto rounded bg-muted p-2.5 text-xs">{JSON.stringify(v.snapshot, null, 2)}</pre>
                        {/if}
                    </div>
                {/each}
            {/if}
        </div>
    </section>
</div>
