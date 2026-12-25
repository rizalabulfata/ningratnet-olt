<script module lang="ts">
    import { index as rolesIndex } from '@/routes/roles';

    export const layout = {
        breadcrumbs: [{ title: 'roles.breadcrumb', href: rolesIndex() }],
    };
</script>

<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import Plus from '@lucide/svelte/icons/plus';
    import Save from '@lucide/svelte/icons/save';
    import Trash2 from '@lucide/svelte/icons/trash-2';
    import AppHead from '@/components/AppHead.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import { Badge } from '@/components/ui/badge';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { t } from '@/lib/i18n.svelte';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import {
        destroy as rolesDestroy,
        store as rolesStore,
        update as rolesUpdate,
    } from '@/routes/roles';

    type RoleRow = {
        id: number;
        name: string;
        slug: string;
        description: string | null;
        is_system: boolean;
        permissions: string[];
        users_count: number;
        telegram_users_count: number;
    };

    type PermissionCatalog = {
        panel: Record<string, string>;
        telegram_commands: Record<string, string>;
    };

    let {
        roles,
        permissionCatalog,
    }: {
        roles: RoleRow[];
        permissionCatalog: PermissionCatalog;
    } = $props();

    let selectedRoleId = $state<number>(roles[0]?.id ?? 0);
    const selectedRole = $derived(
        roles.find((r) => r.id === selectedRoleId) ?? roles[0] ?? null,
    );

    let editName = $state('');
    let editDescription = $state('');
    let editPermissions = $state<string[]>([]);
    let saving = $state(false);

    let createOpen = $state(false);
    let newRoleName = $state('');
    let newRoleDesc = $state('');

    $effect(() => {
        if (selectedRole) {
            editName = selectedRole.name;
            editDescription = selectedRole.description ?? '';
            editPermissions = [...selectedRole.permissions];
        }
    });

    function togglePermission(key: string) {
        if (editPermissions.includes(key)) {
            editPermissions = editPermissions.filter((p) => p !== key);
        } else {
            editPermissions = [...editPermissions, key];
        }
    }

    function savePolicy() {
        if (!selectedRole) return;
        saving = true;
        router.put(
            toUrl(rolesUpdate(selectedRole.id)),
            {
                name: editName,
                description: editDescription,
                permissions: editPermissions,
            },
            {
                preserveScroll: true,
                onSuccess: () => notify.success(t('roles.toast.saved')),
                onError: () => notify.error(t('roles.toast.save_failed')),
                onFinish: () => {
                    saving = false;
                },
            },
        );
    }

    function createRole(event: SubmitEvent) {
        event.preventDefault();
        router.post(
            toUrl(rolesStore()),
            {
                name: newRoleName,
                description: newRoleDesc,
                permissions: [],
            },
            {
                onSuccess: () => {
                    notify.success(t('roles.toast.created'));
                    newRoleName = '';
                    newRoleDesc = '';
                    createOpen = false;
                },
                onError: () => notify.error(t('roles.toast.create_failed')),
            },
        );
    }

    function deleteRole(role: RoleRow) {
        router.delete(toUrl(rolesDestroy(role.id)), {
            onSuccess: () => notify.success(t('roles.toast.deleted')),
            onError: () => notify.error(t('roles.toast.delete_failed')),
        });
    }
</script>

<AppHead title={t('roles.breadcrumb')} />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title={t('roles.title')}
        description={t('roles.description')}
    >
        {#snippet actions()}
            <Button
                type="button"
                size="sm"
                onclick={() => (createOpen = !createOpen)}
            >
                <Plus class="mr-1.5 size-4" />
                {t('roles.new_role')}
            </Button>
        {/snippet}
    </PageHeader>

    {#if createOpen}
        <form
            onsubmit={createRole}
            class="rounded-xl border border-border bg-card p-5"
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="space-y-1.5">
                    <Label for="new-role-name">{t('roles.role_name')}</Label>
                    <Input
                        id="new-role-name"
                        bind:value={newRoleName}
                        required
                    />
                </div>
                <div class="space-y-1.5">
                    <Label for="new-role-desc">{t('common.description')}</Label>
                    <Input id="new-role-desc" bind:value={newRoleDesc} />
                </div>
            </div>
            <div class="mt-4 flex justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onclick={() => (createOpen = false)}
                >
                    {t('common.cancel')}
                </Button>
                <Button type="submit" size="sm">{t('roles.create_role')}</Button>
            </div>
        </form>
    {/if}

    <div class="grid gap-6 lg:grid-cols-4">
        <div class="space-y-2 rounded-xl border border-border bg-card p-4">
            <h2 class="mb-2 text-sm font-medium text-muted-foreground">
                {t('roles.list_heading')}
            </h2>
            {#each roles as role (role.id)}
                <button
                    type="button"
                    onclick={() => (selectedRoleId = role.id)}
                    class={`flex w-full items-center justify-between rounded-lg border px-3 py-2 text-left text-sm transition ${
                        selectedRole?.id === role.id
                            ? 'border-primary bg-primary/10 font-medium'
                            : 'border-transparent hover:bg-muted/50'
                    }`}
                >
                    <span>{role.name}</span>
                    <Badge variant="outline" class="text-[11px]">
                        {role.permissions.length}
                    </Badge>
                </button>
            {/each}
        </div>

        {#if selectedRole}
            <div
                class="space-y-6 rounded-xl border border-border bg-card p-5 lg:col-span-3"
            >
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="grid flex-1 gap-3 sm:grid-cols-2">
                        <div class="space-y-1">
                            <Label for="role-name">{t('roles.role_name')}</Label>
                            <Input id="role-name" bind:value={editName} />
                        </div>
                        <div class="space-y-1">
                            <Label for="role-desc">{t('common.description')}</Label>
                            <Input
                                id="role-desc"
                                bind:value={editDescription}
                            />
                        </div>
                    </div>
                    <div class="flex items-center gap-2 pt-5">
                        {#if !selectedRole.is_system}
                            <Button
                                type="button"
                                variant="destructive"
                                size="sm"
                                onclick={() => deleteRole(selectedRole)}
                            >
                                <Trash2 class="mr-1.5 size-4" />
                                {t('common.delete')}
                            </Button>
                        {/if}
                        <Button
                            type="button"
                            size="sm"
                            disabled={saving}
                            onclick={savePolicy}
                        >
                            <Save class="mr-1.5 size-4" />
                            {saving ? t('common.saving') : t('roles.save_policy')}
                        </Button>
                    </div>
                </div>

                <div>
                    <h3 class="mb-3 text-sm font-semibold">
                        {t('roles.panel_permissions')}
                    </h3>
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        {#each Object.entries(permissionCatalog.panel) as [key, label] (key)}
                            <label
                                class="flex cursor-pointer items-center gap-2 rounded-md border border-border px-3 py-2 text-xs hover:bg-muted/30"
                            >
                                <input
                                    type="checkbox"
                                    checked={editPermissions.includes(key)}
                                    onchange={() => togglePermission(key)}
                                    class="size-4 rounded border-input"
                                />
                                <span>{label}</span>
                            </label>
                        {/each}
                    </div>
                </div>

                <div>
                    <h3 class="mb-3 text-sm font-semibold">
                        {t('roles.telegram_commands')}
                    </h3>
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        {#each Object.entries(permissionCatalog.telegram_commands) as [key, label] (key)}
                            <label
                                class="flex cursor-pointer items-center gap-2 rounded-md border border-border px-3 py-2 text-xs hover:bg-muted/30"
                            >
                                <input
                                    type="checkbox"
                                    checked={editPermissions.includes(key)}
                                    onchange={() => togglePermission(key)}
                                    class="size-4 rounded border-input"
                                />
                                <span>{label}</span>
                            </label>
                        {/each}
                    </div>
                </div>
            </div>
        {/if}
    </div>
</div>
