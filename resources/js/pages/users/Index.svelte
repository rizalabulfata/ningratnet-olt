<script module lang="ts">
    import { index as usersIndex } from '@/routes/users';

    export const layout = {
        breadcrumbs: [{ title: 'Users', href: usersIndex() }],
    };
</script>

<script lang="ts">
    import { page, router } from '@inertiajs/svelte';
    import Pencil from '@lucide/svelte/icons/pencil';
    import Plus from '@lucide/svelte/icons/plus';
    import Trash2 from '@lucide/svelte/icons/trash-2';
    import AppHead from '@/components/AppHead.svelte';
    import ConfirmDialog from '@/components/ConfirmDialog.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import { Badge } from '@/components/ui/badge';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { notify } from '@/lib/toast';
    import { toUrl } from '@/lib/utils';
    import {
        destroy as usersDestroy,
        store as usersStore,
        update as usersUpdate,
    } from '@/routes/users';

    type UserRow = {
        id: number;
        name: string;
        email: string;
        role: string;
        role_id: number | null;
        role_name: string;
        telegram_id: number | null;
        created_at: string | null;
    };

    type RoleOption = {
        id: number;
        name: string;
        slug: string;
    };

    type TelegramUserOption = {
        id: number;
        telegram_id: number;
        name: string;
        username: string | null;
    };

    let {
        users,
        roles,
        telegramUsers = [],
    }: {
        users: UserRow[];
        roles: RoleOption[];
        telegramUsers?: TelegramUserOption[];
    } = $props();

    const currentUserId = $derived(page.props.auth?.user?.id);

    let formOpen = $state(false);
    let editingUser = $state<UserRow | null>(null);
    let name = $state('');
    let email = $state('');
    let password = $state('');
    let roleId = $state<number>(roles[0]?.id ?? 0);
    let telegramId = $state<number | ''>('');
    let saving = $state(false);

    let deleteTarget = $state<UserRow | null>(null);
    let deleting = $state(false);

    function openCreate() {
        editingUser = null;
        name = '';
        email = '';
        password = '';
        roleId = roles[0]?.id ?? 0;
        telegramId = '';
        formOpen = true;
    }

    function openEdit(user: UserRow) {
        editingUser = user;
        name = user.name;
        email = user.email;
        password = '';
        roleId = user.role_id ?? roles[0]?.id ?? 0;
        telegramId = user.telegram_id ?? '';
        formOpen = true;
    }

    function submitForm(event: SubmitEvent) {
        event.preventDefault();
        saving = true;

        const payload = {
            name,
            email,
            password: password || undefined,
            role_id: roleId,
            telegram_id: telegramId === '' ? null : Number(telegramId),
        };

        if (editingUser) {
            router.put(toUrl(usersUpdate(editingUser.id)), payload, {
                onSuccess: () => {
                    notify.success('User updated.');
                    formOpen = false;
                },
                onError: () => notify.error('Failed to update user.'),
                onFinish: () => {
                    saving = false;
                },
            });
        } else {
            router.post(toUrl(usersStore()), payload, {
                onSuccess: () => {
                    notify.success('User created.');
                    formOpen = false;
                },
                onError: () => notify.error('Failed to create user.'),
                onFinish: () => {
                    saving = false;
                },
            });
        }
    }

    function confirmDelete() {
        if (!deleteTarget) return;
        deleting = true;
        router.delete(toUrl(usersDestroy(deleteTarget.id)), {
            onSuccess: () => {
                notify.success('User deleted.');
                deleteTarget = null;
            },
            onError: () => notify.error('Failed to delete user.'),
            onFinish: () => {
                deleting = false;
            },
        });
    }
</script>

<AppHead title="Users" />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title="User Management"
        description="Manage web panel users and assign Admin or Maintenance roles."
    >
        {#snippet actions()}
            <Button type="button" size="sm" onclick={openCreate}>
                <Plus class="mr-1.5 size-4" />
                Add User
            </Button>
        {/snippet}
    </PageHeader>

    {#if formOpen}
        <form
            onsubmit={submitForm}
            class="rounded-xl border border-border bg-card p-5"
        >
            <h2 class="mb-4 text-base font-medium">
                {editingUser ? `Edit User: ${editingUser.name}` : 'Create User'}
            </h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="space-y-1.5">
                    <Label for="user-name">Name</Label>
                    <Input id="user-name" bind:value={name} required />
                </div>
                <div class="space-y-1.5">
                    <Label for="user-email">Email</Label>
                    <Input
                        id="user-email"
                        type="email"
                        bind:value={email}
                        required
                    />
                </div>
                <div class="space-y-1.5">
                    <Label for="user-password">
                        {editingUser
                            ? 'Password (leave blank to keep current)'
                            : 'Password'}
                    </Label>
                    <Input
                        id="user-password"
                        type="password"
                        bind:value={password}
                        required={!editingUser}
                    />
                </div>
                <div class="space-y-1.5">
                    <Label for="user-role">Role</Label>
                    <select
                        id="user-role"
                        bind:value={roleId}
                        class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs"
                    >
                        {#each roles as role (role.id)}
                            <option value={role.id}>{role.name}</option>
                        {/each}
                    </select>
                </div>
                <div class="space-y-1.5 sm:col-span-2">
                    <Label for="user-telegram">
                        Linked Telegram Account (for password reset)
                    </Label>
                    <select
                        id="user-telegram"
                        bind:value={telegramId}
                        class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs"
                    >
                        <option value="">None (Email only)</option>
                        {#each telegramUsers as tg (tg.id)}
                            <option value={tg.telegram_id}>
                                {tg.name}{tg.username
                                    ? ` (@${tg.username})`
                                    : ''} — {tg.telegram_id}
                            </option>
                        {/each}
                    </select>
                </div>
            </div>
            <div class="mt-4 flex justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onclick={() => (formOpen = false)}
                >
                    Cancel
                </Button>
                <Button type="submit" size="sm" disabled={saving}>
                    {saving ? 'Saving…' : 'Save User'}
                </Button>
            </div>
        </form>
    {/if}

    <div class="overflow-x-auto rounded-xl border border-border bg-card">
        <table class="w-full text-left text-sm">
            <thead
                class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground"
            >
                <tr>
                    <th class="px-4 py-3">Name</th>
                    <th class="px-4 py-3">Email</th>
                    <th class="px-4 py-3">Role</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                {#each users as user (user.id)}
                    <tr class="hover:bg-muted/30">
                        <td class="px-4 py-3 font-medium">{user.name}</td>
                        <td class="px-4 py-3 text-muted-foreground">
                            {user.email}
                        </td>
                        <td class="px-4 py-3">
                            <Badge variant="secondary">{user.role_name}</Badge>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onclick={() => openEdit(user)}
                                >
                                    <Pencil class="mr-1 size-3.5" />
                                    Edit
                                </Button>
                                {#if user.id !== currentUserId}
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        onclick={() => (deleteTarget = user)}
                                    >
                                        <Trash2 class="mr-1 size-3.5" />
                                        Delete
                                    </Button>
                                {/if}
                            </div>
                        </td>
                    </tr>
                {:else}
                    <tr>
                        <td
                            colspan="4"
                            class="px-4 py-8 text-center text-muted-foreground"
                        >
                            No users found.
                        </td>
                    </tr>
                {/each}
            </tbody>
        </table>
    </div>
</div>

<ConfirmDialog
    open={deleteTarget !== null}
    title="Delete user?"
    description={deleteTarget
        ? `Delete ${deleteTarget.name} (${deleteTarget.email})?`
        : ''}
    confirmLabel="Delete"
    destructive
    loading={deleting}
    onConfirm={confirmDelete}
    onCancel={() => (deleteTarget = null)}
/>
